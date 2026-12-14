<?php

namespace App\Domain\Attendance;

use App\Domain\Approval\ApprovalPresenter;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\PeriodLock;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Support\Navigation\AppNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

/**
 * Contract-shaped view data for T13 attendance screens (contract §2).
 *
 * All scope/KPI/status calculation happens here on the server. Blade only
 * renders the supplied arrays; no salary or private employee fields are
 * included.
 */
final class AttendancePresenter
{
    public function __construct(private readonly AttendanceEventResolver $events) {}

    public const SORTS = ['work_date', 'employee_name', 'status', 'shift'];

    public const DIRECTIONS = ['asc', 'desc'];

    public const PER_PAGE = [25, 50, 100];

    public const STATUSES = ['on_time', 'late', 'absent', 'incomplete', 'off'];

    public const SOURCES = ['web', 'manual', 'import', 'correction'];

    private const STATUS_META = [
        'on_time' => ['tone' => 'success', 'label' => 'Tepat waktu'],
        'late' => ['tone' => 'warning', 'label' => 'Terlambat'],
        'absent' => ['tone' => 'danger', 'label' => 'Tidak hadir'],
        'incomplete' => ['tone' => 'warning', 'label' => 'Belum lengkap'],
        'off' => ['tone' => 'neutral', 'label' => 'Libur'],
    ];

