<?php

namespace App\Services\Dashboard;

use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Invitation;
use App\Models\LeaveAccount;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Server-side aggregation for the role-aware R1 dashboard.
 *
 * Tenant and membership always come from the trusted {@see TenantContext}
 * (established by middleware from the active membership), never from request
 * input. Every widget is both permission-gated and scope-limited:
 *  - Admin/HR (tenant managers) see tenant-wide aggregates;
 *  - Manager sees only direct reports (active assignment) and assigned approvals;
 *  - Employee sees only their own data;
 *  - Auditor sees read-only aggregate/audit metadata and no private detail.
 *
 * The service never reads `employee_private` and never returns NIK, NPWP,
 * address, birth date, salary or any other private field. Numbers are computed
 * on the server; the Blade view only renders the arrays returned here.
 *
 * @phpstan-type Kpi array{key:string,label:string,value:string,hint:?string,href:?string}
 * @phpstan-type Badge array{tone:string,label:string}
 * @phpstan-type ActionItem array{title:string,meta:?string,badge:Badge,href:?string,action_label:?string}
 * @phpstan-type TableRow array{id:string,cells:array<string,mixed>}
 */
final class DashboardService
{
    private const LIST_LIMIT = 8;

    private const UPCOMING_DAYS = 7;

    private const LATE_GRACE_MINUTES = 15;

    private const SCOPE_TENANT = 'tenant';

    private const SCOPE_TEAM = 'team';

    private const SCOPE_SELF = 'self';

    private const SCOPE_NONE = 'none';

    /**
     * Build every dashboard section for one membership.
     *
     * @return array<string, mixed>
     */
    public function build(Membership $membership): array
    {
        $timezone = TenantContext::timezone();
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();

        $scope = $this->resolveScope($membership);
        $employeeIds = $this->scopeEmployeeIds($membership, $scope);
        $auditAllowed = TenantContext::can($membership, 'audit.view');
        $notificationAllowed = TenantContext::can($membership, 'notification.view');

        $attendance = $scope === self::SCOPE_NONE
            ? null
            : $this->attendanceSnapshot($employeeIds, $today, $now, $scope);

        $unread = $notificationAllowed
            ? $this->unreadNotificationCount($membership)
            : 0;

        return [
            'scope' => $scope,
            'scope_label' => $this->scopeLabel($scope),
            'role_label' => $this->roleLabel($membership),
            'date_label' => $this->longDate($now),
            'greeting' => $this->greeting($now),
            'quick_actions' => $this->quickActions($membership, $scope),
            'onboarding' => $this->onboarding($membership, $scope),
            'kpis' => $this->kpis($membership, $scope, $employeeIds, $attendance, $unread),
            'actions' => $this->actions($membership, $scope, $employeeIds, $timezone),
            'today_panel' => $this->todayPanel($membership, $scope, $employeeIds, $attendance),
            'upcoming_leave' => $this->upcomingLeave($membership, $employeeIds, $today),
            'activity' => $this->activity($membership, $auditAllowed, $notificationAllowed, $timezone),
        ];
    }

    // ---------------------------------------------------------------- scope

    private function resolveScope(Membership $membership): string
    {
        if ($this->managesTenant($membership)) {
            return self::SCOPE_TENANT;
        }

        $employeeId = $membership->employee_id;

        if (! is_string($employeeId) || $employeeId === '') {
            return self::SCOPE_NONE;
        }

        // Team scope is derived from the data (active direct reports or
        // pending approvals assigned to this membership) and the relevant
        // permissions, not a hard-coded role name. This keeps the "menunggu
        // approval saya" widget visible for an approver who currently has no
        // direct reports (e.g. after a reassignment or via delegation).
        $hasTeamPermission = TenantContext::can($membership, 'attendance.view')
            || TenantContext::can($membership, 'leave.view')
            || TenantContext::can($membership, 'approval.view');

        $hasDirectReports = $hasTeamPermission && EmploymentAssignment::query()
            ->where('manager_employee_id', $employeeId)
            ->effectiveOn(TenantContext::today())
            ->exists();

        $hasAssignedApproval = TenantContext::can($membership, 'approval.view')
            && $this->assignedApprovalQuery($membership)->exists();

        if ($hasDirectReports || $hasAssignedApproval) {
            return self::SCOPE_TEAM;
        }

        if (TenantContext::can($membership, 'attendance.view')
            || TenantContext::can($membership, 'leave.view')) {
            return self::SCOPE_SELF;
        }

        return self::SCOPE_NONE;
    }

    private function managesTenant(Membership $membership): bool
    {
        return TenantContext::can($membership, 'attendance.manage')
            || TenantContext::can($membership, 'leave.manage')
            || TenantContext::can($membership, 'employee.manage');
    }

    /**
     * @return list<string>|null Null means the whole tenant.
     */
    private function scopeEmployeeIds(Membership $membership, string $scope): ?array
    {
        if ($scope === self::SCOPE_TENANT) {
            return null;
        }

        $self = $membership->employee_id;

        if (! is_string($self) || $self === '') {
            return [];
        }

        if ($scope === self::SCOPE_TEAM) {
            $today = TenantContext::today();

            $direct = EmploymentAssignment::query()
                ->where('manager_employee_id', $self)
                ->effectiveOn($today)
                ->pluck('employee_id')
                ->filter(static fn (mixed $id): bool => is_string($id) && $id !== '')
                ->values()
                ->all();

            return array_values(array_unique($direct));
        }

        if ($scope === self::SCOPE_SELF) {
            return [$self];
        }

        return [];
    }

    private function scopeLabel(string $scope): string
    {
        return match ($scope) {
            self::SCOPE_TENANT => 'Seluruh tenant',
            self::SCOPE_TEAM => 'Tim langsung Anda',
            self::SCOPE_SELF => 'Data Anda sendiri',
            default => 'Tidak ada cakupan data',
        };
    }

    private function roleLabel(Membership $membership): string
    {
        $roles = $membership->getRoleNames();

        foreach (['Admin', 'HR', 'Auditor', 'Manager', 'Employee'] as $role) {
            if ($roles->contains($role)) {
                return $role;
            }
        }

        $first = $roles->first();

        return is_string($first) && $first !== '' ? $first : 'Anggota';
    }

    // -------------------------------------------------------------- header

