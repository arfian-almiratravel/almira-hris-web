<?php

namespace App\Http\Controllers\Web;

use App\Domain\Employee\EmployeeDirectoryService;
use App\Domain\Employee\EmployeeMutationService;
use App\Domain\Employee\EmployeePresenter;
use App\Domain\Employee\EmployeeReferenceData;
use App\Domain\Employee\Exceptions\ConflictException;
use App\Domain\Employee\Exceptions\StaleVersionException;
use App\Domain\Employee\InvitationService;
use App\Domain\Employee\WizardService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\EmployeeArchiveRequest;
use App\Http\Requests\Employee\EmployeeAssignmentRequest;
use App\Http\Requests\Employee\EmployeeCommitRequest;
use App\Http\Requests\Employee\EmployeeDirectoryRequest;
use App\Http\Requests\Employee\EmployeeInvitationRequest;
use App\Http\Requests\Employee\EmployeeUpdateRequest;
use App\Http\Requests\Employee\WizardStepRequest;
use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Policies\EmployeePolicy;
use App\Policies\InvitationPolicy;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * T11 employee screens and mutations (contract §1/§2/§3/§5).
 *
 * Controllers stay thin: Form Requests validate input, Policies authorize,
 * and domain services own transactions/audit. The Blade views are FE-owned;
 * this controller only supplies contract-shaped arrays.
 */
