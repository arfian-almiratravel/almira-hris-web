<?php

namespace App\Http\Controllers\Web;

use App\Domain\Leave\Exceptions\AttachmentNotReadyException;
use App\Domain\Leave\Exceptions\LeaveConflictException;
use App\Domain\Leave\Exceptions\NoApproverException;
use App\Domain\Leave\Exceptions\StaleLeaveRequestException;
use App\Domain\Leave\LeaveAttachmentService;
use App\Domain\Leave\LeavePresenter;
use App\Domain\Leave\LeaveRequestService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\LeaveCancelRequest;
use App\Http\Requests\Leave\LeaveIndexRequest;
use App\Http\Requests\Leave\LeaveStoreRequest;
use App\Http\Requests\Leave\LeaveSubmitRequest;
use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\FileObject;
use App\Models\IdempotencyRecord;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Policies\LeaveRequestPolicy;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use App\Services\Files\FileDownloadDeniedException;
use App\Services\Files\FileService;
use App\Services\Outbox\IdempotencyConflictException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * T14 leave screens and mutations (contract §1–§6).
 *
 * Thin controller: Form Requests validate, Policies authorize, domain services
 * own transactions/locks/ledger/audit. Blade views are FE-owned and receive
 * only contract-shaped arrays from {@see LeavePresenter}.
 */
class LeaveController extends Controller
{
    public function __construct(
        private readonly LeavePresenter $presenter,
        private readonly LeaveRequestService $requests,
        private readonly LeaveAttachmentService $attachments,
        private readonly FileService $files,
        private readonly AuditService $audit,
    ) {}