    /**
     * @return list<array{label:string,href:string,icon:string}>
     */
    private function quickActions(Membership $membership, string $scope): array
    {
        $actions = [];

        if ($scope === self::SCOPE_TENANT) {
            if (TenantContext::can($membership, 'employee.manage')) {
                $actions[] = ['label' => 'Tambah karyawan', 'href' => route('employees.create'), 'icon' => 'plus'];
            }
            if (TenantContext::can($membership, 'approval.view')) {
                $actions[] = ['label' => 'Approval', 'href' => route('approvals.index'), 'icon' => 'check'];
            }
            if (TenantContext::can($membership, 'report.view')) {
                $actions[] = ['label' => 'Laporan', 'href' => route('reports.index'), 'icon' => 'file'];
            }
        } elseif ($scope === self::SCOPE_TEAM) {
            if (TenantContext::can($membership, 'approval.view')) {
                $actions[] = ['label' => 'Approval', 'href' => route('approvals.index'), 'icon' => 'check'];
            }
            if (TenantContext::can($membership, 'attendance.view')) {
                $actions[] = ['label' => 'Absensi tim', 'href' => route('attendance.index'), 'icon' => 'clock'];
            }
        } elseif ($scope === self::SCOPE_SELF) {
            if (TenantContext::can($membership, 'attendance.clock')) {
                $actions[] = ['label' => 'Clock in/out', 'href' => route('attendance.clock.show'), 'icon' => 'clock'];
            }
            if (TenantContext::can($membership, 'leave.request')) {
                $actions[] = ['label' => 'Ajukan cuti', 'href' => route('leave.create'), 'icon' => 'calendar'];
            }
            if (TenantContext::can($membership, 'notification.view')) {
                $actions[] = ['label' => 'Notifikasi', 'href' => route('notifications.index'), 'icon' => 'inbox'];
            }
        }

        if ($actions === [] && TenantContext::can($membership, 'notification.view')) {
            $actions[] = ['label' => 'Notifikasi', 'href' => route('notifications.index'), 'icon' => 'inbox'];
        }

        return $actions;
    }

    /**
     * New-tenant guidance. Only relevant for tenant-wide roles; a zero count is
     * never shown as an unexplained KPI, the CTA replaces it instead.
     *
     * @return array{show:bool,heading:string,description:string,items:list<array{label:string,href:string,icon:string}>}
     */
    private function onboarding(Membership $membership, string $scope): array
    {
        if ($scope !== self::SCOPE_TENANT) {
            return ['show' => false, 'heading' => '', 'description' => '', 'items' => []];
        }

        $activeEmployees = Employee::query()->where('status', 'active')->count();

        if ($activeEmployees > 0) {
            return ['show' => false, 'heading' => '', 'description' => '', 'items' => []];
        }

        $items = [];

        if (TenantContext::can($membership, 'employee.manage')) {
            $items[] = [
                'label' => 'Tambah karyawan',
                'href' => route('employees.create'),
                'icon' => 'plus',
            ];
        }

        if (TenantContext::can($membership, 'leave.manage') && Route::has('leave.policies.create')) {
            $items[] = [
                'label' => 'Buat kebijakan cuti',
                'href' => route('leave.policies.create'),
                'icon' => 'calendar',
            ];
        }

        return [
            'show' => true,
            'heading' => 'Mulai dengan data organisasi',
            'description' => 'Tenant ini belum memiliki karyawan aktif. Tambahkan karyawan lebih dulu agar ringkasan kehadiran, cuti, dan persetujuan bisa ditampilkan.',
            'items' => $items,
        ];
    }

    // ---------------------------------------------------------------- KPI

    /**
     * @param  list<string>|null  $employeeIds
     * @param  array<string, mixed>|null  $attendance
     * @return list<Kpi>
     */
    private function kpis(
        Membership $membership,
        string $scope,
        ?array $employeeIds,
        ?array $attendance,
        int $unread,
    ): array {
        $kpis = [];

        if ($scope === self::SCOPE_TENANT) {
            if (TenantContext::can($membership, 'employee.directory.view')) {
                $active = Employee::query()->where('status', 'active')->count();
                $kpis[] = [
                    'key' => 'active-employees',
                    'label' => 'Karyawan aktif',
                    'value' => (string) $active,
                    'hint' => '+'.$this->newJoinerCount().' bergabung bulan ini',
                    'href' => route('employees.index'),
                ];
            }

            if ($attendance !== null && TenantContext::can($membership, 'attendance.view')) {
                $kpis[] = [
                    'key' => 'present-today',
                    'label' => 'Hadir hari ini',
                    'value' => $attendance['clocked_in'].' / '.$attendance['scheduled'],
                    'hint' => $attendance['late'].' terlambat · '.$attendance['absent'].' belum clock-in',
                    'href' => route('attendance.index'),
                ];
            }

            if (TenantContext::can($membership, 'leave.view')) {
                $kpis[] = [
                    'key' => 'on-leave-today',
                    'label' => 'Cuti/izin hari ini',
                    'value' => (string) $this->onLeaveTodayCount(null),
                    'hint' => 'karyawan cuti hari ini',
                    'href' => route('leave.index'),
                ];
            }

            if (TenantContext::can($membership, 'approval.view') || TenantContext::can($membership, 'attendance.view')) {
                $pendingApprovals = TenantContext::can($membership, 'approval.view')
                    ? ApprovalInstance::query()->where('status', ApprovalInstance::STATUS_PENDING)->count()
                    : 0;
                $pendingCorrections = TenantContext::can($membership, 'attendance.view')
                    ? AttendanceCorrection::query()->where('status', AttendanceCorrection::STATUS_SUBMITTED)->count()
                    : 0;

                $kpis[] = [
                    'key' => 'pending-actions',
                    'label' => 'Menunggu tindakan',
                    'value' => (string) ($pendingApprovals + $pendingCorrections),
                    'hint' => $pendingApprovals.' approval · '.$pendingCorrections.' koreksi',
                    'href' => TenantContext::can($membership, 'approval.view') ? route('approvals.index') : route('attendance.index'),
                ];
            }
        } elseif ($scope === self::SCOPE_TEAM) {
            $teamIds = $employeeIds ?? [];
            $teamActive = Employee::query()->where('status', 'active')->whereIn('id', $teamIds)->count();

            if (TenantContext::can($membership, 'employee.directory.view')) {
                $kpis[] = [
                    'key' => 'team-active',
                    'label' => 'Tim aktif',
                    'value' => (string) $teamActive,
                    'hint' => 'anggota tim langsung',
                    'href' => route('employees.index'),
                ];
            }

            if ($attendance !== null && TenantContext::can($membership, 'attendance.view')) {
                $kpis[] = [
                    'key' => 'team-present-today',
                    'label' => 'Hadir hari ini',
                    'value' => $attendance['clocked_in'].' / '.$attendance['scheduled'],
                    'hint' => $attendance['late'].' terlambat',
                    'href' => route('attendance.index'),
                ];
            }

            if (TenantContext::can($membership, 'approval.view')) {
                $kpis[] = [
                    'key' => 'my-pending-approvals',
                    'label' => 'Menunggu approval saya',
                    'value' => (string) $this->assignedApprovalQuery($membership)->count(),
                    'hint' => 'pengajuan ditugaskan ke Anda',
                    'href' => route('approvals.index'),
                ];
            }

            if (TenantContext::can($membership, 'leave.view')) {
                $kpis[] = [
                    'key' => 'team-on-leave-today',
                    'label' => 'Cuti tim hari ini',
                    'value' => (string) $this->onLeaveTodayCount($teamIds),
                    'hint' => 'anggota tim cuti hari ini',
                    'href' => route('leave.index'),
                ];
            }
        } elseif ($scope === self::SCOPE_SELF) {
            if ($attendance !== null && TenantContext::can($membership, 'attendance.view')) {
                $self = $attendance['self'] ?? null;
                $kpis[] = [
                    'key' => 'self-status-today',
                    'label' => 'Status hari ini',
                    'value' => is_array($self) ? (string) ($self['label'] ?? 'Belum clock-in') : 'Belum clock-in',
                    'hint' => is_array($self) ? (string) ($self['hint'] ?? '') : 'Belum ada catatan hari ini',
                    'href' => route('attendance.clock.show'),
                ];
            }

            if (TenantContext::can($membership, 'leave.view')) {
                $balance = $this->primaryLeaveBalance($employeeIds ?? []);
                $kpis[] = [
                    'key' => 'leave-balance',
                    'label' => 'Saldo cuti',
                    'value' => $balance['value'],
                    'hint' => $balance['hint'],
                    'href' => route('leave.index'),
                ];

                $selfEmployeeId = is_string($membership->employee_id) ? $membership->employee_id : null;
                $myRequests = is_string($selfEmployeeId)
                    ? LeaveRequest::query()
                        ->where('employee_id', $selfEmployeeId)
                        ->whereIn('status', [LeaveRequest::STATUS_DRAFT, LeaveRequest::STATUS_SUBMITTED, LeaveRequest::STATUS_AWAITING])
                        ->count()
                    : 0;
                $kpis[] = [
                    'key' => 'my-requests',
                    'label' => 'Pengajuan saya',
                    'value' => (string) $myRequests,
                    'hint' => 'draf / menunggu persetujuan',
                    'href' => route('leave.index'),
                ];
            }

            if (TenantContext::can($membership, 'notification.view')) {
                $kpis[] = [
                    'key' => 'notifications',
                    'label' => 'Notifikasi',
                    'value' => (string) $unread,
                    'hint' => 'belum dibaca',
                    'href' => route('notifications.index'),
                ];
            }
        }

        if (TenantContext::can($membership, 'audit.view')) {
            $kpis[] = [
                'key' => 'audit-activity',
                'label' => 'Peristiwa audit',
                'value' => (string) $this->auditCountSince(7),
                'hint' => 'tercatat dalam 7 hari terakhir',
                'href' => null,
            ];
        }

        return $kpis;
    }