    private const CORRECTION_META = [
        'none' => ['tone' => 'neutral', 'label' => 'Tidak ada'],
        'draft' => ['tone' => 'neutral', 'label' => 'Draft'],
        'submitted' => ['tone' => 'warning', 'label' => 'Diajukan'],
        'pending' => ['tone' => 'warning', 'label' => 'Menunggu'],
        'approved' => ['tone' => 'success', 'label' => 'Disetujui'],
        'rejected' => ['tone' => 'danger', 'label' => 'Ditolak'],
        'applied' => ['tone' => 'success', 'label' => 'Diterapkan'],
        'cancelled' => ['tone' => 'neutral', 'label' => 'Dibatalkan'],
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function index(array $filters, Membership $membership): array
    {
        $timezone = AttendanceCalendar::timezone();
        $monthStart = AttendanceCalendar::localNow()->startOfMonth()->toDateString();
        $monthEnd = AttendanceCalendar::localNow()->endOfMonth()->toDateString();

        $dateFrom = $this->stringOrNull($filters['date_from'] ?? null) ?? $monthStart;
        $dateTo = $this->stringOrNull($filters['date_to'] ?? null) ?? $monthEnd;
        $employeeFilter = $this->stringOrNull($filters['employee_id'] ?? null);
        $orgUnitFilter = $this->stringOrNull($filters['org_unit_id'] ?? null);
        $statusFilter = $this->stringOrNull($filters['status'] ?? null);
        $sourceFilter = $this->stringOrNull($filters['source'] ?? null);
        $sort = $this->stringOrNull($filters['sort'] ?? null) ?? 'work_date';
        $direction = $this->stringOrNull($filters['direction'] ?? null) ?? 'desc';
        $perPage = (int) ($filters['per_page'] ?? 25);
        $page = max(1, (int) ($filters['page'] ?? 1));

        $sort = in_array($sort, self::SORTS, true) ? $sort : 'work_date';
        $direction = in_array($direction, self::DIRECTIONS, true) ? $direction : 'desc';
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;

        $scope = $this->scopeEmployeeIds($membership);

        $employeeIds = $this->employeeIdsForFilters($scope, $employeeFilter, $orgUnitFilter);
        $employees = $this->employees($employeeIds);

        $schedules = ScheduleAssignment::query()
            ->whereDate('work_date', '>=', $dateFrom)->whereDate('work_date', '<=', $dateTo)
            ->whereIn('employee_id', $employeeIds)
            ->with('shift')
            ->get()
            ->keyBy(static fn (ScheduleAssignment $row): string => $row->employee_id.'|'.$row->work_date->toDateString());

        $events = $this->events->effectiveEventsForRange($employeeIds, $dateFrom, $dateTo);

        // Status/duration/actual must read the complete effective event set for
        // a work date. The source filter only decides which days are listed:
        // a mixed-source day (web clock-in + manual clock-out) is still one
        // attendance day and must not collapse to "absent" or "—".
        $allEventsByKey = [];

        foreach ($events as $event) {
            $key = $event->employee_id.'|'.$event->work_date->toDateString();
            $allEventsByKey[$key][] = $event;
        }

        $filteredEventsByKey = $allEventsByKey;

        if ($sourceFilter !== null) {
            $filteredEventsByKey = [];

            foreach ($events as $event) {
                if ($event->source !== $sourceFilter) {
                    continue;
                }

                $key = $event->employee_id.'|'.$event->work_date->toDateString();
                $filteredEventsByKey[$key][] = $event;
            }
        }

        $corrections = AttendanceCorrection::query()
            ->whereDate('work_date', '>=', $dateFrom)->whereDate('work_date', '<=', $dateTo)
            ->whereIn('employee_id', $employeeIds)
            ->orderBy('created_at')
            ->get();

        $correctionsByKey = [];

        foreach ($corrections as $correction) {
            $key = $correction->employee_id.'|'.$correction->work_date->toDateString();
            $correctionsByKey[$key] = $correction;
        }

        $locks = PeriodLock::query()
            ->whereDate('period_start', '>=', substr($dateFrom, 0, 7).'-01')->whereDate('period_start', '<=', substr($dateTo, 0, 7).'-01')
            ->get()
            ->keyBy(static fn (PeriodLock $lock): string => $lock->period_start->format('Y-m'));

        $keys = [];

        // With a source filter only event-backed rows belong to the result set:
        // schedule-only days have no source and would otherwise render as
        // "—" / absent rows that do not match the selected source.
        if ($sourceFilter === null) {
            foreach ($schedules as $key => $schedule) {
                if ($schedule->status !== ScheduleAssignment::STATUS_CANCELLED) {
                    $keys[$key] = true;
                }
            }
        }

        foreach ($filteredEventsByKey as $key => $_) {
            $keys[$key] = true;
        }

        $rows = [];

        foreach (array_keys($keys) as $key) {
            [$employeeId, $workDate] = explode('|', $key, 2);
            $employee = $employees[$employeeId] ?? null;

            if (! $employee instanceof Employee) {
                continue;
            }

            $schedule = $schedules->get($key);
            $shiftCandidate = $schedule instanceof ScheduleAssignment && $schedule->status !== ScheduleAssignment::STATUS_CANCELLED
                ? $schedule->shift
                : null;
            $shift = $shiftCandidate instanceof Shift ? $shiftCandidate : null;

            $row = $this->attendanceRow(
                $employee,
                $workDate,
                $shift,
                $allEventsByKey[$key] ?? [],
                $correctionsByKey[$key] ?? null,
                $locks,
            );

            if ($statusFilter !== null && $row['_status'] !== $statusFilter) {
                continue;
            }

            $rows[] = $row;
        }

        $rows = $this->sortRows($rows, $sort, $direction);
        $total = count($rows);
        $kpi = $this->kpi($rows, $dateFrom, $dateTo, $timezone);
        $pageRows = array_slice($rows, ($page - 1) * $perPage, $perPage);

        $filterOptions = $this->filterOptions($scope);
        $filterShape = [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'employee_id' => $employeeFilter,
            'org_unit_id' => $orgUnitFilter,
            'status' => $statusFilter,
            'source' => $sourceFilter,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];

        $activeFilterCount = 0;
        foreach ([$employeeFilter, $orgUnitFilter, $statusFilter, $sourceFilter] as $value) {
            if ($value !== null && $value !== '') {
                $activeFilterCount++;
            }
        }

        $periodLock = $this->lockForRange($dateFrom, $dateTo);

        return [
            'table' => [
                'columns' => $this->indexColumns($sort, $direction),
                'rows' => array_map(static function (array $row): array {
                    unset($row['_status']);

                    return $row;
                }, $pageRows),
                'pagination' => [
                    'page' => $page,
                    'pages' => max(1, (int) ceil($total / $perPage)),
                    'from' => $total === 0 ? null : (($page - 1) * $perPage) + 1,
                    'to' => $total === 0 ? null : min($page * $perPage, $total),
                    'total' => $total,
                ],
                'loading' => false,
                'error' => null,
                'empty' => $total === 0 ? $this->emptyState($activeFilterCount) : null,
            ],
            'filters' => $filterShape,
            'filterFields' => $this->filterFields($filterShape, $filterOptions),
            'hiddenFilterFields' => [
                ['name' => 'sort', 'value' => $sort],
                ['name' => 'direction', 'value' => $direction],
                ['name' => 'per_page', 'value' => (string) $perPage],
            ],
            'filterOptions' => $filterOptions,
            'kpi' => $kpi,
            'timezone' => $timezone,
            'periodLock' => $periodLock,
            'sort' => ['key' => $sort, 'direction' => $direction, 'allowed' => self::SORTS],
            'can' => [
                'clock' => TenantContext::can($membership, 'attendance.clock'),
                'correct' => TenantContext::can($membership, 'attendance.correct'),
                'view_all' => TenantContext::can($membership, 'attendance.manage'),
                'manage_lock' => TenantContext::can($membership, 'attendance.lock'),
            ],
            'emptyState' => $this->emptyState($activeFilterCount),
            'links' => $this->links(),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function schedule(array $filters, Membership $membership): array
    {
        $today = AttendanceCalendar::localNow();
        $dateFrom = $this->stringOrNull($filters['date_from'] ?? null) ?? $today->startOfMonth()->toDateString();
        $dateTo = $this->stringOrNull($filters['date_to'] ?? null) ?? $today->endOfMonth()->toDateString();
        $employeeFilter = $this->stringOrNull($filters['employee_id'] ?? null);
        $orgUnitFilter = $this->stringOrNull($filters['org_unit_id'] ?? null);

        $scope = $this->scopeEmployeeIds($membership);
        $employeeIds = $this->employeeIdsForFilters($scope, $employeeFilter, $orgUnitFilter);
        $employees = $this->employees($employeeIds);

        $assignments = ScheduleAssignment::query()
            ->whereDate('work_date', '>=', $dateFrom)->whereDate('work_date', '<=', $dateTo)
            ->whereIn('employee_id', $employeeIds)
            ->with('shift')
            ->orderBy('work_date', 'desc')
            ->get();

        $rows = [];

        foreach ($assignments as $assignment) {
            $employee = $employees[$assignment->employee_id] ?? null;
            $shift = $assignment->shift;

            if (! $employee instanceof Employee || ! $shift instanceof Shift) {
                continue;
            }

            $range = $shift->timeRange();
            $rows[] = [
                'id' => $assignment->id,
                'cells' => [
                    'employee' => ['text' => $employee->full_name, 'meta' => $employee->employee_number],
                    'work_date' => ['text' => $this->date($assignment->work_date->toDateString())],
                    'shift' => [
                        'text' => $shift->name,
                        'meta' => $range['start'].'–'.$range['end'].($shift->spans_next_day ? ' · lintas hari' : ''),
                    ],
                    'scheduled_in' => ['text' => $range['start']],
                    'scheduled_out' => ['text' => $range['end']],
                    'status' => [
                        'badge' => [
                            'status' => $assignment->status === ScheduleAssignment::STATUS_CANCELLED ? 'danger' : ($assignment->status === ScheduleAssignment::STATUS_CHANGED ? 'warning' : 'success'),
                            'label' => ucfirst($assignment->status),
                        ],
                    ],
                ],
                'actions' => [],
            ];
        }

        $filterOptions = $this->filterOptions($scope);
        $filterShape = [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'employee_id' => $employeeFilter,
            'org_unit_id' => $orgUnitFilter,
        ];

        return [
            'table' => [
                'columns' => [
                    ['key' => 'employee', 'label' => 'Karyawan'],
                    ['key' => 'work_date', 'label' => 'Tanggal kerja'],
                    ['key' => 'shift', 'label' => 'Shift'],
                    ['key' => 'scheduled_in', 'label' => 'Jadwal masuk'],
                    ['key' => 'scheduled_out', 'label' => 'Jadwal keluar'],
                    ['key' => 'status', 'label' => 'Status'],
                ],
                'rows' => $rows,
                'pagination' => [
                    'page' => 1,
                    'pages' => 1,
                    'from' => $rows === [] ? null : 1,
                    'to' => $rows === [] ? null : count($rows),
                    'total' => count($rows),
                ],
                'loading' => false,
                'error' => null,
                'empty' => $rows === [] ? ['title' => 'Belum ada jadwal', 'description' => 'Tidak ada schedule assignment pada rentang ini.'] : null,
            ],
            'filters' => $filterShape,
            'filterFields' => [
                ['name' => 'date_from', 'label' => 'Dari', 'type' => 'date', 'value' => $dateFrom],
                ['name' => 'date_to', 'label' => 'Sampai', 'type' => 'date', 'value' => $dateTo],
                ['name' => 'employee_id', 'label' => 'Karyawan', 'type' => 'select', 'value' => $employeeFilter, 'placeholder' => 'Semua karyawan', 'options' => $this->optionMap($filterOptions['employees'])],
                ['name' => 'org_unit_id', 'label' => 'Unit', 'type' => 'select', 'value' => $orgUnitFilter, 'placeholder' => 'Semua unit', 'options' => $this->optionMap($filterOptions['org_units'])],
            ],
            'hiddenFilterFields' => [],
            'filterOptions' => $filterOptions,
            'timezone' => AttendanceCalendar::timezone(),
            'links' => $this->links(),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function shifts(): array
    {
        $usage = ScheduleAssignment::query()
            ->select('shift_id', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('shift_id')
            ->pluck('aggregate', 'shift_id');

        $shifts = Shift::query()->orderBy('name')->get();
        $rows = [];

        foreach ($shifts as $shift) {
            $range = $shift->timeRange();
            $rows[] = [
                'id' => $shift->id,
                'cells' => [
                    'name' => ['text' => $shift->name],
                    'start_time' => ['text' => $range['start']],
                    'end_time' => ['text' => $range['end']],
                    'spans_next_day' => ['badge' => ['status' => $shift->spans_next_day ? 'warning' : 'neutral', 'label' => $shift->spans_next_day ? 'Ya' : 'Tidak']],
                    'break_minutes' => ['text' => (string) $shift->break_minutes],
                    'effective_from' => ['text' => $this->date($shift->effective_from->toDateString())],
                    'effective_to' => ['text' => $this->date($shift->effective_to?->toDateString())],
                    'archived_at' => ['text' => $shift->archived_at?->format('d-m-Y H:i') ?? '—'],
                    'usage_count' => ['text' => (string) ((int) ($usage[$shift->id] ?? 0))],
                ],
                'actions' => [],
            ];
        }

        return [
            'shifts' => [
                'columns' => [
                    ['key' => 'name', 'label' => 'Nama shift'],
                    ['key' => 'start_time', 'label' => 'Mulai'],
                    ['key' => 'end_time', 'label' => 'Selesai'],
                    ['key' => 'spans_next_day', 'label' => 'Lintas hari'],
                    ['key' => 'break_minutes', 'label' => 'Break (menit)'],
                    ['key' => 'effective_from', 'label' => 'Efektif dari'],
                    ['key' => 'effective_to', 'label' => 'Efektif sampai'],
                    ['key' => 'archived_at', 'label' => 'Diarsipkan'],
                    ['key' => 'usage_count', 'label' => 'Dipakai'],
                ],
                'rows' => $rows,
                'pagination' => null,
                'loading' => false,
                'error' => null,
                'empty' => $rows === [] ? ['title' => 'Belum ada shift', 'description' => 'Master shift belum tersedia pada tenant ini.'] : null,
            ],
            'timezone' => AttendanceCalendar::timezone(),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @param  array<int, Employee>  $employees
     * @return array<string, mixed>
     */
    public function clock(Employee $employee, string $workDate, array $employees, Membership $membership): array
    {
        $shift = AttendanceCalendar::shiftFor($employee->id, $workDate);
        $events = $this->events->effectiveEvents($employee->id, $workDate);

        $latest = AttendanceCalendar::latestEvents($events);
        $last = $events->last();
        $hasIn = $latest[AttendanceEvent::TYPE_CLOCK_IN] instanceof AttendanceEvent;
        $hasOut = $latest[AttendanceEvent::TYPE_CLOCK_OUT] instanceof AttendanceEvent;
        $lock = PeriodLock::query()->whereIn('period_start', $this->periodStartValues(substr($workDate, 0, 7).'-01'))->first();

        return [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->full_name,
                'employee_number' => $employee->employee_number,
            ],
            'work_date' => $workDate,
            'workDateLabel' => $this->date($workDate),
            'shift' => $shift instanceof Shift ? [
                'name' => $shift->name,
                'start' => $shift->timeRange()['start'],
                'end' => $shift->timeRange()['end'],
                'spans_next_day' => $shift->spans_next_day,
                'break_minutes' => $shift->break_minutes,
            ] : null,
            'lastEvent' => $last instanceof AttendanceEvent ? [
                'event_type' => $last->event_type,
                'occurred_at' => AttendanceCalendar::localLabel($last->occurred_at),
                'source' => $last->source,
            ] : null,
            'can' => [
                'clock_in' => ! $hasIn,
                'clock_out' => $hasIn && ! $hasOut,
            ],
            'employees' => $this->employeeOptionList($employees),
            'clientEventId' => (string) Str::uuid(),
            'timezone' => AttendanceCalendar::timezone(),
            'locked' => $lock instanceof PeriodLock && $lock->isLocked(),
            'links' => $this->links(),
            'defaultEventType' => $hasIn ? AttendanceEvent::TYPE_CLOCK_OUT : AttendanceEvent::TYPE_CLOCK_IN,
            'formAction' => route('attendance.clock.store'),
            'errors' => $this->formErrors(),
            'old' => $this->oldInput(),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function correctionForm(
        Employee $employee,
        ?string $workDate,
        ?string $attendanceEventId,
        Membership $membership,
    ): array {
        $workDate = $workDate ?? AttendanceCalendar::localNow()->toDateString();
        $monthStart = substr($workDate, 0, 7).'-01';
        $monthEnd = CarbonImmutable::parse($monthStart)->endOfMonth()->toDateString();

        $events = $this->events->effectiveEventsForRange([$employee->id], $monthStart, $monthEnd)
            ->sortByDesc('occurred_at')
            ->take(50)
            ->values();

        $eventOptions = $events->map(static function (AttendanceEvent $event): array {
            return [
                'id' => $event->id,
                'label' => $event->event_type.' · '.AttendanceCalendar::localLabel($event->occurred_at).' · '.$event->source,
                'event_type' => $event->event_type,
                'source' => $event->source,
                'work_date' => $event->work_date->toDateString(),
                'occurred_at' => AttendanceCalendar::localLabel($event->occurred_at),
            ];
        })->all();

        $lock = PeriodLock::query()->whereIn('period_start', $this->periodStartValues($monthStart))->first();

        return [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->full_name,
                'employee_number' => $employee->employee_number,
            ],
            'employees' => [],
            'events' => $eventOptions,
            'workDate' => $workDate,
            'locked' => $lock instanceof PeriodLock && $lock->isLocked(),
            'can' => ['submit' => TenantContext::can($membership, 'attendance.correct')],
            'clientEventId' => (string) Str::uuid(),
            'expectedVersion' => null,
            'formAction' => route('attendance.corrections.store'),
            'cancelHref' => route('attendance.index'),
            'timezone' => AttendanceCalendar::timezone(),
            'links' => $this->links(),
            'errors' => $this->formErrors(),
            'old' => array_merge($this->oldInput(), ['attendance_event_id' => $attendanceEventId]),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function correctionEdit(AttendanceCorrection $correction, Membership $membership): array
    {
        $employee = Employee::query()->whereKey($correction->employee_id)->first();

        if (! $employee instanceof Employee) {
            throw new \InvalidArgumentException('Karyawan koreksi tidak ditemukan.');
        }

        $form = $this->correctionForm(
            $employee,
            $correction->startDate(),
            $correction->attendance_event_id,
            $membership,
        );

        $form['expectedVersion'] = (int) $correction->version;
        $form['formAction'] = route('attendance.corrections.update', $correction);
        $form['cancelHref'] = route('attendance.corrections.show', $correction);
        $form['old'] = array_merge($form['old'], [
            'attendance_event_id' => $correction->attendance_event_id,
            'correction_type' => $correction->correction_type,
            'work_date' => $correction->startDate(),
            'reason' => $correction->reason,
        ]);

        foreach (['clock_in', 'clock_out'] as $key) {
            $value = $correction->new_values[$key] ?? null;

            if (is_string($value) && $value !== '') {
                $form['old']['new_'.$key.'_at'] = AttendanceCalendar::toLocal($value)->format('Y-m-d\TH:i');
            }
        }

        return $form;
    }

    /**
     * @return array<string, mixed>
     */
    public function correctionDetail(
        AttendanceCorrection $correction,
        Membership $membership,
        bool $viewTimeline,
    ): array {
        $employee = Employee::query()->whereKey($correction->employee_id)->first();
        $lock = PeriodLock::query()
            ->whereIn('period_start', $this->periodStartValues(substr((string) $correction->startDate(), 0, 7).'-01'))
            ->first();

        $timeline = [];
        if ($viewTimeline && ($instance = $correction->approvalInstance()) instanceof ApprovalInstance) {
            $timeline = app(ApprovalPresenter::class)
                ->detail($instance, $membership, ['act' => false, 'cancel' => false, 'view_subject' => true])['timeline'] ?? [];
        }

        return [
            'correction' => [
                'id' => $correction->id,
                'employee' => [
                    'id' => $correction->employee_id,
                    'name' => $employee instanceof Employee ? $employee->full_name : '—',
                    'employee_number' => $employee instanceof Employee ? $employee->employee_number : null,
                ],
                'attendance_event_id' => $correction->attendance_event_id,
                'correction_type' => $correction->correction_type,
                'correction_type_label' => ucfirst($correction->correction_type),
                'work_date' => $correction->startDate(),
                'work_date_label' => $this->date($correction->startDate()),
                'old_values' => $this->displayValues($correction->old_values),
                'new_values' => $this->displayValues($correction->new_values),
                'reason' => $correction->reason,
                'status' => $correction->status,
                'requested_by' => $this->memberName($correction->requested_by_membership_id),
                'approved_by' => $this->memberName($correction->approved_by_membership_id),
                'version' => (int) $correction->version,
                'created_at' => $correction->created_at->format('d-m-Y H:i'),
                'updated_at' => $correction->updated_at->format('d-m-Y H:i'),
            ],
            'approvalTimeline' => $timeline,
            'lock' => $lock instanceof PeriodLock ? [
                'period_start' => $lock->period_start->toDateString(),
                'period_end' => $lock->period_end->toDateString(),
                'status' => $lock->status,
            ] : null,
            'can' => ['view_timeline' => $viewTimeline],
            'expectedVersion' => (int) $correction->version,
            'clientEventId' => (string) Str::uuid(),
            'submitAction' => route('attendance.corrections.submit', $correction),
            'timezone' => AttendanceCalendar::timezone(),
            'links' => $this->links(),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function periodLocks(): array
    {
        $locks = PeriodLock::query()->orderByDesc('period_start')->get();
        $rows = [];
        $lockedPeriods = [];

        foreach ($locks as $lock) {
            $count = AttendanceCorrection::query()
                ->whereDate('work_date', '>=', $lock->period_start->toDateString())
                ->whereDate('work_date', '<=', $lock->period_end->toDateString())
                ->count();

            $rows[] = [
                'id' => $lock->id,
                'cells' => [
                    'period_start' => ['text' => $lock->period_start->toDateString()],
                    'period_end' => ['text' => $lock->period_end->toDateString()],
                    'status' => ['badge' => ['status' => $lock->isLocked() ? 'warning' : 'neutral', 'label' => $lock->isLocked() ? 'Terkunci' : 'Terbuka']],
                    'locked_by' => ['text' => $this->memberName($lock->locked_by_membership_id)],
                    'locked_at' => ['text' => $lock->locked_at?->format('d-m-Y H:i') ?? '—'],
                    'unlocked_by' => ['text' => $this->memberName($lock->unlocked_by_membership_id)],
                    'unlocked_at' => ['text' => $lock->unlocked_at?->format('d-m-Y H:i') ?? '—'],
                    'unlock_reason' => ['text' => $lock->unlock_reason ?? '—'],
                    'correction_count' => ['text' => (string) $count],
                ],
                'actions' => [],
            ];

            if ($lock->isLocked()) {
                $lockedPeriods[] = [
                    'id' => $lock->id,
                    'period_label' => $lock->period_start->isoFormat('MMMM YYYY'),
                    'unlockAction' => route('attendance.period-locks.unlock', $lock),
                ];
            }
        }

        return [
            'table' => [
                'columns' => [
                    ['key' => 'period_start', 'label' => 'Awal'],
                    ['key' => 'period_end', 'label' => 'Akhir'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'locked_by', 'label' => 'Dikunci oleh'],
                    ['key' => 'locked_at', 'label' => 'Dikunci pada'],
                    ['key' => 'unlocked_by', 'label' => 'Dibuka oleh'],
                    ['key' => 'unlocked_at', 'label' => 'Dibuka pada'],
                    ['key' => 'unlock_reason', 'label' => 'Alasan buka'],
                    ['key' => 'correction_count', 'label' => 'Koreksi'],
                ],
                'rows' => $rows,
                'pagination' => null,
                'loading' => false,
                'error' => null,
                'empty' => $rows === [] ? ['title' => 'Belum ada periode lock', 'description' => 'Kunci periode bulanan untuk menolak koreksi.'] : null,
            ],
            'lockedPeriods' => $lockedPeriods,
            'can' => ['manage_lock' => true],
            'lockForm' => [
                'action' => route('attendance.period-locks.store'),
                'period' => AttendanceCalendar::localNow()->format('Y-m'),
                'confirm' => false,
            ],
            'timezone' => AttendanceCalendar::timezone(),
            'links' => $this->links(),
            'errors' => $this->formErrors(),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @param  array<int, AttendanceEvent>  $events
     * @param  Collection<string, PeriodLock>  $locks
     * @return array<string, mixed>
     */
    private function attendanceRow(
        Employee $employee,
        string $workDate,
        ?Shift $shift,
        array $events,
        ?AttendanceCorrection $correction,
        $locks,
    ): array {
        $latest = AttendanceCalendar::latestEvents($events);
        $clockIn = $latest[AttendanceEvent::TYPE_CLOCK_IN];
        $clockOut = $latest[AttendanceEvent::TYPE_CLOCK_OUT];

        $status = 'off';

        if ($shift instanceof Shift) {
            if (! $clockIn instanceof AttendanceEvent) {
                $status = 'absent';
            } elseif (! $clockOut instanceof AttendanceEvent) {
                $status = 'incomplete';
            } else {
                $start = AttendanceCalendar::shiftStartUtc($shift, $workDate)->setTimezone(AttendanceCalendar::timezone());
                $actualIn = AttendanceCalendar::toLocal($clockIn->occurred_at);
                $status = $actualIn->lessThanOrEqualTo($start) ? 'on_time' : 'late';
            }
        } elseif (count($events) > 0) {
            $status = $clockOut instanceof AttendanceEvent ? 'on_time' : 'incomplete';
        }

        $source = '—';
        $last = null;
        foreach ($events as $event) {
            if ($last === null || $event->created_at->greaterThan($last->created_at)) {
                $last = $event;
            }
        }
        if ($last instanceof AttendanceEvent) {
            $source = $last->source;
        }

        $duration = null;

        if ($clockIn instanceof AttendanceEvent && $clockOut instanceof AttendanceEvent) {
            $minutes = $clockIn->occurred_at->diffInMinutes($clockOut->occurred_at, false);
            if ($minutes < 0) {
                $minutes += 24 * 60;
            }
            $break = $shift instanceof Shift ? $shift->break_minutes : 0;
            $duration = max(0, $minutes - $break);
        }

        $correctionStatus = $correction instanceof AttendanceCorrection ? $correction->status : 'none';
        $meta = self::STATUS_META[$status];
        $correctionMeta = self::CORRECTION_META[$correctionStatus] ?? self::CORRECTION_META['none'];
        $lock = $locks[substr($workDate, 0, 7)] ?? null;
        $locked = $lock instanceof PeriodLock && $lock->isLocked();
        $range = $shift?->timeRange();

        $actions = [];

        $actor = TenantContext::membership();

        $canCorrect = $actor instanceof Membership
            && TenantContext::can($actor, 'attendance.correct')
            && (TenantContext::can($actor, 'attendance.manage') || $actor->employee_id === $employee->id);

        if ($canCorrect) {
            $actions[] = [
                'label' => 'Koreksi',
                'href' => route('attendance.corrections.create', ['employee_id' => $employee->id, 'work_date' => $workDate]),
                'icon' => 'file',
                'srSuffix' => $employee->full_name.' '.$workDate,
            ];
        }

        return [
            'id' => $employee->id.'|'.$workDate,
            'cells' => [
                'employee' => ['text' => $employee->full_name, 'meta' => $employee->employee_number],
                'work_date' => ['text' => $this->date($workDate)],
                'shift' => $shift instanceof Shift
                    ? ['text' => $shift->name, 'meta' => $range['start'].'–'.$range['end'].($shift->spans_next_day ? ' · lintas hari' : '')]
                    : ['text' => '—'],
                'scheduled' => ['text' => $range !== null ? $range['start'].' / '.$range['end'] : '—'],
                'actual' => ['text' => $this->clockPair($clockIn, $clockOut)],
                'duration' => ['text' => $duration !== null ? $this->durationLabel($duration, $shift instanceof Shift ? $shift->break_minutes : 0) : '—'],
                'status' => ['badge' => ['status' => $meta['tone'], 'label' => $meta['label']]],
                'source' => ['text' => ucfirst($source)],
                'correction' => ['badge' => ['status' => $correctionMeta['tone'], 'label' => $correctionMeta['label']]],
                'lock' => ['badge' => ['status' => $locked ? 'warning' : 'neutral', 'label' => $locked ? 'Terkunci' : 'Terbuka']],
            ],
            'actions' => $actions,
            '_status' => $status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function shell(
        Request $request,
        Membership $membership,
        string $title,
        string $active,
        array $breadcrumbs = [],
        ?array $pageError = null,
    ): array {
        $tenantName = (string) session('auth.tenant_name', '');

        if ($tenantName === '') {
            $tenantName = (string) Tenant::query()->whereKey($membership->tenant_id)->value('name');
        }

        $role = (string) session('auth.membership_role', '');
        if ($role === '') {
            $role = (string) ($membership->getRoleNames()->first() ?? 'Employee');
        }

        $user = $request->user();

        return [
            'title' => $title,
            'active' => $active,
            'tenant' => ['name' => $tenantName, 'meta' => null],
            'user' => [
                'name' => $user !== null ? (string) $user->name : 'Pengguna',
                'role' => $role,
                'initials' => $this->initials($user !== null ? (string) $user->name : 'Pengguna'),
            ],
            'nav' => $this->nav($membership),
            'breadcrumbs' => $breadcrumbs !== [] ? $breadcrumbs : [['label' => $title, 'href' => null]],
            'flash' => $this->flash($request),
            'pageError' => $pageError,
            'stale' => null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function nav(Membership $membership): array
    {
        return app(AppNavigation::class)->for($membership);
    }

    /**
     * @return list<string>|null Null means "all employees in tenant".
     */
    private function scopeEmployeeIds(Membership $membership): ?array
    {
        if (TenantContext::can($membership, 'attendance.manage')) {
            return null;
        }

        $self = $membership->employee_id;

        if (! is_string($self) || $self === '') {
            return [];
        }

        if ($membership->getRoleNames()->contains('Manager')) {
            $today = TenantContext::today();

            $direct = EmploymentAssignment::query()
                ->where('manager_employee_id', $self)
                ->effectiveOn($today)
                ->pluck('employee_id')
                ->all();

            return array_values(array_unique(array_merge([$self], $direct)));
        }

        return [$self];
    }

    /**
     * @param  list<string>|null  $scope
     * @return list<string>
     */
    private function employeeIdsForFilters(?array $scope, ?string $employeeFilter, ?string $orgUnitFilter): array
    {
        $query = Employee::query();

        if ($scope !== null) {
            $query->whereIn('id', $scope);
        }

        if ($employeeFilter !== null) {
            $query->whereKey($employeeFilter);
        }

        if ($orgUnitFilter !== null) {
            $today = TenantContext::today();
            $query->whereIn('id', EmploymentAssignment::query()
                ->select('employee_id')
                ->where('org_unit_id', $orgUnitFilter)
                ->effectiveOn($today));
        }

        return $query->pluck('id')->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, Employee>
     */
    private function employees(array $ids): array
    {
        return Employee::query()->whereIn('id', $ids)->get()->keyBy('id')->all();
    }

    /**
     * @param  list<string>|null  $scope
     * @return array{employees:list<array{value:string,label:string}>,org_units:list<array{value:string,label:string}>,statuses:list<array{value:string,label:string}>,sources:list<array{value:string,label:string}>}
     */
    private function filterOptions(?array $scope): array
    {
        $employeeQuery = Employee::query()->where('status', 'active');

        if ($scope !== null) {
            $employeeQuery->whereIn('id', $scope);
        }

        $employees = $employeeQuery->orderBy('full_name')->get()->map(static fn (Employee $employee): array => [
            'value' => $employee->id,
            'label' => $employee->full_name.' · '.$employee->employee_number,
        ])->all();

        $orgUnits = OrgUnit::query()->orderBy('name')->get()->map(static fn (OrgUnit $unit): array => [
            'value' => $unit->id,
            'label' => $unit->name,
        ])->all();

        $statuses = array_map(static fn (string $status): array => [
            'value' => $status,
            'label' => self::STATUS_META[$status]['label'],
        ], self::STATUSES);

        $sources = array_map(static fn (string $source): array => [
            'value' => $source,
            'label' => ucfirst($source),
        ], self::SOURCES);

        return [
            'employees' => $employees,
            'org_units' => $orgUnits,
            'statuses' => $statuses,
            'sources' => $sources,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $options
     * @return list<array<string, mixed>>
     */
    private function filterFields(array $filters, array $options): array
    {
        return [
            ['name' => 'date_from', 'label' => 'Dari tanggal', 'type' => 'date', 'value' => $filters['date_from']],
            ['name' => 'date_to', 'label' => 'Sampai tanggal', 'type' => 'date', 'value' => $filters['date_to']],
            ['name' => 'employee_id', 'label' => 'Karyawan', 'type' => 'select', 'value' => $filters['employee_id'], 'placeholder' => 'Semua karyawan', 'options' => $this->optionMap($options['employees'])],
            ['name' => 'org_unit_id', 'label' => 'Unit', 'type' => 'select', 'value' => $filters['org_unit_id'], 'placeholder' => 'Semua unit', 'options' => $this->optionMap($options['org_units'])],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'value' => $filters['status'], 'placeholder' => 'Semua status', 'options' => $this->optionMap($options['statuses'])],
            ['name' => 'source', 'label' => 'Sumber', 'type' => 'select', 'value' => $filters['source'], 'placeholder' => 'Semua sumber', 'options' => $this->optionMap($options['sources'])],
            ['name' => 'per_page', 'label' => 'Per halaman', 'type' => 'select', 'value' => (string) $filters['per_page'], 'options' => [25 => '25', 50 => '50', 100 => '100']],
        ];
    }

    /**
     * @param  list<array{value:string,label:string}>  $options
     * @return array<string, string>
     */
    private function optionMap(array $options): array
    {
        $map = [];

        foreach ($options as $option) {
            $map[$option['value']] = $option['label'];
        }

        return $map;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function indexColumns(string $sort, string $direction): array
    {
        $sorted = static fn (string $key): ?string => $key === $sort ? $direction : null;

        return [
            ['key' => 'employee', 'label' => 'Karyawan', 'sortable' => true, 'sort_key' => 'employee_name', 'sorted' => $sorted('employee_name')],
            ['key' => 'work_date', 'label' => 'Tanggal kerja', 'sortable' => true, 'sort_key' => 'work_date', 'sorted' => $sorted('work_date')],
            ['key' => 'shift', 'label' => 'Shift', 'sortable' => true, 'sort_key' => 'shift', 'sorted' => $sorted('shift')],
            ['key' => 'scheduled', 'label' => 'Jadwal'],
            ['key' => 'actual', 'label' => 'Aktual'],
            ['key' => 'duration', 'label' => 'Durasi'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'sort_key' => 'status', 'sorted' => $sorted('status')],
            ['key' => 'source', 'label' => 'Sumber'],
            ['key' => 'correction', 'label' => 'Koreksi'],
            ['key' => 'lock', 'label' => 'Periode'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sortRows(array $rows, string $sort, string $direction): array
    {
        usort($rows, static function (array $a, array $b) use ($sort, $direction): int {
            $value = match ($sort) {
                'employee_name' => ($a['cells']['employee']['text'] ?? '').($a['cells']['employee']['meta'] ?? ''),
                'status' => $a['_status'] ?? '',
                'shift' => $a['cells']['shift']['text'] ?? '',
                default => $a['cells']['work_date']['text'] ?? '',
            };

            $other = match ($sort) {
                'employee_name' => ($b['cells']['employee']['text'] ?? '').($b['cells']['employee']['meta'] ?? ''),
                'status' => $b['_status'] ?? '',
                'shift' => $b['cells']['shift']['text'] ?? '',
                default => $b['cells']['work_date']['text'] ?? '',
            };

            $result = strcmp((string) $value, (string) $other);

            return $direction === 'asc' ? $result : -$result;
        });

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function kpi(array $rows, string $dateFrom, string $dateTo, string $timezone): array
    {
        $counts = [
            'total' => count($rows),
            'on_time' => 0,
            'late' => 0,
            'absent' => 0,
            'incomplete' => 0,
            'off' => 0,
        ];

        foreach ($rows as $row) {
            $status = $row['_status'] ?? 'off';
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            }
        }

        $from = CarbonImmutable::parse($dateFrom)->isoFormat('D MMMM YYYY');
        $to = CarbonImmutable::parse($dateTo)->isoFormat('D MMMM YYYY');

        return array_merge($counts, [
            'period_label' => $from.' – '.$to,
            'timezone' => $timezone,
        ]);
    }

    private function lockForRange(string $dateFrom, string $dateTo): ?array
    {
        if (substr($dateFrom, 0, 7) !== substr($dateTo, 0, 7)) {
            return null;
        }

        $lock = PeriodLock::query()->whereIn('period_start', $this->periodStartValues(substr($dateFrom, 0, 7).'-01'))->first();

        if (! $lock instanceof PeriodLock) {
            return null;
        }

        return [
            'period_start' => $lock->period_start->toDateString(),
            'period_end' => $lock->period_end->toDateString(),
            'status' => $lock->status,
            'locked_at' => $lock->locked_at?->format('d-m-Y H:i'),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>
     */
    private function displayValues(?array $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $result = [];

        foreach ($values as $key => $value) {
            if (in_array($key, ['clock_in', 'clock_out'], true) && is_string($value)) {
                $result[$key] = AttendanceCalendar::toLocal($value)->format('d-m-Y H:i');
            } elseif ($key === 'voided') {
                $result[$key] = $value ? 'Dibatalkan' : 'Tidak';
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function clockPair(?AttendanceEvent $in, ?AttendanceEvent $out): string
    {
        $format = static function (?AttendanceEvent $event): string {
            return $event instanceof AttendanceEvent
                ? AttendanceCalendar::toLocal($event->occurred_at)->format('H:i')
                : '—';
        };

        if ($in === null && $out === null) {
            return '—';
        }

        return $format($in).' / '.$format($out);
    }

    private function memberName(?string $membershipId): string
    {
        if ($membershipId === null) {
            return '—';
        }

        $membership = Membership::query()
            ->forTenant((string) TenantContext::tenantId())
            ->with(['employee', 'user'])
            ->whereKey($membershipId)
            ->first();

        if (! $membership instanceof Membership) {
            return '—';
        }

        $teamMember = $membership->employee()->first();

        return $teamMember instanceof Employee
            ? $teamMember->full_name
            : (string) $membership->user()->value('name');
    }

    private function durationLabel(int $minutes, int $break): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $hours.'j '.$rest.'m · ist. '.$break.'m';
    }

    private function date(?string $date): string
    {
        return $date !== null && $date !== ''
            ? CarbonImmutable::parse($date)->format('d-m-Y')
            : '—';
    }

    /**
     * @param  list<Employee>  $employees
     * @return list<array{id:string,name:string,number:string}>
     */
    private function employeeOptionList(array $employees): array
    {
        return array_map(static fn (Employee $employee): array => [
            'id' => $employee->id,
            'name' => $employee->full_name,
            'number' => $employee->employee_number,
        ], $employees);
    }

    /**
     * @return array<string, mixed>
     */
    private function links(): array
    {
        return [
            'index' => route('attendance.index'),
            'clock' => route('attendance.clock.show'),
            'schedule' => route('attendance.schedule'),
            'shifts' => route('attendance.shifts'),
            'correction' => route('attendance.corrections.create'),
            'locks' => route('attendance.period-locks.index'),
        ];
    }

    /**
     * @return array{title:string,description:string|null,actionLabel:string|null,actionHref:string|null}
     */
    private function emptyState(int $activeFilterCount): array
    {
        if ($activeFilterCount > 0) {
            return [
                'title' => 'Tidak ada hasil',
                'description' => 'Tidak ada absensi yang cocok dengan filter aktif. Ubah atau reset filter.',
                'actionLabel' => 'Reset filter',
                'actionHref' => route('attendance.index'),
            ];
        }

        return [
            'title' => 'Belum ada data absensi',
            'description' => 'Belum ada event atau jadwal pada periode ini. Mulai dengan clock in.',
            'actionLabel' => 'Clock sekarang',
            'actionHref' => route('attendance.clock.show'),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function formErrors(): array
    {
        $bag = session()->get('errors');
        $errors = [];

        if ($bag instanceof ViewErrorBag) {
            foreach ($bag->getBag('default')->getMessages() as $field => $messages) {
                $errors[$field] = array_values((array) $messages);
            }
        }

        return $errors;
    }

    /**
     * @return array<string, mixed>
     */
    private function oldInput(): array
    {
        return (array) session()->getOldInput();
    }

    /**
     * @return array{status:list<string>,error:string|null,warning:string|null}
     */
    private function flash(Request $request): array
    {
        $status = $request->session()->get('status');
        $statuses = is_array($status)
            ? array_values(array_map(static fn (mixed $message): string => (string) $message, $status))
            : (is_string($status) && $status !== '' ? [$status] : []);

        $error = $request->session()->get('error');
        $warning = $request->session()->get('warning');

        return [
            'status' => $statuses,
            'error' => is_string($error) && $error !== '' ? $error : null,
            'warning' => is_string($warning) && $warning !== '' ? $warning : null,
        ];
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return strtoupper(substr($parts[0] ?? 'A', 0, 1).substr($parts[1] ?? '', 0, 1));
    }

    /**
     * @return list<string>
     */
    private function periodStartValues(string $start): array
    {
        return [$start, $start.' 00:00:00'];
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