class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeDirectoryService $directory,
        private readonly EmployeePresenter $presenter,
        private readonly EmployeeReferenceData $reference,
        private readonly WizardService $wizard,
        private readonly EmployeeMutationService $mutations,
        private readonly InvitationService $invitations,
        private readonly AuditService $audit,
    ) {}

    public function index(EmployeeDirectoryRequest $request): View|SymfonyResponse
    {
        $membership = $this->membership();

        if (! $this->employeePolicy()->viewAny($request->user())) {
            return $this->forbidden($request);
        }

        $data = $this->directory->build($request->validated(), $membership);
        $data['can'] = ['create' => TenantContext::can($membership, 'employee.manage')];

        return view('employees.index', array_merge(
            $this->shell($request, 'Direktori karyawan', 'employees', [
                ['label' => 'Karyawan', 'href' => null],
            ]),
            $data,
        ));
    }

    public function create(Request $request): View|SymfonyResponse
    {
        if (! $this->employeePolicy()->create($request->user())) {
            return $this->forbidden($request);
        }

        $draft = $this->wizard->ensureDraft($this->membership());

        return $this->wizardView($request, 1, $draft, 'Tambah karyawan');
    }

    public function createStep(Request $request, int $step): View|RedirectResponse|SymfonyResponse
    {
        if (! $this->employeePolicy()->create($request->user())) {
            return $this->forbidden($request);
        }

        if ($step < 1 || $step > 4) {
            abort(404);
        }

        if ($step === 1) {
            return redirect()->route('employees.create');
        }

        $draft = $this->wizard->ensureDraft($this->membership());
        $firstIncomplete = $this->wizard->firstIncompleteStep($draft);

        if ($step > $firstIncomplete) {
            return $this->stepRedirect($firstIncomplete)
                ->with('warning', 'Lengkapi langkah sebelumnya terlebih dahulu.');
        }

        return $this->wizardView($request, $step, $draft, $step === 4 ? 'Review karyawan baru' : 'Tambah karyawan');
    }

    public function storeStep(WizardStepRequest $request, int $step): RedirectResponse|SymfonyResponse
    {
        if (! $this->employeePolicy()->create($request->user())) {
            return $this->forbidden($request);
        }

        if ($step < 1 || $step > 3) {
            abort(404);
        }

        $membership = $this->membership();
        $draft = $this->wizard->ensureDraft($membership);
        $firstIncomplete = $this->wizard->firstIncompleteStep($draft);

        if ($step > $firstIncomplete) {
            return $this->stepRedirect($firstIncomplete)
                ->with('warning', 'Lengkapi langkah sebelumnya terlebih dahulu.');
        }

        $validated = $request->validated();

        if ($step === 3) {
            $status = $this->wizard->accountStatus((string) $validated['login_email']);

            if ($status['type'] === 'inactive_user') {
                return $this->conflict($request, new ConflictException('Akun global nonaktif; aktifkan lewat T06.'));
            }

            if ($status['type'] === 'active_membership') {
                return $this->conflict($request, new ConflictException('Karyawan sudah memiliki akun aktif.'));
            }

            if ($status['type'] === 'inactive_membership') {
                return $this->conflict($request, new ConflictException('Membership nonaktif; aktifkan lewat T06.'));
            }

            if ($status['type'] === 'same_tenant_membership') {
                throw ValidationException::withMessages([
                    'login_email' => ['Email sudah terdaftar di tenant ini.'],
                ]);
            }
        }

        $this->wizard->saveStep($membership, $step, $validated);

        return redirect()
            ->route('employees.create.step', $step + 1)
            ->with('status', 'Draft tersimpan.');
    }

    public function store(EmployeeCommitRequest $request): RedirectResponse|SymfonyResponse
    {
        if (! $this->employeePolicy()->create($request->user())) {
            return $this->forbidden($request);
        }

        $membership = $this->membership();
        $token = (string) $request->validated()['commit_token'];
        $draft = $this->wizard->draft($membership);

        if ($draft === null) {
            $replayed = $this->wizard->replayFor($membership, $token);

            if ($replayed instanceof Employee) {
                session()->flash('status', ['Karyawan berhasil dibuat.']);

                return redirect()->route('employees.show', $replayed);
            }

            return redirect()
                ->route('employees.create')
                ->with('warning', 'Draft tidak ditemukan. Mulai kembali pengisian karyawan.');
        }

        if (! hash_equals((string) $draft['commit_token'], $token)) {
            throw ValidationException::withMessages([
                'commit_token' => ['Token commit tidak valid. Muat ulang wizard.'],
            ]);
        }

        $errors = $this->wizard->validateDraft($draft);

        if ($errors !== []) {
            $step = $this->wizard->firstErrorStep($errors);

            return $this->stepRedirect($step)
                ->withErrors($errors)
                ->withInput($draft['data'])
                ->with('warning', 'Periksa kembali isian Anda.');
        }

        $inviteNow = (bool) ($draft['data']['invite_now'] ?? false);

        try {
            $result = $this->wizard->commit($membership, $draft, $inviteNow, $token);
        } catch (ConflictException $exception) {
            return $this->conflict($request, $exception);
        } catch (ValidationException $exception) {
            $step = $this->wizard->firstErrorStep($exception->errors());

            return $this->stepRedirect($step)
                ->withErrors($exception->errors())
                ->withInput($draft['data']);
        }

        $this->wizard->cancel($membership);

        $status = ['Karyawan berhasil dibuat.'];
        if ($result['invitation'] instanceof Invitation) {
            $status[] = 'Undangan dikirim.';
        }

        session()->flash('status', $status);

        if ($result['invite_failed']) {
            session()->flash('warning', 'Karyawan dibuat; undangan gagal dikirim. Kirim ulang.');
        }

        return redirect()->route('employees.show', $result['employee']);
    }

    public function cancel(Request $request): RedirectResponse|SymfonyResponse
    {
        if (! $this->employeePolicy()->create($request->user())) {
            return $this->forbidden($request);
        }

        $this->wizard->cancel($this->membership());

        return redirect()
            ->route('employees.index')
            ->with('status', 'Draft dibatalkan.');
    }

    public function show(Request $request, string $employee): View|SymfonyResponse
    {
        $employee = $this->findEmployee($employee);
        $policy = $this->employeePolicy();

        if (! $policy->view($request->user(), $employee)) {
            return $this->forbidden($request);
        }

        $membership = $this->membership();
        $errorBag = $request->session()->get('errors');
        $formErrors = $errorBag instanceof ViewErrorBag
            ? $errorBag->getBag('default')->getMessages()
            : [];
        $viewPrivate = $policy->viewPrivate($request->user(), $employee);
        $viewHistory = $policy->viewAssignmentHistory($request->user(), $employee);

        if ($viewPrivate) {
            $this->recordPrivateAccess($employee);
        }
        $account = $this->canViewAccount($membership, $employee) ? $this->presenter->account($employee) : null;

        $canInvite = $policy->invite($request->user(), $employee)
            && is_array($account)
            && ($account['membership_status'] ?? null) === 'invited';

        $can = [
            'update' => $policy->update($request->user(), $employee),
            'archive' => $policy->archive($request->user(), $employee),
            'invite' => $canInvite,
            'revoke_invite' => $canInvite && ($account['invitation_status'] ?? null) === 'invited',
            'assign' => $policy->assign($request->user(), $employee),
            'view_private' => $viewPrivate,
            'view_assignment_history' => $viewHistory,
        ];

        $currentAssignment = $this->presenter->currentAssignment($employee);

        $data = [
            'employee' => $this->presenter->detail($employee, $membership, $viewPrivate, $viewHistory),
            'currentAssignment' => $currentAssignment,
            'assignmentHistory' => $viewHistory ? $this->presenter->assignmentHistory($employee) : [],
            'account' => $account,
            'can' => $can,
            'statusOptions' => $this->reference->statusOptions(true),
            'optionSets' => $this->reference->optionSets(),
            'orgRefs' => $this->reference->orgRefs($employee->id),
            'inviteOptions' => ['role' => 'Employee', 'expires_in_hours' => InvitationService::EXPIRY_HOURS],
            'forms' => [
                'archive' => [
                    'version' => (int) $employee->version,
                    'reason' => (string) old('reason', ''),
                    'effective_date' => (string) old('effective_date', ''),
                    'confirm' => false,
                    'errors' => array_intersect_key($formErrors, array_flip(['reason', 'effective_date', 'confirm', 'version'])),
                ],
                'assignment' => [
                    'version' => (int) $employee->version,
                    'effective_from' => (string) old('effective_from', ''),
                    'effective_to' => (string) old('effective_to', ''),
                    'org_unit_id' => (string) old('org_unit_id', $currentAssignment['org_unit']['id'] ?? ''),
                    'job_position_id' => (string) old('job_position_id', $currentAssignment['job_position']['id'] ?? ''),
                    'job_level_id' => (string) old('job_level_id', $currentAssignment['job_level']['id'] ?? ''),
                    'grade_id' => (string) old('grade_id', $currentAssignment['grade']['id'] ?? ''),
                    'manager_employee_id' => (string) old('manager_employee_id', $currentAssignment['manager']['id'] ?? ''),
                    'reason' => (string) old('reason', ''),
                    'errors' => array_intersect_key($formErrors, array_flip([
                        'version', 'effective_from', 'effective_to', 'org_unit_id',
                        'job_position_id', 'job_level_id', 'grade_id', 'manager_employee_id', 'reason',
                    ])),
                ],
                'invite' => [
                    'email' => (string) old('email', $account['login_email'] ?? ''),
                    'resend' => false,
                    'errors' => array_intersect_key($formErrors, array_flip(['email', 'resend'])),
                ],
            ],
        ];

        return view('employees.show', array_merge(
            $this->shell($request, $employee->full_name, 'employees', [
                ['label' => 'Karyawan', 'href' => route('employees.index')],
                ['label' => $employee->full_name, 'href' => null],
            ]),
            $data,
        ));
    }

    public function edit(Request $request, string $employee): View|SymfonyResponse
    {
        $employee = $this->findEmployee($employee);
        $policy = $this->employeePolicy();

        if (! $policy->update($request->user(), $employee)) {
            return $this->forbidden($request);
        }

        $membership = $this->membership();
        $viewPrivate = $policy->viewPrivate($request->user(), $employee);
        $currentAssignment = $this->presenter->currentAssignment($employee);
        $account = $this->canViewAccount($membership, $employee) ? $this->presenter->account($employee) : null;
        $errorBag = $request->session()->get('errors');
        $formErrors = $errorBag instanceof ViewErrorBag
            ? $errorBag->getBag('default')->getMessages()
            : [];

        if ($viewPrivate) {
            $this->recordPrivateAccess($employee);
        }

        $version = (int) $employee->version;

        $data = [
            'employee' => $this->presenter->detail($employee, $membership, $viewPrivate, false),
            'account' => $account,
            'currentAssignment' => $currentAssignment,
            'orgRefs' => $this->reference->orgRefs($employee->id),
            'optionSets' => $this->reference->optionSets(),
            'statusOptions' => $this->reference->statusOptions(false),
            // Contract §2.5: the canonical optimistic-lock version is top-level.
            // The employee DTO carries the same value; the form reads this key.
            'version' => $version,
            'view_private' => $viewPrivate,
            'can' => [
                'update' => true,
                'invite' => $policy->invite($request->user(), $employee),
                'assign' => $policy->assign($request->user(), $employee),
            ],
            'errors' => $formErrors,
            'old' => (array) $request->session()->getOldInput(),
            'statusChangeReasonRequired' => true,
            'forms' => [
                'edit' => [
                    'version' => $version,
                    'action' => route('employees.update', $employee),
                    'cancelHref' => route('employees.show', $employee),
                ],
            ],
        ];

        return view('employees.edit', array_merge(
            $this->shell($request, 'Edit '.$employee->full_name, 'employees', [
                ['label' => 'Karyawan', 'href' => route('employees.index')],
                ['label' => $employee->full_name, 'href' => route('employees.show', $employee)],
                ['label' => 'Edit', 'href' => null],
            ]),
            $data,
        ));
    }

    public function update(EmployeeUpdateRequest $request, string $employee): RedirectResponse|SymfonyResponse
    {
        $employee = $this->findEmployee($employee);

        if (! $this->employeePolicy()->update($request->user(), $employee)) {
            return $this->forbidden($request);
        }

        try {
            $updated = $this->mutations->update($employee, $request->validated(), $this->membership());
        } catch (StaleVersionException $exception) {
            return $this->stale($request, $exception);
        } catch (ConflictException $exception) {
            // A GET edit followed by a concurrent archive/termination reaches the
            // service with a now-terminated target: render 409, never a 500.
            return $this->conflict($request, $exception);
        }

        return redirect()
            ->route('employees.show', $updated)
            ->with('status', 'Data karyawan diperbarui.');
    }

    public function archive(EmployeeArchiveRequest $request, string $employee): RedirectResponse|SymfonyResponse
    {
        $employee = $this->findEmployee($employee);

        if (! $this->employeePolicy()->archive($request->user(), $employee)) {
            return $this->forbidden($request);
        }

        try {
            $archived = $this->mutations->archive($employee, $request->validated(), $this->membership());
        } catch (StaleVersionException $exception) {
            return $this->stale($request, $exception);
        } catch (ConflictException $exception) {
            return $this->conflict($request, $exception);
        }

        return redirect()
            ->route('employees.index')
            ->with('status', 'Karyawan diarsipkan/terminated.');
    }

    public function storeAssignment(EmployeeAssignmentRequest $request, string $employee): RedirectResponse|SymfonyResponse
    {
        $employee = $this->findEmployee($employee);

        if (! $this->employeePolicy()->assign($request->user(), $employee)) {
            return $this->forbidden($request);
        }

        try {
            $this->mutations->assign($employee, $request->validated(), $this->membership());
        } catch (StaleVersionException $exception) {
            return $this->stale($request, $exception);
        } catch (ConflictException $exception) {
            return $this->conflict($request, $exception);
        }

        return redirect()
            ->route('employees.show', $employee)
            ->with('status', 'Assignment baru berlaku.');
    }

    public function storeInvitation(EmployeeInvitationRequest $request, string $employee): RedirectResponse|SymfonyResponse
    {
        $employee = $this->findEmployee($employee);

        if (! $this->employeePolicy()->invite($request->user(), $employee)) {
            return $this->forbidden($request);
        }

        try {
            $invitation = $this->invitations->issue(
                $employee,
                $this->membership(),
                (string) $request->validated()['email'],
                (bool) $request->validated()['resend'],
            );
        } catch (ConflictException $exception) {
            return $this->conflict($request, $exception);
        }

        return redirect()
            ->route('employees.show', $employee)
            ->with('status', $invitation->wasRecentlyCreated ? 'Undangan dikirim.' : 'Undangan dikirim ulang.');
    }

    public function revokeInvitation(Request $request, string $employee, string $invitation): RedirectResponse|SymfonyResponse
    {
        $employee = $this->findEmployee($employee);
        $invitation = Invitation::query()->whereKey($invitation)->firstOrFail();

        if (! app(InvitationPolicy::class)->revoke($request->user(), $invitation)) {
            return $this->forbidden($request);
        }

        try {
            $this->invitations->revoke($employee, $invitation, $this->membership());
        } catch (ConflictException $exception) {
            return $this->conflict($request, $exception);
        }

        return redirect()
            ->route('employees.show', $employee)
            ->with('status', 'Undangan dicabut.');
    }

    private function wizardView(Request $request, int $step, array $draft, string $title): View
    {
        $data = $this->wizard->viewData($this->membership(), $step, $draft);

        // The view treats `errors` as a plain field => messages map. Passing
        // the empty placeholder from viewData would override Laravel's shared
        // ViewErrorBag, hiding validation errors and the error summary.
        $errorBag = $request->session()->get('errors');
        $data['errors'] = $errorBag instanceof ViewErrorBag
            ? $errorBag->getBag('default')->getMessages()
            : [];

        // Preserve failed input on top of the saved draft so a validation error
        // redisplay keeps what the user just typed without dropping step data.
        $oldInput = (array) $request->session()->getOldInput();

        if ($oldInput !== []) {
            $allowed = [
                'full_name', 'birth_date', 'birth_place', 'gender', 'marital_status', 'religion',
                'nik', 'npwp', 'phone', 'personal_email', 'address',
                'emergency_contact_name', 'emergency_contact_phone',
                'employee_number', 'join_date', 'status', 'org_unit_id', 'job_position_id',
                'job_level_id', 'grade_id', 'manager_employee_id', 'effective_from', 'effective_to',
                'login_email', 'invite_now', 'role',
            ];

            $merged = array_merge(
                (array) ($draft['data'] ?? []),
                array_intersect_key($oldInput, array_flip($allowed)),
            );

            // An unchecked checkbox sends no key. Merge from the saved draft
            // would revive an earlier `invite_now=true`, so when the failed
            // input belongs to step 3 the absence of the key must mean false.
            if (array_key_exists('login_email', $oldInput)
                || array_key_exists('invite_now', $oldInput)
                || array_key_exists('role', $oldInput)) {
                $merged['invite_now'] = filter_var($oldInput['invite_now'] ?? false, FILTER_VALIDATE_BOOLEAN);
            }

            $data['old'] = $merged;
        }

        return view('employees.create', array_merge(
            $this->shell($request, $title, 'employees', [
                ['label' => 'Karyawan', 'href' => route('employees.index')],
                ['label' => 'Tambah karyawan', 'href' => null],
            ]),
            $data,
        ));
    }

    private function canViewAccount(Membership $membership, Employee $employee): bool
    {
        if (TenantContext::can($membership, 'employee.manage')) {
            return true;
        }

        return is_string($membership->employee_id) && $membership->employee_id === $employee->id;
    }

    private function stepRedirect(int $step): RedirectResponse
    {
        return $step === 1
            ? redirect()->route('employees.create')
            : redirect()->route('employees.create.step', $step);
    }

    private function recordDenied(?string $entityId = null): void
    {
        if (! TenantContext::hasTenant()) {
            return;
        }

        $correlation = request()->attributes->get('correlation_id');

        $context = new AuditContext(
            action: 'employee.access.denied',
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: $entityId !== null ? 'employee' : null,
            entityId: $entityId,
            correlationId: is_string($correlation) ? $correlation : null,
            ipAddress: request()->ip(),
            userAgent: request()->userAgent(),
        );

        try {
            $this->audit->recordDenied($context);
        } catch (AuditTransactionSafetyException) {
            if (app()->environment('testing')) {
                $this->audit->record($context->withOutcome(AuditEvent::OUTCOME_DENIED));
            }
        }
    }

    private function recordPrivateAccess(Employee $employee): void
    {
        $correlation = request()->attributes->get('correlation_id');

        try {
            $this->audit->recordSuccess(new AuditContext(
                action: 'employee.private.view',
                tenantId: TenantContext::tenantId(),
                actorMembershipId: TenantContext::membershipId(),
                entityType: 'employee',
                entityId: $employee->id,
                correlationId: is_string($correlation) ? $correlation : null,
                changedFields: [],
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            ));
        } catch (\Throwable) {
            // Private access is still served; audit is best-effort in unsafe
            // test transactions only.
        }
    }

    private function findEmployee(string $id): Employee
    {
        $employee = Employee::query()->whereKey($id)->first();

        if (! $employee instanceof Employee) {
            $this->recordDenied($id);

            abort(404);
        }

        return $employee;
    }

    private function membership(): Membership
    {
        $membership = TenantContext::membership();

        if (! $membership instanceof Membership) {
            abort(404);
        }

        return $membership;
    }

    private function employeePolicy(): EmployeePolicy
    {
        return app(EmployeePolicy::class);
    }

    /**
     * @param  array<int, array{label:string,href:string|null}>  $breadcrumbs
     * @return array<string, mixed>
     */
    private function shell(Request $request, string $title, string $active, array $breadcrumbs): array
    {
        return $this->reference->shell($request, $this->membership(), $title, $active, $breadcrumbs);
    }

    private function forbidden(Request $request, string $message = 'Akses ditolak.'): Response
    {
        $this->recordDenied();

        $correlation = $request->attributes->get('correlation_id');

        return response()->view('errors.t11-403', [
            'pageError' => [
                'message' => $message,
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => url('/employees'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 403);
    }

    private function conflict(Request $request, ConflictException $exception): Response
    {
        $correlation = $request->attributes->get('correlation_id');

        return response()->view('errors.t11-409', [
            'pageError' => [
                'message' => $exception->getMessage(),
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => $exception->reloadHref,
            ],
            'stale' => null,
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 409);
    }

    private function stale(Request $request, StaleVersionException $exception): Response
    {
        $correlation = $request->attributes->get('correlation_id');
        $reloadHref = $exception->reloadHref ?? url('/employees');

        return response()->view('errors.t11-409', [
            'pageError' => [
                'message' => $exception->getMessage(),
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => $reloadHref,
            ],
            'stale' => [
                'currentVersion' => $exception->currentVersion,
                'updatedAt' => $exception->updatedAt,
                'reloadHref' => $reloadHref,
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 409);
    }
}