    private function newJoinerCount(): int
    {
        $now = CarbonImmutable::now(TenantContext::timezone());

        return Employee::query()
            ->where('status', 'active')
            ->whereBetween('join_date', [$now->startOfMonth()->toDateString(), $now->endOfMonth()->toDateString()])
            ->count();
    }

    /**
     * @param  list<string>|null  $employeeIds
     */
    private function onLeaveTodayCount(?array $employeeIds): int
    {
        $today = TenantContext::today();

        $query = LeaveRequest::query()
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->where('start_date', '<=', $today)
            ->where('end_date', '>=', $today);

        if ($employeeIds !== null) {
            if ($employeeIds === []) {
                return 0;
            }

            $query->whereIn('employee_id', $employeeIds);
        }

        return $query->distinct()->count('employee_id');
    }

    /**
     * @param  list<string>  $employeeIds
     * @return array{value:string,hint:string}
     */
    private function primaryLeaveBalance(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return ['value' => '—', 'hint' => 'Profil karyawan belum tertaut'];
        }

        $today = TenantContext::today();

        $accounts = LeaveAccount::query()
            ->with('policy:id,name,code')
            ->whereIn('employee_id', $employeeIds)
            ->where('period_start', '<=', $today)
            ->where('period_end', '>=', $today)
            ->get();

        $account = $accounts->first(static fn (LeaveAccount $candidate): bool => $candidate->policy->code === 'ANNUAL')
            ?? $accounts->first();

        if (! $account instanceof LeaveAccount) {
            return ['value' => '—', 'hint' => 'Belum ada saldo periode ini'];
        }

        $balance = rtrim(rtrim((string) $account->balance_cache, '0'), '.');
        $unit = $account->unit === 'day' ? 'hari' : (string) $account->unit;
        $policyName = $account->policy->name;

