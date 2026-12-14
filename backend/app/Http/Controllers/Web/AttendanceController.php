<?php

namespace App\Http\Controllers\Web;

use App\Domain\Attendance\AttendanceCalendar;
use App\Domain\Attendance\AttendancePresenter;
use App\Domain\Attendance\ClockService;
use App\Domain\Attendance\CorrectionService;
use App\Domain\Attendance\Exceptions\AttendanceException;
use App\Domain\Attendance\Exceptions\DuplicateClockException;
use App\Domain\Attendance\Exceptions\DuplicatePeriodLockException;
use App\Domain\Attendance\Exceptions\InvalidClockSequenceException;
use App\Domain\Attendance\Exceptions\PeriodLockedException;
use App\Domain\Attendance\Exceptions\StaleCorrectionException;
use App\Domain\Attendance\PeriodLockService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceIndexRequest;
use App\Http\Requests\Attendance\ClockRequest;
use App\Http\Requests\Attendance\CorrectionCreateRequest;
use App\Http\Requests\Attendance\CorrectionRequest;
use App\Http\Requests\Attendance\CorrectionSubmitRequest;
use App\Http\Requests\Attendance\PeriodLockRequest;
use App\Http\Requests\Attendance\PeriodUnlockRequest;
use App\Http\Requests\Attendance\ScheduleIndexRequest;
use App\Models\AttendanceCorrection;
use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\PeriodLock;
use App\Models\TenantContext;
use App\Policies\AttendanceCorrectionPolicy;
use App\Policies\AttendanceEventPolicy;
use App\Policies\PeriodLockPolicy;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use App\Services\Outbox\IdempotencyConflictException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * T13 attendance screens and mutations (contract §1–§6).
 *
 * Thin controller: Form Requests validate, Policies authorize, domain services
 * own transactions/locks/audit. Blade views are FE-owned; this controller only
 * supplies the contract-shaped arrays.
 */