    public function index(LeaveIndexRequest $request): View|SymfonyResponse
    {
        if (! $this->requestPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Daftar cuti tidak tersedia untuk peran ini.', 'leave.index.denied');
        }

        $membership = $this->membership();
        $scope = $request->validated()['scope'] ?? null;

        if (! $this->scopeAllowed($membership, is_string($scope) ? $scope : null)) {
            return $this->forbidden($request, 'Cakupan daftar cuti tidak diizinkan untuk peran ini.', 'leave.index.scope_denied');
        }

        $data = $this->presenter->index($request->validated(), $membership);

        return view('leave.index', array_merge(
            $this->presenter->shell($request, $membership, 'Cuti & izin', 'leave', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Cuti & izin', 'href' => null],
            ]),
            $data,
        ));
    }

    public function create(Request $request): View|SymfonyResponse
    {
        $membership = $this->membership();

        if (! $this->requestPolicy()->create($request->user())) {
            return $this->forbidden($request, 'Anda tidak dapat mengajukan cuti.', 'leave.request.denied');
        }

        $selected = $this->stringOrNull($request->query('employee_id'));

        if (! TenantContext::can($membership, 'leave.manage')
            && $selected !== null
            && $selected !== $membership->employee_id) {
            return $this->forbidden($request, 'Karyawan hanya dapat mengajukan cuti untuk dirinya sendiri.', 'leave.request.denied');
        }

        $employee = $this->resolveEmployee($request, $membership, $selected);

        if (! $employee instanceof Employee && TenantContext::can($membership, 'leave.manage')) {
            $employee = Employee::query()->where('status', 'active')->orderBy('full_name')->first();
        }

        if (! $employee instanceof Employee) {
            return $this->forbidden($request, 'Pengajuan cuti memerlukan karyawan dengan membership aktif.', 'leave.request.denied');
        }

        if (! $this->requestPolicy()->createFor($request->user(), $employee)) {
            return $this->forbidden($request, 'Anda tidak dapat mengajukan cuti untuk karyawan ini.', 'leave.request.denied', $employee->id);
        }

        $data = $this->presenter->createForm($membership, null, $employee->id);

        return view('leave.create', array_merge(
            $this->presenter->shell($request, $membership, 'Ajukan cuti', 'leave', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Cuti & izin', 'href' => route('leave.index')],
                ['label' => 'Ajukan cuti', 'href' => null],
            ]),
            $data,
        ));
    }

    public function store(LeaveStoreRequest $request): RedirectResponse|SymfonyResponse
    {
        $membership = $this->membership();
        $requestedEmployeeId = $this->stringOrNull($request->input('employee_id'));

        if (! TenantContext::can($membership, 'leave.manage')
            && $requestedEmployeeId !== null
            && $requestedEmployeeId !== $membership->employee_id) {
            return $this->forbidden($request, 'Karyawan hanya dapat mengajukan cuti untuk dirinya sendiri.', 'leave.request.denied');
        }

        $employee = $this->resolveEmployee($request, $membership, $requestedEmployeeId);

        if (! $employee instanceof Employee) {
            return $this->invalid($request, 'Pilih karyawan target untuk pengajuan on-behalf.', route('leave.create'));
        }

        if (! $this->requestPolicy()->createFor($request->user(), $employee)) {
            return $this->forbidden($request, 'Anda tidak dapat mengajukan cuti untuk karyawan ini.', 'leave.request.denied', $employee->id);
        }

        try {
            $leaveRequest = $this->requests->createDraft(
                data: $request->validated(),
                employee: $employee,
                actor: $membership,
                uploads: $this->uploads($request),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (IdempotencyConflictException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('leave.create'));
        }

        session()->flash('status', 'Draft disimpan.');

        return redirect()->route('leave.show', $leaveRequest);
    }

    public function show(Request $request, string $leaveRequest): View|SymfonyResponse
    {
        $leaveRequest = $this->findRequest($leaveRequest);

        if (! $this->requestPolicy()->view($request->user(), $leaveRequest)) {
            return $this->forbidden($request, 'Anda tidak memiliki izin membuka pengajuan cuti ini.', 'leave.request.view', $leaveRequest->id);
        }

        $membership = $this->membership();
        $can = [
            'cancel' => $this->requestPolicy()->cancel($request->user(), $leaveRequest),
            'edit_draft' => $this->requestPolicy()->update($request->user(), $leaveRequest),
            'submit' => $this->requestPolicy()->submit($request->user(), $leaveRequest),
            'download_attachment' => $this->requestPolicy()->viewAny($request->user()),
            'view_reason' => $this->canViewReason($membership, $leaveRequest),
        ];

        $data = $this->presenter->detail($leaveRequest, $membership, $can);

        return view('leave.show', array_merge(
            $this->presenter->shell($request, $membership, 'Pengajuan cuti', 'leave', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Cuti & izin', 'href' => route('leave.index')],
                ['label' => 'Detail pengajuan', 'href' => null],
            ]),
            $data,
        ));
    }

    public function edit(Request $request, string $leaveRequest): View|SymfonyResponse
    {
        $leaveRequest = $this->findRequest($leaveRequest);

        if (! $this->requestPolicy()->update($request->user(), $leaveRequest)) {
            return $this->forbidden($request, 'Hanya draft pengajuan yang dapat diubah oleh pemohon atau HR/Admin.', 'leave.request.update', $leaveRequest->id);
        }

        $membership = $this->membership();
        $data = $this->presenter->createForm($membership, $leaveRequest);

        // The edit screen pre-fills from the persisted draft unless a failed
        // PATCH for *this* draft flashed old input back to the session.
        //
        // Session old input is global, so `old() !== []` alone can leak values
        // from another form (e.g. a failed create or a different draft). Every
        // draft starts at version 1, so `expected_version` is a concurrency
        // guard, not a draft identity — using it to scope old input poisons one
        // v1 draft with another. The edit form therefore posts a hidden
        // `draft_id`; trust old input only when it belongs to the draft being
        // edited, otherwise re-read the row so a failed SUBMIT (whose form has
        // no `draft_id`) or another draft's failed PATCH cannot blank/poison it.
        $oldInput = $request->old();
        $oldAction = is_array($oldInput) ? ($oldInput['action'] ?? null) : null;
        $oldDraftId = is_array($oldInput) ? ($oldInput['draft_id'] ?? null) : null;
        $oldBelongsToDraft = $oldAction === 'draft'
            && is_scalar($oldDraftId)
            && (string) $oldDraftId === (string) $leaveRequest->id;

        if (! $oldBelongsToDraft) {
            $data['old'] = $this->draftFormValues($leaveRequest);

            // Errors flashed by a failed PATCH for a *different* draft must not
            // surface on this draft's form.
            if (is_scalar($oldDraftId) && (string) $oldDraftId !== (string) $leaveRequest->id) {
                $data['errors'] = [];
            }
        }

        // The edit form emits this marker so a failed PATCH carries the draft
        // identity back to `edit()`; the create form never posts it.
        $data['form']['draft_id'] = $leaveRequest->id;

        return view('leave.edit', array_merge(
            $this->presenter->shell($request, $membership, 'Edit draft cuti', 'leave', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Cuti & izin', 'href' => route('leave.index')],
                ['label' => 'Detail', 'href' => route('leave.show', $leaveRequest)],
                ['label' => 'Edit draft', 'href' => null],
            ]),
            $data,
        ));
    }

    public function update(LeaveStoreRequest $request, string $leaveRequest): RedirectResponse|SymfonyResponse
    {
        $leaveRequest = $this->findRequest($leaveRequest);

        if (! $this->requestPolicy()->update($request->user(), $leaveRequest)) {
            return $this->forbidden($request, 'Hanya draft pengajuan yang dapat diubah oleh pemohon atau HR/Admin.', 'leave.request.update', $leaveRequest->id);
        }

        try {
            $leaveRequest = $this->requests->updateDraft(
                request: $leaveRequest,
                data: $request->validated(),
                actor: $this->membership(),
                uploads: $this->uploads($request),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (StaleLeaveRequestException $exception) {
            return $this->stale($request, $exception);
        } catch (LeaveConflictException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('leave.show', $leaveRequest));
        }

        session()->flash('status', 'Draft diperbarui.');

        return redirect()->route('leave.show', $leaveRequest);
    }

    public function submit(LeaveSubmitRequest $request, string $leaveRequest): RedirectResponse|SymfonyResponse
    {
        $leaveRequest = $this->findRequest($leaveRequest);

        if (! $this->requestPolicy()->submit($request->user(), $leaveRequest)
            && ! $this->canReplaySubmit($request, $leaveRequest)) {
            return $this->forbidden($request, 'Hanya draft pengajuan yang dapat dikirim oleh pemohon atau HR/Admin.', 'leave.request.submit', $leaveRequest->id);
        }

        try {
            $leaveRequest = $this->requests->submit(
                request: $leaveRequest,
                data: $request->validated(),
                actor: $this->membership(),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (StaleLeaveRequestException $exception) {
            return $this->stale($request, $exception);
        } catch (NoApproverException|AttachmentNotReadyException|LeaveConflictException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('leave.show', $leaveRequest));
        } catch (IdempotencyConflictException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('leave.show', $leaveRequest));
        }

        session()->flash('status', 'Pengajuan dikirim; menunggu approval.');

        return redirect()->route('leave.show', $leaveRequest);
    }

    public function cancel(LeaveCancelRequest $request, string $leaveRequest): RedirectResponse|SymfonyResponse
    {
        $leaveRequest = $this->findRequest($leaveRequest);

        if (! $this->requestPolicy()->cancel($request->user(), $leaveRequest)) {
            return $this->forbidden($request, 'Pengajuan pada status atau waktu ini tidak dapat dibatalkan oleh peran Anda.', 'leave.request.cancel', $leaveRequest->id);
        }

        $wasApproved = $leaveRequest->status === LeaveRequest::STATUS_APPROVED;

        try {
            $leaveRequest = $this->requests->cancel(
                request: $leaveRequest,
                data: $request->validated(),
                actor: $this->membership(),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (StaleLeaveRequestException $exception) {
            return $this->stale($request, $exception);
        } catch (LeaveConflictException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('leave.show', $leaveRequest));
        } catch (IdempotencyConflictException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('leave.show', $leaveRequest));
        }

        session()->flash('status', $wasApproved
            ? 'Pengajuan dibatalkan; reversal dibuat.'
            : 'Pengajuan dibatalkan.');

        return redirect()->route('leave.show', $leaveRequest);
    }

    public function downloadAttachment(Request $request, string $leaveRequest, string $attachment): SymfonyResponse
    {
        $leaveRequest = $this->findRequest($leaveRequest);

        if (! $this->requestPolicy()->view($request->user(), $leaveRequest)) {
            return $this->forbidden($request, 'Anda tidak memiliki izin mengunduh lampiran ini.', 'leave.attachment.download', $leaveRequest->id);
        }

        $file = $this->attachments->find($leaveRequest, $attachment);

        if (! $file instanceof FileObject) {
            $this->recordDenied($request, 'leave.attachment.not_found', $leaveRequest->id);

            abort(404);
        }

        $subject = $this->attachments->subject($file, $leaveRequest);

        if (! $this->requestPolicy()->downloadAttachment($request->user(), $subject)) {
            return $this->forbidden($request, 'Lampiran belum lolos pemindaian atau tidak dapat diunduh.', 'leave.attachment.download', $file->id);
        }

        try {
            $content = $this->files->downloadContent(
                $file,
                fn (FileObject $candidate): bool => $this->requestPolicy()->downloadAttachment(
                    $request->user(),
                    $this->attachments->subject($candidate, $leaveRequest),
                ),
            );
        } catch (FileDownloadDeniedException) {
            return $this->forbidden($request, 'Lampiran belum dapat diunduh.', 'leave.attachment.download', $file->id);
        }

        $this->audit->recordSuccess(new AuditContext(
            action: 'leave.attachment.download',
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: 'leave_request',
            entityId: $leaveRequest->id,
            correlationId: $this->correlation($request),
            changedFields: [],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        ));

        return response()->streamDownload(static function () use ($content): void {
            echo $content;
        }, $file->original_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function canViewReason(Membership $membership, LeaveRequest $leaveRequest): bool
    {
        if (TenantContext::can($membership, 'leave.manage')) {
            return true;
        }

        if ($leaveRequest->requesterMembershipId() === $membership->id) {
            return true;
        }

        return $leaveRequest->resolvedApproverMembershipId() === $membership->id
            || $leaveRequest->activeDelegationMembershipId() === $membership->id;
    }

    private function canReplaySubmit(Request $request, LeaveRequest $leaveRequest): bool
    {
        $key = $request->input('idempotency_key');
        $membership = $this->membership();

        if (! is_string($key) || trim($key) === '') {
            return false;
        }

        return IdempotencyRecord::query()
            ->where('tenant_id', $leaveRequest->tenant_id)
            ->where('actor_membership_id', $membership->id)
            ->where('operation', LeaveRequestService::IDEMPOTENCY_SUBMIT)
            ->where('idempotency_key', $key)
            ->exists();
    }

    private function scopeAllowed(Membership $membership, ?string $scope): bool
    {
        if ($scope === null || $scope === 'mine') {
            return true;
        }

        if (TenantContext::can($membership, 'leave.manage')) {
            return true;
        }

        return $scope === 'team'
            && TenantContext::can($membership, 'leave.approve')
            && $membership->employee_id !== null;
    }

    private function resolveEmployee(Request $request, Membership $membership, ?string $employeeId): ?Employee
    {
        if (TenantContext::can($membership, 'leave.manage')) {
            if ($employeeId === null) {
                return null;
            }

            $employee = Employee::query()->whereKey($employeeId)->first();

            if (! $employee instanceof Employee) {
                if ($this->employeeExistsOutsideTenant($employeeId)) {
                    $this->recordDenied($request, 'leave.employee.cross_tenant', $employeeId);

                    abort(404);
                }

                return null;
            }

            return $employee;
        }

        if ($membership->employee_id === null) {
            return null;
        }

        return Employee::query()->whereKey($membership->employee_id)->first();
    }

    private function employeeExistsOutsideTenant(string $employeeId): bool
    {
        return TenantContext::runWithoutTenant(
            static fn (): bool => Employee::withoutGlobalScopes()->whereKey($employeeId)->exists(),
        );
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function uploads(Request $request): array
    {
        $files = $request->file('attachments');

        if ($files === null) {
            return [];
        }

        return is_array($files) ? array_values($files) : [$files];
    }

    private function membership(): Membership
    {
        $membership = TenantContext::membership();

        if (! $membership instanceof Membership) {
            abort(404);
        }

        return $membership;
    }

    private function findRequest(string $id): LeaveRequest
    {
        $request = LeaveRequest::query()->whereKey($id)->first();

        if (! $request instanceof LeaveRequest) {
            abort(404);
        }

        return $request;
    }

    private function requestPolicy(): LeaveRequestPolicy
    {
        return app(LeaveRequestPolicy::class);
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function draftFormValues(LeaveRequest $request): array
    {
        return [
            'employee_id' => $request->employee_id,
            'leave_policy_id' => $request->leave_policy_id,
            'start_date' => $request->startDate(),
            'end_date' => $request->endDate(),
            'duration_type' => $request->duration_type,
            'half_day_period' => $request->half_day_period,
            'start_time' => $this->timeInput($request->start_time),
            'end_time' => $this->timeInput($request->end_time),
            'request_type' => $request->request_type,
            'reason' => $request->reason,
        ];
    }

    /**
     * Normalise a stored time value to the `H:i` shape the time input expects.
     *
     * Storage may hand back `HH:MM:SS`, `HH:MM` or garbage; never blind-slice
     * the string (that turns `2026-12-20 ...` into `2026-`). Anything that is
     * not an `HH:MM` prefix returns null so the field falls back to empty.
     */
    private function timeInput(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        if (preg_match('/^\d{2}:\d{2}/', trim($value), $matches) !== 1) {
            return null;
        }

        return $matches[0];
    }

    private function correlation(Request $request): ?string
    {
        $correlation = $request->attributes->get('correlation_id');

        return is_string($correlation) && $correlation !== '' ? $correlation : null;
    }

    private function recordDenied(Request $request, string $action, ?string $entityId = null): void
    {
        if (! TenantContext::hasTenant()) {
            return;
        }

        $context = new AuditContext(
            action: $action,
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: $entityId !== null ? 'leave_request' : null,
            entityId: $entityId,
            correlationId: $this->correlation($request),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        try {
            $this->audit->recordDenied($context);
        } catch (AuditTransactionSafetyException) {
            if (app()->environment('testing')) {
                $this->audit->record($context->withOutcome(AuditEvent::OUTCOME_DENIED));
            }
        }
    }

    private function forbidden(Request $request, string $message, string $action, ?string $entityId = null): Response
    {
        $this->recordDenied($request, $action, $entityId);

        return response()->view('errors.t11-403', [
            'pageError' => [
                'message' => $message,
                'correlation' => $this->correlation($request),
                'retryHref' => route('leave.index'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 403);
    }

    private function conflict(Request $request, string $message, string $retryHref, ?array $stale = null): Response
    {
        return response()->view('errors.t11-409', [
            'pageError' => [
                'message' => $message,
                'correlation' => $this->correlation($request),
                'retryHref' => $retryHref,
            ],
            'stale' => $stale,
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 409);
    }

    private function stale(Request $request, StaleLeaveRequestException $exception): Response
    {
        $leaveRequest = $exception->request();

        return $this->conflict(
            $request,
            $exception->getMessage(),
            route('leave.show', $leaveRequest),
            [
                'currentVersion' => $exception->currentVersion(),
                'updatedAt' => $exception->updatedAt(),
                'reloadHref' => route('leave.show', $leaveRequest),
            ],
        );
    }

    private function invalid(Request $request, string $message, string $retryHref, int $status = 422): Response
    {
        return response()->view('errors.t11-422', [
            'pageError' => [
                'message' => $message,
                'correlation' => $this->correlation($request),
                'retryHref' => $retryHref,
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], $status);
    }
}