        return [
            'value' => $balance.' '.$unit,
            'hint' => $policyName !== '' ? $policyName : 'Saldo periode aktif',
        ];
    }

    // ----------------------------------------------------------- attendance

    /**
     * Aggregate today's attendance for the resolved employee set.
     *
     * @param  list<string>|null  $employeeIds
     * @return array{scheduled:int,clocked_in:int,late:int,absent:int,incomplete:int,rows:list<TableRow>,self:?array{label:string,hint:string},empty:string}
     */
    private function attendanceSnapshot(
        ?array $employeeIds,
        string $today,
        CarbonImmutable $now,
        string $scope,
    ): array {
        if ($scope === self::SCOPE_TENANT) {
            return $this->tenantAttendanceSnapshot($today, $now);
        }

        return $this->scopedAttendanceSnapshot($employeeIds, $today, $now, $scope);
    }

    /**
     * Tenant-wide snapshot built from SQL aggregates plus a bounded exception
     * fetch, so a large tenant (A12 target 10k) never materialises the whole
     * day of schedules/events/employees in memory.
     *
     * @return array{scheduled:int,clocked_in:int,late:int,absent:int,incomplete:int,rows:list<TableRow>,self:?array{label:string,hint:string},empty:string}
     */
    private function tenantAttendanceSnapshot(string $today, CarbonImmutable $now): array
    {
        $timezone = TenantContext::timezone();

        $scheduleQuery = static fn (): Builder => ScheduleAssignment::query()
            ->whereDate('work_date', $today)
            ->where('status', '!=', ScheduleAssignment::STATUS_CANCELLED);
        $clockInQuery = static fn (): Builder => AttendanceEvent::query()
            ->whereDate('work_date', $today)
            ->where('event_type', AttendanceEvent::TYPE_CLOCK_IN);
        $clockOutQuery = static fn (): Builder => AttendanceEvent::query()
            ->whereDate('work_date', $today)
            ->where('event_type', AttendanceEvent::TYPE_CLOCK_OUT);

        $scheduled = $scheduleQuery()->count();
        $clockedIn = $clockInQuery()->distinct()->count('employee_id');

        $absentQuery = static fn (): Builder => $scheduleQuery()
            ->whereNotIn('employee_id', $clockInQuery()->select('employee_id'));
        $absent = $absentQuery()->count();
        $absentIds = $this->limitIds($absentQuery()->orderBy('employee_id')->limit(self::LIST_LIMIT)->pluck('employee_id'));

        $shiftIds = $this->limitIds($scheduleQuery()->select('shift_id')->distinct()->pluck('shift_id'), PHP_INT_MAX);
        /** @var Collection<string, Shift> $shifts */
        $shifts = $shiftIds === []
            ? collect()
            : Shift::query()->whereIn('id', $shiftIds)->get()->keyBy('id');

        $late = 0;
        $incomplete = 0;
        $lateIds = [];
        $incompleteIds = [];

        foreach ($shiftIds as $shiftId) {
            $shift = $shifts->get($shiftId);
            if (! $shift instanceof Shift) {
                continue;
            }

            $scheduledForShift = static fn (): Builder => ScheduleAssignment::query()
                ->select('employee_id')
                ->whereDate('work_date', $today)
                ->where('shift_id', $shiftId)
                ->where('status', '!=', ScheduleAssignment::STATUS_CANCELLED);

            $lateQuery = static fn (): Builder => AttendanceEvent::query()
                ->whereDate('work_date', $today)
                ->where('event_type', AttendanceEvent::TYPE_CLOCK_IN)
                ->whereIn('employee_id', $scheduledForShift())
                ->where('occurred_at', '>', CarbonImmutable::parse($today.' '.$shift->start_time, $timezone)
                    ->addMinutes(self::LATE_GRACE_MINUTES)
                    ->utc()
                    ->format('Y-m-d H:i:s'));

            $late += $lateQuery()->distinct()->count('employee_id');
            if (count($lateIds) < self::LIST_LIMIT) {
                $lateIds = array_merge($lateIds, $this->limitIds(
                    $lateQuery()->orderBy('occurred_at')->limit(self::LIST_LIMIT)->pluck('employee_id')
                ));
            }

            $shiftEnd = CarbonImmutable::parse($today.' '.$shift->end_time, $timezone);
            if ($shift->spans_next_day) {
                $shiftEnd = $shiftEnd->addDay();
            }

            if ($now->greaterThan($shiftEnd)) {
                $incompleteQuery = static fn (): Builder => AttendanceEvent::query()
                    ->whereDate('work_date', $today)
                    ->where('event_type', AttendanceEvent::TYPE_CLOCK_IN)
                    ->whereIn('employee_id', $scheduledForShift())
                    ->whereNotIn('employee_id', $clockOutQuery()->select('employee_id'));

                $incomplete += $incompleteQuery()->distinct()->count('employee_id');
                if (count($incompleteIds) < self::LIST_LIMIT) {
                    $incompleteIds = array_merge($incompleteIds, $this->limitIds(
                        $incompleteQuery()->orderBy('occurred_at')->limit(self::LIST_LIMIT)->pluck('employee_id')
                    ));
                }
            }
        }

        $exceptionIds = array_slice(array_values(array_unique(array_merge($absentIds, $lateIds, $incompleteIds))), 0, self::LIST_LIMIT);

        return [
            'scheduled' => $scheduled,
            'clocked_in' => $clockedIn,
            'late' => $late,
            'absent' => $absent,
            'incomplete' => $incomplete,
            'rows' => $this->exceptionRows($exceptionIds, $today, $timezone, $now),
            'self' => null,
            'empty' => 'Tidak ada exception kehadiran hari ini.',
        ];
    }

    /**
     * Build the small exception table for the limited employee id set.
     *
     * @param  list<string>  $employeeIds
     * @return list<TableRow>
     */
    private function exceptionRows(array $employeeIds, string $today, string $timezone, CarbonImmutable $now): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $employees = Employee::query()
            ->whereIn('id', $employeeIds)
            ->get(['id', 'full_name', 'employee_number'])
            ->keyBy('id');

        /** @var array<string, string> $shiftIdByEmployee */
        $shiftIdByEmployee = [];
        $schedules = ScheduleAssignment::query()
            ->whereDate('work_date', $today)
            ->where('status', '!=', ScheduleAssignment::STATUS_CANCELLED)
            ->whereIn('employee_id', $employeeIds)
            ->get(['employee_id', 'shift_id']);
        foreach ($schedules as $schedule) {
            $shiftIdByEmployee[(string) $schedule->employee_id] ??= (string) $schedule->shift_id;
        }

        $shiftIds = $this->limitIds(collect(array_values($shiftIdByEmployee)), PHP_INT_MAX);
        /** @var Collection<string, Shift> $shifts */
        $shifts = $shiftIds === []
            ? collect()
            : Shift::query()->whereIn('id', $shiftIds)->get()->keyBy('id');

        /** @var array<string, array{clock_in:?CarbonImmutable,clock_out:?CarbonImmutable}> $times */
        $times = [];
        $events = AttendanceEvent::query()
            ->whereDate('work_date', $today)
            ->whereIn('employee_id', $employeeIds)
            ->orderBy('occurred_at')
            ->get(['employee_id', 'event_type', 'occurred_at']);
        foreach ($events as $event) {
            $employeeId = (string) $event->employee_id;
            $times[$employeeId] ??= ['clock_in' => null, 'clock_out' => null];
            if ($event->event_type === AttendanceEvent::TYPE_CLOCK_IN && $times[$employeeId]['clock_in'] === null) {
                $times[$employeeId]['clock_in'] = $this->toCarbon($event->occurred_at);
            }
            if ($event->event_type === AttendanceEvent::TYPE_CLOCK_OUT) {
                $times[$employeeId]['clock_out'] = $this->toCarbon($event->occurred_at);
            }
        }

        $rows = [];
        foreach ($employeeIds as $employeeId) {
            $employee = $employees->get($employeeId);
            if (! $employee instanceof Employee) {
                continue;
            }

            $shift = isset($shiftIdByEmployee[$employeeId]) ? $shifts->get($shiftIdByEmployee[$employeeId]) : null;
            $shift = $shift instanceof Shift ? $shift : null;
            $clockIn = $times[$employeeId]['clock_in'] ?? null;
            $clockOut = $times[$employeeId]['clock_out'] ?? null;
            $status = $this->attendanceStatus($shift, $clockIn, $clockOut, $today, $now);
            $meta = $this->attendanceMeta($status);

            $rows[] = [
                'id' => $employeeId,
                'cells' => [
                    'employee' => [
                        'text' => (string) $employee->full_name,
                        'meta' => (string) $employee->employee_number,
                    ],
                    'shift' => $shift instanceof Shift
                        ? ['text' => (string) $shift->name, 'meta' => substr((string) $shift->start_time, 0, 5).'–'.substr((string) $shift->end_time, 0, 5)]
                        : null,
                    'clock_in' => $clockIn?->setTimezone($timezone)->format('H:i'),
                    'clock_out' => $clockOut?->setTimezone($timezone)->format('H:i'),
                    'status' => ['badge' => ['status' => $meta['tone'], 'label' => $meta['label']]],
                ],
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, mixed>  $values
     * @return list<string>
     */
    private function limitIds(Collection $values, int $limit = PHP_INT_MAX): array
    {
        return $values
            ->filter(static fn (mixed $id): bool => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Small-set snapshot for team/self scopes.
     *
     * @param  list<string>|null  $employeeIds
     * @return array{scheduled:int,clocked_in:int,late:int,absent:int,incomplete:int,rows:list<TableRow>,self:?array{label:string,hint:string},empty:string}
     */
    private function scopedAttendanceSnapshot(
        ?array $employeeIds,
        string $today,
        CarbonImmutable $now,
        string $scope,
    ): array {
        if ($employeeIds === []) {
            return [
                'scheduled' => 0,
                'clocked_in' => 0,
                'late' => 0,
                'absent' => 0,
                'incomplete' => 0,
                'rows' => [],
                'self' => null,
                'empty' => 'Belum ada data kehadiran hari ini.',
            ];
        }

        $scheduleQuery = ScheduleAssignment::query()
            ->whereDate('work_date', $today)
            ->where('status', '!=', ScheduleAssignment::STATUS_CANCELLED);

        $eventQuery = AttendanceEvent::query()->whereDate('work_date', $today);

        if ($employeeIds !== null) {
            $scheduleQuery->whereIn('employee_id', $employeeIds);
            $eventQuery->whereIn('employee_id', $employeeIds);
        }

        $schedules = $scheduleQuery->get(['employee_id', 'shift_id']);
        $events = $eventQuery->orderBy('occurred_at')->get(['employee_id', 'event_type', 'occurred_at']);

        /** @var array<string, string> $shiftIdByEmployee */
        $shiftIdByEmployee = [];
        foreach ($schedules as $schedule) {
            $employeeId = (string) $schedule->employee_id;
            if (! isset($shiftIdByEmployee[$employeeId])) {
                $shiftIdByEmployee[$employeeId] = (string) $schedule->shift_id;
            }
        }

        $shiftIds = array_values(array_unique(array_values($shiftIdByEmployee)));
        /** @var Collection<string, Shift> $shifts */
        $shifts = $shiftIds === []
            ? collect()
            : Shift::query()->whereIn('id', $shiftIds)->get()->keyBy('id');

        /** @var array<string, list<AttendanceEvent>> $eventsByEmployee */
        $eventsByEmployee = [];
        foreach ($events as $event) {
            $eventsByEmployee[(string) $event->employee_id][] = $event;
        }

        $involvedIds = array_values(array_unique(array_merge(
            array_keys($shiftIdByEmployee),
            array_keys($eventsByEmployee),
        )));

        /** @var Collection<string, Employee> $employees */
        $employees = $involvedIds === []
            ? collect()
            : Employee::query()
                ->whereIn('id', $involvedIds)
                ->get(['id', 'full_name', 'employee_number'])
                ->keyBy('id');

        $scheduled = 0;
        $clockedIn = 0;
        $late = 0;
        $absent = 0;
        $incomplete = 0;
        $rows = [];
        $selfSummary = null;

        foreach ($involvedIds as $employeeId) {
            $employee = $employees->get($employeeId);
            if (! $employee instanceof Employee) {
                continue;
            }

            $employeeEvents = $eventsByEmployee[$employeeId] ?? [];
            $clockIn = null;
            $clockOut = null;
            foreach ($employeeEvents as $event) {
                if ($event->event_type === AttendanceEvent::TYPE_CLOCK_IN && $clockIn === null) {
                    $clockIn = $this->toCarbon($event->occurred_at);
                }
                if ($event->event_type === AttendanceEvent::TYPE_CLOCK_OUT) {
                    $clockOut = $this->toCarbon($event->occurred_at);
                }
            }

            $shift = isset($shiftIdByEmployee[$employeeId]) ? $shifts->get($shiftIdByEmployee[$employeeId]) : null;
            $shift = $shift instanceof Shift ? $shift : null;
            $isScheduled = $shift instanceof Shift;

            if ($isScheduled) {
                $scheduled++;
            }
            if ($clockIn !== null) {
                $clockedIn++;
            }

            $status = $this->attendanceStatus($shift, $clockIn, $clockOut, $today, $now);

            if ($status === 'absent') {
                $absent++;
            }
            if ($status === 'late') {
                $late++;
            }
            if ($clockIn !== null && $clockOut === null && $this->pastShiftEnd($shift, $today, $now)) {
                $incomplete++;
            }

            if ($scope === self::SCOPE_SELF) {
                $selfSummary = [
                    'label' => $this->attendanceLabel($status),
                    'hint' => $this->clockSummary($clockIn, $clockOut),
                ];
            }

            $meta = $this->attendanceMeta($status);
            $isException = in_array($status, ['late', 'absent', 'incomplete'], true);

            if ($scope !== self::SCOPE_SELF && ($scope === self::SCOPE_TENANT ? $isException : true)) {
                $rows[] = [
                    'id' => $employeeId,
                    'cells' => [
                        'employee' => [
                            'text' => (string) $employee->full_name,
                            'meta' => (string) $employee->employee_number,
                        ],
                        'shift' => $shift instanceof Shift
                            ? ['text' => (string) $shift->name, 'meta' => substr((string) $shift->start_time, 0, 5).'–'.substr((string) $shift->end_time, 0, 5)]
                            : null,
                        'clock_in' => $clockIn?->timezone(TenantContext::timezone())->format('H:i'),
                        'clock_out' => $clockOut?->timezone(TenantContext::timezone())->format('H:i'),
                        'status' => ['badge' => ['status' => $meta['tone'], 'label' => $meta['label']]],
                    ],
                ];
            }
        }

        $rows = array_slice($rows, 0, self::LIST_LIMIT);

        $empty = $scope === self::SCOPE_TENANT
            ? 'Tidak ada exception kehadiran hari ini.'
            : 'Belum ada data kehadiran tim hari ini.';

        return [
            'scheduled' => $scheduled,
            'clocked_in' => $clockedIn,
            'late' => $late,
            'absent' => $absent,
            'incomplete' => $incomplete,
            'rows' => $rows,
            'self' => $selfSummary,
            'empty' => $empty,
        ];
    }

    private function attendanceStatus(?Shift $shift, ?CarbonImmutable $clockIn, ?CarbonImmutable $clockOut, string $today, CarbonImmutable $now): string
    {
        if ($clockIn === null) {
            return $shift instanceof Shift ? 'absent' : 'unknown';
        }

        if ($shift instanceof Shift && $this->isLate($shift, $clockIn, $today)) {
            return 'late';
        }

        if ($clockOut === null && $this->pastShiftEnd($shift, $today, $now)) {
            return 'incomplete';
        }

        return 'present';
    }

    private function isLate(Shift $shift, CarbonImmutable $clockIn, string $today): bool
    {
        $timezone = TenantContext::timezone();
        $start = CarbonImmutable::parse($today.' '.$shift->start_time, $timezone)
            ->addMinutes(self::LATE_GRACE_MINUTES);
        $actual = $clockIn->setTimezone($timezone);

        return $actual->greaterThan($start);
    }

    private function pastShiftEnd(?Shift $shift, string $today, CarbonImmutable $now): bool
    {
        if (! $shift instanceof Shift) {
            return false;
        }

        $timezone = TenantContext::timezone();
        $end = CarbonImmutable::parse($today.' '.$shift->end_time, $timezone);
        if ($shift->spans_next_day) {
            $end = $end->addDay();
        }

        return $now->greaterThan($end);
    }

    private function attendanceLabel(string $status): string
    {
        return match ($status) {
            'absent' => 'Belum clock-in',
            'late' => 'Terlambat',
            'incomplete' => 'Sudah clock-in',
            'present' => 'Sudah clock-in',
            default => 'Belum clock-in',
        };
    }

    private function attendanceMeta(string $status): array
    {
        return match ($status) {
            'absent' => ['tone' => 'danger', 'label' => 'Tidak hadir'],
            'late' => ['tone' => 'warning', 'label' => 'Terlambat'],
            'incomplete' => ['tone' => 'warning', 'label' => 'Belum clock-out'],
            'present' => ['tone' => 'success', 'label' => 'Hadir'],
            default => ['tone' => 'neutral', 'label' => 'Tidak dijadwalkan'],
        };
    }

    private function clockSummary(?CarbonImmutable $clockIn, ?CarbonImmutable $clockOut): string
    {
        $timezone = TenantContext::timezone();
        $in = $clockIn?->setTimezone($timezone)->format('H:i');
        $out = $clockOut?->setTimezone($timezone)->format('H:i');

        if ($in === null) {
            return 'Belum ada catatan clock hari ini';
        }

        return 'Masuk '.$in.($out !== null ? ' · Keluar '.$out : ' · Belum clock-out');
    }

    /**
     * @param  array<string, mixed>|null  $attendance
     * @return array{mode:string,heading:string,rows:list<TableRow>,empty:string,note:string}
     */
    private function todayPanel(
        Membership $membership,
        string $scope,
        ?array $employeeIds,
        ?array $attendance,
    ): array {
        if ($scope === self::SCOPE_SELF) {
            $allowed = TenantContext::can($membership, 'attendance.view');
            $self = $attendance['self'] ?? null;

            return [
                'mode' => 'self',
                'heading' => 'Hari ini',
                'rows' => [],
                'empty' => $allowed ? 'Belum ada jadwal shift hari ini.' : 'Absensi tidak tersedia untuk peran ini.',
                'note' => is_array($self)
                    ? (string) ($self['label'] ?? '').' — '.(string) ($self['hint'] ?? '')
                    : '',
            ];
        }

        if ($scope === self::SCOPE_NONE || $attendance === null) {
            return [
                'mode' => 'empty',
                'heading' => 'Hari ini',
                'rows' => [],
                'empty' => 'Tidak ada data kehadiran yang dapat ditampilkan.',
                'note' => '',
            ];
        }

        return [
            'mode' => 'table',
            'heading' => 'Hari ini',
            'rows' => $attendance['rows'],
            'empty' => $attendance['empty'],
            'note' => $scope === self::SCOPE_TENANT
                ? 'Menampilkan exception kehadiran (terlambat, belum clock-in, belum clock-out).'
                : 'Menampilkan kehadiran anggota tim langsung hari ini.',
        ];
    }

    // -------------------------------------------------------- upcoming leave

    /**
     * @param  list<string>|null  $employeeIds
     * @return array{visible:bool,rows:list<TableRow>,empty:string}
     */
    private function upcomingLeave(Membership $membership, ?array $employeeIds, string $today): array
    {
        if (! TenantContext::can($membership, 'leave.view')) {
            return ['visible' => false, 'rows' => [], 'empty' => ''];
        }

        if ($employeeIds === []) {
            return ['visible' => true, 'rows' => [], 'empty' => 'Tidak ada cuti terjadwal dalam 7 hari.'];
        }

        $until = CarbonImmutable::parse($today)->addDays(self::UPCOMING_DAYS)->toDateString();

        $query = LeaveRequest::query()
            ->with(['employee:id,full_name,employee_number', 'policy:id,name'])
            ->whereIn('status', [LeaveRequest::STATUS_APPROVED, LeaveRequest::STATUS_AWAITING, LeaveRequest::STATUS_SUBMITTED])
            ->where('start_date', '<=', $until)
            ->where('end_date', '>=', $today)
            ->orderBy('start_date')
            ->limit(self::LIST_LIMIT);

        if ($employeeIds !== null) {
            $query->whereIn('employee_id', $employeeIds);
        }

        $rows = [];
        foreach ($query->get() as $request) {
            $meta = $this->leaveStatusMeta((string) $request->status);
            $rows[] = [
                'id' => (string) $request->id,
                'cells' => [
                    'employee' => [
                        'text' => (string) $request->employee->full_name,
                        'meta' => (string) $request->employee->employee_number,
                    ],
                    'dates' => $request->start_date->toDateString() === $request->end_date->toDateString()
                        ? $request->start_date->format('d/m/Y')
                        : $request->start_date->format('d/m/Y').' – '.$request->end_date->format('d/m/Y'),
                    'policy' => (string) $request->policy->name,
                    'status' => ['badge' => ['status' => $meta['tone'], 'label' => $meta['label']]],
                ],
            ];
        }

        return [
            'visible' => true,
            'rows' => $rows,
            'empty' => 'Tidak ada cuti terjadwal dalam 7 hari.',
        ];
    }

    // ---------------------------------------------------------------- actions

    /**
     * @param  list<string>|null  $employeeIds
     * @return array{items:list<ActionItem>,empty:string}
     */
    private function actions(Membership $membership, string $scope, ?array $employeeIds, string $timezone): array
    {
        $items = [];

        if ($scope === self::SCOPE_TENANT) {
            if (TenantContext::can($membership, 'approval.view')) {
                $count = ApprovalInstance::query()->where('status', ApprovalInstance::STATUS_PENDING)->count();
                if ($count > 0) {
                    $latest = ApprovalInstance::query()
                        ->where('status', ApprovalInstance::STATUS_PENDING)
                        ->latest('created_at')
                        ->first()?->created_at;
                    $items[] = [
                        'title' => 'Approval menunggu keputusan',
                        'meta' => $this->latestMeta($latest, $timezone),
                        'badge' => ['tone' => 'warning', 'label' => $count.' menunggu'],
                        'href' => route('approvals.index'),
                        'action_label' => 'Buka approval',
                    ];
                }
            }

            if (TenantContext::can($membership, 'attendance.view')) {
                $count = AttendanceCorrection::query()->where('status', AttendanceCorrection::STATUS_SUBMITTED)->count();
                if ($count > 0) {
                    $latest = AttendanceCorrection::query()
                        ->where('status', AttendanceCorrection::STATUS_SUBMITTED)
                        ->latest('created_at')
                        ->first()?->created_at;
                    $items[] = [
                        'title' => 'Koreksi absensi menunggu',
                        'meta' => $this->latestMeta($latest, $timezone),
                        'badge' => ['tone' => 'warning', 'label' => $count.' koreksi'],
                        'href' => route('attendance.index'),
                        'action_label' => 'Buka absensi',
                    ];
                }
            }

            if (TenantContext::can($membership, 'employee.directory.view')) {
                $count = Invitation::query()
                    ->where('status', 'invited')
                    ->where(static function ($query): void {
                        $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->count();
                if ($count > 0) {
                    $latest = Invitation::query()
                        ->where('status', 'invited')
                        ->latest('created_at')
                        ->first()?->created_at;
                    $items[] = [
                        'title' => 'Undangan belum diterima',
                        'meta' => $this->latestMeta($latest, $timezone),
                        'badge' => ['tone' => 'neutral', 'label' => $count.' undangan'],
                        'href' => route('employees.index'),
                        'action_label' => 'Buka karyawan',
                    ];
                }
            }
        } elseif ($scope === self::SCOPE_TEAM) {
            if (TenantContext::can($membership, 'approval.view')) {
                $pending = $this->assignedApprovalQuery($membership)
                    ->orderByDesc('created_at')
                    ->limit(self::LIST_LIMIT)
                    ->get(['id', 'approvable_type', 'created_at']);

                foreach ($pending as $instance) {
                    $feature = $instance->approvable_type === 'attendance_correction'
                        ? 'Koreksi absensi'
                        : 'Pengajuan cuti';
                    $items[] = [
                        'title' => $feature.' menunggu keputusan Anda',
                        'meta' => 'Diajukan '.$this->formatDateTime($instance->created_at, $timezone),
                        'badge' => ['tone' => 'warning', 'label' => 'Menunggu'],
                        'href' => route('approvals.show', $instance->id),
                        'action_label' => 'Periksa',
                    ];
                }
            }
        } elseif ($scope === self::SCOPE_SELF) {
            $selfEmployeeId = is_string($membership->employee_id) ? $membership->employee_id : null;

            if ($selfEmployeeId !== null && TenantContext::can($membership, 'leave.view')) {
                $requests = LeaveRequest::query()
                    ->where('employee_id', $selfEmployeeId)
                    ->whereIn('status', [LeaveRequest::STATUS_DRAFT, LeaveRequest::STATUS_REJECTED])
                    ->orderByDesc('updated_at')
                    ->limit(self::LIST_LIMIT)
                    ->get(['id', 'status', 'start_date', 'end_date']);

                foreach ($requests as $request) {
                    $isDraft = $request->status === LeaveRequest::STATUS_DRAFT;
                    $items[] = [
                        'title' => $isDraft ? 'Draf pengajuan cuti' : 'Pengajuan cuti ditolak',
                        'meta' => $request->start_date->format('d/m/Y').' – '.$request->end_date->format('d/m/Y'),
                        'badge' => $isDraft
                            ? ['tone' => 'neutral', 'label' => 'Draf']
                            : ['tone' => 'danger', 'label' => 'Ditolak'],
                        'href' => $isDraft
                            ? route('leave.edit', $request->id)
                            : route('leave.show', $request->id),
                        'action_label' => $isDraft ? 'Lengkapi draf' : 'Lihat',
                    ];
                }
            }

            if ($selfEmployeeId !== null && TenantContext::can($membership, 'attendance.view')) {
                $corrections = AttendanceCorrection::query()
                    ->where('employee_id', $selfEmployeeId)
                    ->where('status', AttendanceCorrection::STATUS_DRAFT)
                    ->orderByDesc('work_date')
                    ->limit(self::LIST_LIMIT)
                    ->get(['id', 'work_date']);

                foreach ($corrections as $correction) {
                    $items[] = [
                        'title' => 'Koreksi absensi perlu dilengkapi',
                        'meta' => 'Tanggal kerja '.$correction->work_date->format('d/m/Y'),
                        'badge' => ['tone' => 'neutral', 'label' => 'Draf'],
                        'href' => route('attendance.corrections.edit', $correction->id),
                        'action_label' => 'Lengkapi',
                    ];
                }
            }
        }

        $items = array_slice($items, 0, 10);

        return [
            'items' => $items,
            'empty' => 'Tidak ada tindakan mendesak.',
        ];
    }

    /**
     * Pending instances assigned to this membership, or delegated to it by a
     * delegator with an active, in-window delegation for the matching feature.
     *
     * T12 delegates per feature (`leave` / `attendance_correction`), so an
     * attendance-correction delegation must never expose a leave approval (and
     * vice versa). Each delegation row contributes its delegator as approver
     * only for the approvable type mapped from its feature.
     *
     * @return Builder<ApprovalInstance>
     */
    private function assignedApprovalQuery(Membership $membership): Builder
    {
        $delegations = Delegation::query()
            ->activeWindow()
            ->where('delegate_membership_id', $membership->id)
            ->get(['delegator_membership_id', 'feature']);

        return ApprovalInstance::query()
            ->where('status', ApprovalInstance::STATUS_PENDING)
            ->where(function (Builder $query) use ($membership, $delegations): void {
                $query->where('resolved_approver_membership_id', $membership->id);

                foreach ($delegations as $delegation) {
                    $approvableType = $this->approvableTypeForFeature((string) $delegation->feature);

                    $query->orWhere(function (Builder $inner) use ($delegation, $approvableType): void {
                        $inner->where('resolved_approver_membership_id', (string) $delegation->delegator_membership_id)
                            ->where('approvable_type', $approvableType);
                    });
                }
            });
    }

    private function approvableTypeForFeature(string $feature): string
    {
        return $feature === 'attendance_correction' ? 'attendance_correction' : 'leave_request';
    }

    // --------------------------------------------------------------- activity

    /**
     * @return array{mode:string,items:list<array<string,mixed>>,empty:string}
     */
    private function activity(Membership $membership, bool $auditAllowed, bool $notificationAllowed, string $timezone): array
    {
        if ($auditAllowed) {
            $events = AuditEvent::query()
                ->orderByDesc('created_at')
                ->limit(6)
                ->get(['id', 'actor_membership_id', 'action', 'outcome', 'created_at']);

            $actorIds = $events
                ->pluck('actor_membership_id')
                ->filter(static fn (mixed $id): bool => is_string($id) && $id !== '')
                ->unique()
                ->values()
                ->all();

            /** @var Collection<string, Membership> $actors */
            $actors = $actorIds === []
                ? collect()
                : Membership::query()->with('user:id,name')->whereIn('id', $actorIds)->get()->keyBy('id');

            $items = [];
            foreach ($events as $event) {
                $actor = is_string($event->actor_membership_id) ? $actors->get($event->actor_membership_id) : null;
                $actorName = $actor?->user?->name;
                $meta = $this->formatDateTime($event->created_at, $timezone)
                    .' · '.(is_string($actorName) && $actorName !== '' ? $actorName : 'Sistem');
                $items[] = [
                    'title' => $this->humanizeAction((string) $event->action),
                    'meta' => $meta,
                    'badge' => $this->auditOutcomeMeta((string) $event->outcome),
                    'href' => null,
                ];
            }

            return [
                'mode' => 'audit',
                'items' => $items,
                'empty' => 'Belum ada aktivitas audit yang tercatat.',
            ];
        }

        if ($notificationAllowed) {
            $notifications = Notification::query()
                ->where('notifiable_type', (new Membership)->getMorphClass())
                ->where('notifiable_id', $membership->id)
                ->orderByDesc('created_at')
                ->limit(6)
                ->get(['id', 'data', 'read_at', 'created_at']);

            $items = [];
            foreach ($notifications as $notification) {
                $data = $notification->data;
                $title = $data['title'] ?? 'Notifikasi';
                $items[] = [
                    'title' => is_string($title) && $title !== '' ? $title : 'Notifikasi',
                    'meta' => $this->formatDateTime($notification->created_at, $timezone),
                    'badge' => $notification->read_at === null
                        ? ['tone' => 'accent', 'label' => 'Belum dibaca']
                        : ['tone' => 'neutral', 'label' => 'Sudah dibaca'],
                    'href' => route('notifications.index'),
                ];
            }

            return [
                'mode' => 'notifications',
                'items' => $items,
                'empty' => 'Belum ada notifikasi.',
            ];
        }

        return ['mode' => 'hidden', 'items' => [], 'empty' => ''];
    }

    private function unreadNotificationCount(Membership $membership): int
    {
        return Notification::query()
            ->where('notifiable_type', (new Membership)->getMorphClass())
            ->where('notifiable_id', $membership->id)
            ->whereNull('read_at')
            ->count();
    }

    private function auditCountSince(int $days): int
    {
        return AuditEvent::query()
            ->where('created_at', '>=', now(TenantContext::timezone())->subDays($days))
            ->count();
    }

    // ----------------------------------------------------------------- helpers

    private function greeting(CarbonImmutable $now): string
    {
        $hour = (int) $now->format('G');

        if ($hour < 11) {
            return 'Selamat pagi';
        }
        if ($hour < 15) {
            return 'Selamat siang';
        }
        if ($hour < 18) {
            return 'Selamat sore';
        }

        return 'Selamat malam';
    }

    private function longDate(CarbonImmutable $now): string
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $days = [
            1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
            5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
        ];

        $dayName = $days[(int) $now->format('N')];
        $monthName = $months[(int) $now->format('n')];

        return $dayName.', '.$now->format('j').' '.$monthName.' '.$now->format('Y');
    }

    private function formatDateTime(mixed $value, string $timezone): string
    {
        $date = $this->toCarbon($value)?->setTimezone($timezone);

        return $date?->format('d/m/Y H:i') ?? '—';
    }

    private function toCarbon(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        if (is_string($value) && $value !== '') {
            return CarbonImmutable::parse($value);
        }

        return null;
    }

    private function latestMeta(mixed $value, string $timezone): string
    {
        if ($value === null) {
            return 'Menunggu tindakan';
        }

        return 'Terbaru '.$this->formatDateTime($value, $timezone);
    }

    private function humanizeAction(string $action): string
    {
        $action = str_replace(['.', '_'], ' ', $action);
        $action = trim($action);

        return $action === '' ? 'Aktivitas' : ucfirst($action);
    }

    /**
     * @return array{tone:string,label:string}
     */
    private function auditOutcomeMeta(string $outcome): array
    {
        return match ($outcome) {
            AuditEvent::OUTCOME_SUCCESS => ['tone' => 'success', 'label' => 'Berhasil'],
            AuditEvent::OUTCOME_DENIED => ['tone' => 'danger', 'label' => 'Ditolak'],
            AuditEvent::OUTCOME_FAILED => ['tone' => 'warning', 'label' => 'Gagal'],
            default => ['tone' => 'neutral', 'label' => ucfirst($outcome)],
        };
    }

    /**
     * @return array{tone:string,label:string}
     */
    private function leaveStatusMeta(string $status): array
    {
        return match ($status) {
            LeaveRequest::STATUS_APPROVED => ['tone' => 'success', 'label' => 'Disetujui'],
            LeaveRequest::STATUS_AWAITING, LeaveRequest::STATUS_SUBMITTED => ['tone' => 'warning', 'label' => 'Menunggu'],
            LeaveRequest::STATUS_REJECTED => ['tone' => 'danger', 'label' => 'Ditolak'],
            LeaveRequest::STATUS_REVERSED => ['tone' => 'warning', 'label' => 'Dibalik'],
            LeaveRequest::STATUS_CANCELLED => ['tone' => 'neutral', 'label' => 'Dibatalkan'],
            default => ['tone' => 'neutral', 'label' => 'Draf'],
        };
    }
}