class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendancePresenter $presenter,
        private readonly ClockService $clock,
        private readonly CorrectionService $corrections,
        private readonly PeriodLockService $locks,
        private readonly AuditService $audit,
    ) {}

    public function index(AttendanceIndexRequest $request): View|SymfonyResponse
    {
        $membership = $this->membership();

        if (! $this->eventPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Daftar absensi tidak tersedia untuk peran ini.', 'attendance.index.denied');
        }

        $data = $this->presenter->index($request->validated(), $membership);

        return view('attendance.index', array_merge(
            $this->presenter->shell($request, $membership, 'Absensi', 'attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Absensi', 'href' => null],
            ]),
            $data,
        ));
    }

    public function schedule(ScheduleIndexRequest $request): View|SymfonyResponse
    {
        $membership = $this->membership();

        if (! $this->eventPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Jadwal absensi tidak tersedia untuk peran ini.', 'attendance.schedule.denied');
        }

        $data = $this->presenter->schedule($request->validated(), $membership);

        return view('attendance.schedule', array_merge(
            $this->presenter->shell($request, $membership, 'Jadwal & shift', 'attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Absensi', 'href' => route('attendance.index')],
                ['label' => 'Jadwal', 'href' => null],
            ]),
            $data,
        ));
    }

    public function shifts(Request $request): View|SymfonyResponse
    {
        $membership = $this->membership();

        if (! $this->eventPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Master shift tidak tersedia untuk peran ini.', 'attendance.shifts.denied');
        }

        $data = $this->presenter->shifts();

        return view('attendance.shifts', array_merge(
            $this->presenter->shell($request, $membership, 'Master shift', 'attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Absensi', 'href' => route('attendance.index')],
                ['label' => 'Master shift', 'href' => null],
            ]),
            $data,
        ));
    }

    public function clockShow(Request $request): View|SymfonyResponse
    {
        $membership = $this->membership();
        $employee = $this->selectedEmployee($request, $membership);

        if (! $employee instanceof Employee) {
            return $this->forbidden($request, 'Clock in/out hanya tersedia untuk karyawan dengan membership aktif.', 'attendance.clock.denied');
        }

        if (! $this->eventPolicy()->clockFor($request->user(), $employee)) {
            return $this->forbidden($request, 'Anda tidak dapat mencatat clock untuk karyawan ini.', 'attendance.clock.denied', $employee->id);
        }

        $employees = $this->employeesForOnBehalf($membership);
        $requestedDate = $request->query('work_date');
        $workDate = is_string($requestedDate) && $requestedDate !== ''
            ? $requestedDate
            : AttendanceCalendar::localNow()->toDateString();

        $data = $this->presenter->clock($employee, $workDate, $employees, $membership);

        return view('attendance.clock', array_merge(
            $this->presenter->shell($request, $membership, 'Clock in/out', 'attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Absensi', 'href' => route('attendance.index')],
                ['label' => 'Clock', 'href' => null],
            ]),
            $data,
        ));
    }

    public function clockStore(ClockRequest $request): RedirectResponse|SymfonyResponse
    {
        $membership = $this->membership();

        if ($this->requiresEmployeeSelection($request, $membership)) {
            return $this->invalid($request, 'Pilih karyawan target untuk clock on-behalf.', route('attendance.clock.show'));
        }

        $employee = $this->selectedEmployee($request, $membership);
        $validated = $request->validated();

        if (! $employee instanceof Employee
            || ! $this->eventPolicy()->clockFor($request->user(), $employee)) {
            return $this->forbidden($request, 'Anda tidak dapat mencatat clock untuk karyawan ini.', 'attendance.clock.denied', $employee?->id);
        }

        try {
            $this->clock->clock(
                employee: $employee,
                actor: $membership,
                eventType: (string) $validated['event_type'],
                clientEventId: (string) $validated['client_event_id'],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (DuplicateClockException|InvalidClockSequenceException $exception) {
            return $this->attendanceError($request, $exception, 'attendance.clock');
        }

        session()->flash('status', 'Absensi tercatat.');

        return redirect()->route('attendance.index');
    }

    public function correctionCreate(CorrectionCreateRequest $request): View|SymfonyResponse
    {
        $membership = $this->membership();
        $employee = $this->selectedEmployee($request, $membership);

        if (! $employee instanceof Employee) {
            return $this->forbidden($request, 'Koreksi hanya tersedia untuk karyawan dengan membership aktif.', 'attendance.correction.denied');
        }

        if (! $this->correctionPolicy()->createFor($request->user(), $employee)) {
            return $this->forbidden($request, 'Anda tidak dapat mengajukan koreksi untuk karyawan ini.', 'attendance.correction.denied', $employee->id);
        }

        $data = $this->presenter->correctionForm(
            $employee,
            is_string($request->query('work_date')) ? $request->query('work_date') : null,
            is_string($request->query('attendance_event_id')) ? $request->query('attendance_event_id') : null,
            $membership,
        );

        if (TenantContext::can($membership, 'attendance.manage')) {
            $data['employees'] = $this->employeeOptions($this->employeesForOnBehalf($membership));
        }

        return view('attendance.corrections.create', array_merge(
            $this->presenter->shell($request, $membership, 'Ajukan koreksi', 'attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Absensi', 'href' => route('attendance.index')],
                ['label' => 'Koreksi', 'href' => null],
            ]),
            $data,
        ));
    }

    public function correctionStore(CorrectionRequest $request): RedirectResponse|SymfonyResponse
    {
        $membership = $this->membership();
        $validated = $request->validated();

        if ($this->requiresEmployeeSelection($request, $membership)) {
            return $this->invalid($request, 'Pilih karyawan target untuk koreksi on-behalf.', route('attendance.corrections.create'));
        }

        $employee = $this->selectedEmployee($request, $membership);

        if (! $employee instanceof Employee
            || ! $this->correctionPolicy()->createFor($request->user(), $employee)) {
            return $this->forbidden($request, 'Anda tidak dapat mengajukan koreksi untuk karyawan ini.', 'attendance.correction.denied', $employee?->id);
        }

        try {
            $correction = $this->corrections->createAndSubmit(
                data: $validated,
                employee: $employee,
                actor: $membership,
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (AttendanceException $exception) {
            return $this->attendanceError($request, $exception, 'attendance.correction.submit');
        } catch (IdempotencyConflictException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('attendance.corrections.create'));
        }

        session()->flash('status', 'Koreksi diajukan; menunggu approval.');

        return redirect()->route('attendance.corrections.show', $correction);
    }

    public function correctionShow(Request $request, string $correction): View|SymfonyResponse
    {
        $row = $this->findCorrection($request, $correction, 'attendance.correction.view');

        if (! $this->correctionPolicy()->view($request->user(), $row)) {
            return $this->forbidden($request, 'Anda tidak memiliki izin membuka koreksi ini.', 'attendance.correction.view', $row->id);
        }

        $membership = $this->membership();
        $data = $this->presenter->correctionDetail($row, $membership, true);

        return view('attendance.corrections.show', array_merge(
            $this->presenter->shell($request, $membership, 'Detail koreksi', 'attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Absensi', 'href' => route('attendance.index')],
                ['label' => 'Koreksi', 'href' => route('attendance.corrections.create')],
                ['label' => 'Detail', 'href' => null],
            ]),
            $data,
        ));
    }

    public function correctionEdit(Request $request, string $correction): View|SymfonyResponse
    {
        $row = $this->findCorrection($request, $correction, 'attendance.correction.update');

        if (! $this->correctionPolicy()->update($request->user(), $row)) {
            return $this->forbidden($request, 'Hanya draft koreksi yang dapat diubah oleh pemohon atau HR/Admin.', 'attendance.correction.update', $row->id);
        }

        $membership = $this->membership();
        $data = $this->presenter->correctionEdit($row, $membership);

        return view('attendance.corrections.edit', array_merge(
            $this->presenter->shell($request, $membership, 'Ubah draft koreksi', 'attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Absensi', 'href' => route('attendance.index')],
                ['label' => 'Koreksi', 'href' => route('attendance.corrections.show', $row)],
                ['label' => 'Ubah draft', 'href' => null],
            ]),
            $data,
        ));
    }

    public function correctionUpdate(CorrectionRequest $request, string $correction): RedirectResponse|SymfonyResponse
    {
        $row = $this->findCorrection($request, $correction, 'attendance.correction.update');

        if (! $this->correctionPolicy()->update($request->user(), $row)) {
            return $this->forbidden($request, 'Hanya draft koreksi yang dapat diubah oleh pemohon atau HR/Admin.', 'attendance.correction.update', $row->id);
        }

        try {
            $row = $this->corrections->updateDraft(
                correction: $row,
                data: $request->validated(),
                actor: $this->membership(),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (AttendanceException $exception) {
            return $this->attendanceError($request, $exception, 'attendance.correction.update');
        }

        session()->flash('status', 'Draft koreksi diperbarui.');

        return redirect()->route('attendance.corrections.show', $row);
    }

    public function correctionSubmit(CorrectionSubmitRequest $request, string $correction): RedirectResponse|SymfonyResponse
    {
        $row = $this->findCorrection($request, $correction, 'attendance.correction.submit');

        if (! $this->correctionPolicy()->submit($request->user(), $row)) {
            return $this->forbidden($request, 'Hanya draft koreksi yang dapat diajukan oleh pemohon atau HR/Admin.', 'attendance.correction.submit', $row->id);
        }

        try {
            $row = $this->corrections->submitExisting(
                correction: $row,
                data: $request->validated(),
                actor: $this->membership(),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (AttendanceException $exception) {
            return $this->attendanceError($request, $exception, 'attendance.correction.submit');
        } catch (IdempotencyConflictException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('attendance.corrections.show', $row));
        }

        session()->flash('status', 'Koreksi diajukan; menunggu approval.');

        return redirect()->route('attendance.corrections.show', $row);
    }

    public function periodLocks(Request $request): View|SymfonyResponse
    {
        $membership = $this->membership();

        if (! $this->periodLockPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Periode lock hanya tersedia untuk Admin/HR.', 'attendance.period_lock.denied');
        }

        $data = $this->presenter->periodLocks();

        return view('attendance.period-locks', array_merge(
            $this->presenter->shell($request, $membership, 'Periode lock', 'attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Absensi', 'href' => route('attendance.index')],
                ['label' => 'Periode lock', 'href' => null],
            ]),
            $data,
        ));
    }

    public function periodLockStore(PeriodLockRequest $request): RedirectResponse|SymfonyResponse
    {
        if (! $this->periodLockPolicy()->manage($request->user())) {
            return $this->forbidden($request, 'Periode lock hanya tersedia untuk Admin/HR.', 'attendance.period_lock.denied');
        }

        try {
            $this->locks->lock(
                period: (string) $request->validated()['period'],
                actor: $this->membership(),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (DuplicatePeriodLockException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('attendance.period-locks.index'));
        } catch (InvalidArgumentException $exception) {
            return $this->invalid($request, $exception->getMessage(), route('attendance.period-locks.index'));
        }

        session()->flash('status', 'Periode dikunci.');

        return redirect()->route('attendance.period-locks.index');
    }

    public function periodLockUnlock(PeriodUnlockRequest $request, string $periodLock): RedirectResponse|SymfonyResponse
    {
        $row = $this->findPeriodLock($request, $periodLock, 'attendance.period_lock.unlock');

        if (! $this->periodLockPolicy()->manage($request->user())) {
            return $this->forbidden($request, 'Periode lock hanya tersedia untuk Admin/HR.', 'attendance.period_lock.denied', $row->id);
        }

        try {
            $this->locks->unlock(
                lock: $row,
                reason: (string) $request->validated()['reason'],
                actor: $this->membership(),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (InvalidArgumentException $exception) {
            return $this->invalid($request, $exception->getMessage(), route('attendance.period-locks.index'));
        }

        session()->flash('status', 'Periode dibuka.');

        return redirect()->route('attendance.period-locks.index');
    }

    private function selectedEmployee(Request $request, Membership $membership): ?Employee
    {
        $requested = $request->input('employee_id', $request->query('employee_id'));
        $requested = is_string($requested) && $requested !== '' ? $requested : null;

        if ($requested !== null) {
            $employee = Employee::query()->whereKey($requested)->first();

            if (! $employee instanceof Employee) {
                if ($this->employeeExistsOutsideTenant($requested)) {
                    $this->recordDenied($request, 'attendance.employee.cross_tenant', $requested);

                    abort(404);
                }

                return null;
            }

            if (! TenantContext::can($membership, 'attendance.manage') && $membership->employee_id !== $employee->id) {
                return null;
            }

            return $employee;
        }

        if (TenantContext::can($membership, 'attendance.manage')) {
            if (is_string($membership->employee_id)) {
                $self = Employee::query()->whereKey($membership->employee_id)->first();

                if ($self instanceof Employee) {
                    return $self;
                }
            }

            return Employee::query()->where('status', 'active')->orderBy('full_name')->first();
        }

        return is_string($membership->employee_id)
            ? Employee::query()->whereKey($membership->employee_id)->first()
            : null;
    }

    private function requiresEmployeeSelection(Request $request, Membership $membership): bool
    {
        return TenantContext::can($membership, 'attendance.manage')
            && ! $request->filled('employee_id');
    }

    private function employeeExistsOutsideTenant(string $employeeId): bool
    {
        return TenantContext::runWithoutTenant(
            static fn (): bool => Employee::withoutGlobalScopes()->whereKey($employeeId)->exists(),
        );
    }

    /**
     * @return list<Employee>
     */
    private function employeesForOnBehalf(Membership $membership): array
    {
        if (! TenantContext::can($membership, 'attendance.manage')) {
            return [];
        }

        return Employee::query()
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get()
            ->all();
    }

    /**
     * @param  list<Employee>  $employees
     * @return list<array{id:string,name:string,number:string}>
     */
    private function employeeOptions(array $employees): array
    {
        return array_map(static fn (Employee $employee): array => [
            'id' => $employee->id,
            'name' => $employee->full_name,
            'number' => $employee->employee_number,
        ], $employees);
    }

    private function findCorrection(Request $request, string $id, string $action): AttendanceCorrection
    {
        $row = AttendanceCorrection::query()->whereKey($id)->first();

        if (! $row instanceof AttendanceCorrection) {
            $this->recordDenied($request, $action, null);

            abort(404);
        }

        return $row;
    }

    private function findPeriodLock(Request $request, string $id, string $action): PeriodLock
    {
        $row = PeriodLock::query()->whereKey($id)->first();

        if (! $row instanceof PeriodLock) {
            $this->recordDenied($request, $action, null);

            abort(404);
        }

        return $row;
    }

    private function attendanceError(Request $request, AttendanceException $exception, string $action): SymfonyResponse
    {
        $this->recordDenied($request, $action);

        $membership = TenantContext::membership();
        $canManageLocks = $membership instanceof Membership && TenantContext::can($membership, 'attendance.lock');

        // Employees cannot open the period-lock screen (403); send self
        // submitters back to the attendance list instead.
        $retry = match (true) {
            $exception instanceof StaleCorrectionException => route('attendance.index'),
            $exception instanceof PeriodLockedException => $canManageLocks
                ? route('attendance.period-locks.index')
                : route('attendance.index'),
            default => route('attendance.index'),
        };

        $stale = null;

        if ($exception instanceof StaleCorrectionException) {
            $stale = [
                'currentVersion' => $exception->currentVersion,
                'updatedAt' => null,
                'reloadHref' => $retry,
            ];
        }

        if ($exception->httpStatus() === 422) {
            return $this->invalid($request, $exception->getMessage(), $retry, 422);
        }

        return $this->conflict($request, $exception->getMessage(), $retry, $stale);
    }

    private function membership(): Membership
    {
        $membership = TenantContext::membership();

        if (! $membership instanceof Membership) {
            abort(404);
        }

        return $membership;
    }

    private function eventPolicy(): AttendanceEventPolicy
    {
        return app(AttendanceEventPolicy::class);
    }

    private function correctionPolicy(): AttendanceCorrectionPolicy
    {
        return app(AttendanceCorrectionPolicy::class);
    }

    private function periodLockPolicy(): PeriodLockPolicy
    {
        return app(PeriodLockPolicy::class);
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
            entityType: $entityId !== null ? 'attendance' : null,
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
                'retryHref' => route('attendance.index'),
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
