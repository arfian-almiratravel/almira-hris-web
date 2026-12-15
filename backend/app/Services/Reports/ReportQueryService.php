<?php

namespace App\Services\Reports;

use App\Domain\Attendance\AttendanceCalendar;
use App\Domain\Attendance\AttendanceEventResolver;
use App\Domain\Leave\LeaveQuantity;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\OrgUnit;
use App\Models\ReportExport;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use App\Support\Navigation\AppNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Fixed, server-derived report queries and contract-shaped view data
 * (T15 contract §2.2–§2.5, AC-T15-1/3/4).
 *
 * Numbers come from attendance events/schedules and leave requests/ledger;
 * nothing is recalculated in Blade. List/export queries never select private
 * employee fields, salary, reason, medical or attachment content.
 */
final class ReportQueryService
{
    public const SORTS_ATTENDANCE = ['work_date', 'employee_name', 'status'];

    public const SORTS_LEAVE = ['start_date', 'employee_name', 'status'];

    public const DIRECTIONS = ['asc', 'desc'];

    public const PER_PAGE = [25, 50, 100];

    public const STATUSES_ATTENDANCE = ['on_time', 'late', 'absent', 'incomplete', 'off'];

    /**
     * Employees loaded per attendance chunk. Keeps schedule/event memory bounded
     * for tenant-wide reports with many employees (A12 scale).
     */
    private const ATTENDANCE_CHUNK = 100;

    /**
     * Hard cap on the number of rows an attendance page merge may retain. Deep
     * `?page=N` requests are clamped to this window so a caller cannot force the
     * previous O(n) materialisation (see `attendanceRows()`). Overridable through
     * `reports.attendance_max_page_rows` to keep the bound testable.
     */
    public const ATTENDANCE_MAX_PAGE_ROWS = 2000;

    private const ATTENDANCE_STATUS_META = [
        'on_time' => ['tone' => 'success', 'label' => 'Tepat waktu'],
        'late' => ['tone' => 'warning', 'label' => 'Terlambat'],
        'absent' => ['tone' => 'danger', 'label' => 'Tidak hadir'],
        'incomplete' => ['tone' => 'warning', 'label' => 'Belum lengkap'],
        'off' => ['tone' => 'neutral', 'label' => 'Libur'],
    ];

    private const LEAVE_STATUS_META = [
        'draft' => ['tone' => 'neutral', 'label' => 'Draf'],
        'submitted' => ['tone' => 'warning', 'label' => 'Terkirim'],
        'awaiting_approval' => ['tone' => 'warning', 'label' => 'Menunggu persetujuan'],
        'approved' => ['tone' => 'success', 'label' => 'Disetujui'],
        'rejected' => ['tone' => 'danger', 'label' => 'Ditolak'],
        'cancelled' => ['tone' => 'neutral', 'label' => 'Dibatalkan'],
        'reversed' => ['tone' => 'warning', 'label' => 'Dibalik'],
    ];

    private const EXPORT_STATUS_META = [
        ReportExport::STATUS_QUEUED => ['tone' => 'warning', 'label' => 'Antre'],
        ReportExport::STATUS_RUNNING => ['tone' => 'warning', 'label' => 'Berjalan'],
        ReportExport::STATUS_SUCCEEDED => ['tone' => 'success', 'label' => 'Berhasil'],
        ReportExport::STATUS_FAILED => ['tone' => 'danger', 'label' => 'Gagal'],
    ];

    public function __construct(
        private readonly ReportScopeResolver $scope,
        private readonly AttendanceEventResolver $events,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function hub(Membership $membership): array
    {
        $scope = $this->scope->forMembership($membership);
        $canReports = TenantContext::can($membership, 'report.view');
        $canJobs = TenantContext::can($membership, 'report.job.view');

        return [
            'cards' => [
                [
                    'key' => 'attendance',
                    'label' => 'Laporan absensi',
                    'description' => 'Ringkasan kehadiran per periode: tepat waktu, terlambat, tidak hadir, dan belum lengkap.',
                    'href' => route('reports.attendance', $this->attendanceDefaultQuery()),
                    'can' => $canReports,
                ],
                [
                    'key' => 'leave',
                    'label' => 'Laporan cuti',
                    'description' => 'Penggunaan dan pengajuan cuti per tahun, kebijakan, dan status persetujuan.',
                    'href' => route('reports.leave', ['year' => (string) CarbonImmutable::now(TenantContext::timezone())->year]),
                    'can' => $canReports,
                ],
                [
                    'key' => 'jobs',
                    'label' => 'Job & export',
                    'description' => 'Status job, riwayat export CSV, korelasi, dan unduhan yang sudah siap.',
                    'href' => route('reports.jobs'),
                    'can' => $canJobs,
                ],
            ],
            'notificationUnread' => $this->unreadNotifications($membership),
            'can' => ['view_jobs' => $canJobs],
            'scopeLabel' => $scope['label'],
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function attendance(array $filters, Membership $membership): array
    {
        $data = $this->attendanceRows($filters, $membership);
        $rows = $data['rows'];
        $perPage = $data['per_page'];
        $page = $data['page'];
        $total = $data['total'];
        $summary = $this->attendanceSummary($data['summary'], $data['date_from'], $data['date_to']);
        $activeFilters = $this->activeFilterCount($data['filters'], ['org_unit_id', 'status']);

        $export = $this->exportPanel($membership, ReportExport::TYPE_ATTENDANCE, $data['filters']);

        return [
            'title' => 'Laporan absensi',
            'filters' => $data['filters'],
            'filterFields' => $this->attendanceFilterFields($data['filters']),
            'hiddenFilterFields' => $this->hiddenFilterFields($data['filters']),
            'filterOptions' => $this->attendanceFilterOptions(),
            'sort' => [
                'key' => $data['filters']['sort'],
                'direction' => $data['filters']['direction'],
                'allowed' => self::SORTS_ATTENDANCE,
            ],
            'summary' => $summary,
            'table' => [
                'columns' => $this->attendanceColumns($data['filters']['sort'], $data['filters']['direction']),
                'rows' => array_map(fn (array $row): array => $this->attendancePresentRow($row), $rows),
                'pagination' => [
                    'page' => $page,
                    'pages' => $data['pages'],
                    'from' => $total === 0 ? null : (($page - 1) * $perPage) + 1,
                    'to' => $total === 0 ? null : min($page * $perPage, $total),
                    'total' => $total,
                ],
                'loading' => false,
                'error' => null,
                'page_capped' => $data['page_capped'],
                'max_visible_rows' => $data['max_visible_rows'],
                'empty' => $total === 0 ? $this->attendanceEmptyState($activeFilters) : null,
            ],
            'export' => $export,
            'can' => [
                'export' => TenantContext::can($membership, 'report.export') && $data['scope']['scope'] !== ReportScopeResolver::SCOPE_NONE,
                'view_team' => $this->scope->canViewTeam($membership),
                'view_all' => $this->scope->canViewAll($membership),
            ],
            'emptyState' => $this->attendanceEmptyState($activeFilters),
            'activeFilterCount' => $activeFilters,
            'scopeLabel' => $data['scope']['label'],
            'timezone' => AttendanceCalendar::timezone(),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function leave(array $filters, Membership $membership): array
    {
        $data = $this->leaveQuery($filters, $membership);
        /** @var LengthAwarePaginator<int, LeaveRequest> $paginator */
        $paginator = $data['paginator'];
        $activeFilters = $this->activeFilterCount($data['filters'], ['policy_id', 'status', 'org_unit_id']);
        $includeEmployee = true;

        $export = $this->exportPanel($membership, ReportExport::TYPE_LEAVE, $data['filters']);

        return [
            'title' => 'Laporan cuti',
            'filters' => $data['filters'],
            'filterFields' => $this->leaveFilterFields($data['filters']),
            'hiddenFilterFields' => $this->hiddenFilterFields($data['filters']),
            'filterOptions' => $this->leaveFilterOptions(),
            'sort' => [
                'key' => $data['filters']['sort'],
                'direction' => $data['filters']['direction'],
                'allowed' => self::SORTS_LEAVE,
            ],
            'summary' => $data['summary'],
            'table' => [
                'columns' => $this->leaveColumns($includeEmployee, $data['filters']['sort'], $data['filters']['direction']),
                'rows' => array_map(
                    fn (LeaveRequest $request): array => $this->leavePresentRow($request, $includeEmployee),
                    $paginator->items(),
                ),
                'pagination' => $paginator->total() === 0 ? [
                    'page' => 1,
                    'pages' => 1,
                    'from' => null,
                    'to' => null,
                    'total' => 0,
                ] : [
                    'page' => $paginator->currentPage(),
                    'pages' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                ],
                'loading' => false,
                'error' => null,
                'empty' => $paginator->total() === 0 ? $this->leaveEmptyState($activeFilters) : null,
            ],
            'export' => $export,
            'can' => [
                'export' => TenantContext::can($membership, 'report.export') && $data['scope']['scope'] !== ReportScopeResolver::SCOPE_NONE,
                'view_team' => $this->scope->canViewTeam($membership),
                'view_all' => $this->scope->canViewAll($membership),
            ],
            'emptyState' => $this->leaveEmptyState($activeFilters),
            'activeFilterCount' => $activeFilters,
            'scopeLabel' => $data['scope']['label'],
            'timezone' => null,
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jobs(Membership $membership): array
    {
        $canRetry = TenantContext::can($membership, 'report.job.retry');

        /** @var LengthAwarePaginator<int, ReportExport> $paginator */
        $paginator = ReportExport::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'page', max(1, (int) request()->query('page', 1)));

        $rows = array_map(
            fn (ReportExport $export): array => $this->jobRow($export, $canRetry),
            $paginator->items(),
        );

        return [
            'title' => 'Job & export',
            'table' => [
                'columns' => [
                    ['key' => 'type', 'label' => 'Jenis'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'correlation', 'label' => 'Korelasi'],
                    ['key' => 'attempts', 'label' => 'Percobaan', 'numeric' => true],
                    ['key' => 'created_at', 'label' => 'Dibuat'],
                    ['key' => 'started_at', 'label' => 'Mulai'],
                    ['key' => 'finished_at', 'label' => 'Selesai'],
                    ['key' => 'actions', 'label' => 'Aksi'],
                ],
                'rows' => $rows,
                'pagination' => [
                    'page' => $paginator->currentPage(),
                    'pages' => max(1, $paginator->lastPage()),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                ],
                'loading' => false,
                'error' => null,
                'empty' => $rows === [] ? [
                    'title' => 'Belum ada job export',
                    'description' => 'Belum ada job export pada tenant ini. Buat export dari halaman laporan.',
                    'actionLabel' => null,
                    'actionHref' => null,
                ] : null,
            ],
            'export' => null,
            'can' => [
                'retry' => $canRetry,
                'view_jobs' => TenantContext::can($membership, 'report.job.view'),
            ],
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @return list<string>
     */
    public function attendanceCsvHeader(): array
    {
        return ['employee_number', 'employee_name', 'work_date', 'shift', 'scheduled_in', 'scheduled_out', 'actual_in', 'actual_out', 'status', 'source'];
    }

    /**
     * Stream attendance CSV rows in the global sort order.
     *
     * Each employee chunk is already sorted; it is spilled to a temp run file,
     * then a bounded k-way heap merge yields rows across chunks. Memory stays
     * O(chunks + one row per run), not O(total rows).
     *
     * @param  array<string, mixed>  $filters
     * @return \Generator<int, list<string>>
     */
    public function attendanceCsvChunks(array $filters, Membership $membership): \Generator
    {
        $context = $this->attendanceContext($filters, $membership);
        $paths = [];

        try {
            foreach ($this->attendanceChunks($context) as $rows) {
                if ($rows === []) {
                    continue;
                }

                $records = [];

                foreach ($rows as $row) {
                    $records[] = $this->attendanceCsvRecord($row);
                }

                $paths[] = $this->writeCsvRun($records);
            }

            yield from $this->mergeCsvRuns($paths, $context['sort'], $context['direction']);
        } finally {
            foreach ($paths as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{cells: list<string>, employee_id: string, employee_name: string, status: string, work_date: string}
     */
    private function attendanceCsvRecord(array $row): array
    {
        return [
            'employee_id' => (string) $row['employee']->id,
            'employee_name' => (string) $row['employee_name'],
            'status' => (string) $row['status'],
            'work_date' => (string) $row['work_date'],
            'cells' => [
                (string) $row['employee_number'],
                (string) $row['employee_name'],
                (string) $row['work_date'],
                (string) $row['shift_name'],
                (string) $row['scheduled_in'],
                (string) $row['scheduled_out'],
                (string) $row['actual_in'],
                (string) $row['actual_out'],
                self::ATTENDANCE_STATUS_META[$row['status']]['label'],
                self::sourceLabel($row['source']),
            ],
        ];
    }

    /**
     * @param  list<array{cells: list<string>, employee_id: string, employee_name: string, status: string, work_date: string}>  $records
     */
    private function writeCsvRun(array $records): string
    {
        $path = tempnam(sys_get_temp_dir(), 'almira-t15-run-');

        if ($path === false) {
            throw new \RuntimeException('Tidak dapat membuat berkas sementara ekspor laporan.');
        }

        $handle = fopen($path, 'wb');

        if ($handle === false) {
            @unlink($path);

            throw new \RuntimeException('Tidak dapat membuka berkas sementara ekspor laporan.');
        }

        try {
            foreach ($records as $record) {
                fwrite($handle, json_encode($record, JSON_THROW_ON_ERROR)."\n");
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }

    /**
     * @param  list<string>  $paths
     * @return \Generator<int, list<string>>
     */
    private function mergeCsvRuns(array $paths, string $sort, string $direction): \Generator
    {
        $runs = [];

        foreach ($paths as $path) {
            $handle = fopen($path, 'rb');

            if ($handle === false) {
                continue;
            }

            $record = $this->readCsvRun($handle);

            if ($record === null) {
                fclose($handle);

                continue;
            }

            $runs[] = ['handle' => $handle, 'record' => $record];
        }

        $heap = [];

        $push = function (array $node) use (&$heap, $sort, $direction): void {
            $heap[] = $node;
            $index = count($heap) - 1;

            while ($index > 0) {
                $parent = intdiv($index - 1, 2);

                if (self::compareCsvRecords($heap[$index]['record'], $heap[$parent]['record'], $sort, $direction) >= 0) {
                    break;
                }

                [$heap[$index], $heap[$parent]] = [$heap[$parent], $heap[$index]];
                $index = $parent;
            }
        };

        $pop = function () use (&$heap, $sort, $direction): ?array {
            if ($heap === []) {
                return null;
            }

            $root = $heap[0];
            $last = array_pop($heap);
            $count = count($heap);

            if ($count > 0) {
                $heap[0] = $last;
                $index = 0;

                while (true) {
                    $left = ($index * 2) + 1;
                    $right = $left + 1;
                    $smallest = $index;

                    if ($left < $count && self::compareCsvRecords($heap[$left]['record'], $heap[$smallest]['record'], $sort, $direction) < 0) {
                        $smallest = $left;
                    }

                    if ($right < $count && self::compareCsvRecords($heap[$right]['record'], $heap[$smallest]['record'], $sort, $direction) < 0) {
                        $smallest = $right;
                    }

                    if ($smallest === $index) {
                        break;
                    }

                    [$heap[$index], $heap[$smallest]] = [$heap[$smallest], $heap[$index]];
                    $index = $smallest;
                }
            }

            return $root;
        };

        try {
            foreach ($runs as $run) {
                $push($run);
            }

            while (($node = $pop()) !== null) {
                yield $node['record']['cells'];

                $next = $this->readCsvRun($node['handle']);

                if ($next !== null) {
                    $push(['handle' => $node['handle'], 'record' => $next]);
                }
            }
        } finally {
            foreach ($runs as $run) {
                fclose($run['handle']);
            }
        }
    }

    /**
     * @param  resource  $handle
     * @return array{cells: list<string>, employee_id: string, employee_name: string, status: string, work_date: string}|null
     */
    private function readCsvRun($handle): ?array
    {
        $line = fgets($handle);

        if (! is_string($line)) {
            return null;
        }

        /** @var array{cells: list<string>, employee_id: string, employee_name: string, status: string, work_date: string} $record */
        $record = json_decode(trim($line), true, 512, JSON_THROW_ON_ERROR);

        return $record;
    }

    /**
     * @param  array{employee_id: string, employee_name: string, status: string, work_date: string}  $left
     * @param  array{employee_id: string, employee_name: string, status: string, work_date: string}  $right
     */
    private static function compareCsvRecords(array $left, array $right, string $sort, string $direction): int
    {
        return self::compareAttendanceValues(
            $left['employee_name'],
            $left['status'],
            $left['work_date'],
            $left['employee_id'],
            $right['employee_name'],
            $right['status'],
            $right['work_date'],
            $right['employee_id'],
            $sort,
            $direction,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{header: list<string>, rows: list<list<string>>}
     */
    /**
     * @return list<string>
     */
    public function leaveCsvHeader(): array
    {
        return ['employee_number', 'employee_name', 'policy', 'start_date', 'end_date', 'quantity', 'unit', 'status', 'approval_status'];
    }

    /**
     * Stream leave CSV rows so the export never builds the full row array.
     *
     * @param  array<string, mixed>  $filters
     * @return \Generator<int, list<string>>
     */
    public function leaveCsvRows(array $filters, Membership $membership): \Generator
    {
        $source = $this->leaveSourceQuery($filters, $membership);
        $query = $source['query'];
        $direction = $source['filters']['direction'];

        // Export is always complete: never reuse the paginated view rows.
        $query->orderBy('start_date', $direction)->orderBy('id');

        foreach ($query->lazy(500) as $request) {
            $snapshot = $request->policySnapshot();

            yield [
                (string) $request->employee->employee_number,
                (string) $request->employee->full_name,
                (string) ($snapshot['name'] ?? $request->policy->name),
                $request->start_date->toDateString(),
                $request->end_date->toDateString(),
                LeaveQuantity::human(LeaveQuantity::toMinor($request->quantity)),
                $request->unit,
                self::LEAVE_STATUS_META[$request->status]['label'] ?? ucfirst($request->status),
                $this->approvalBadge($request)['label'],
            ];
        }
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
        $userName = $user instanceof User ? (string) $user->name : 'Pengguna';

        return [
            'title' => $title,
            'active' => $active,
            'tenant' => ['name' => $tenantName, 'meta' => null],
            'user' => [
                'name' => $userName,
                'role' => $role,
                'initials' => $this->initials($userName),
            ],
            'nav' => $this->nav($membership),
            'breadcrumbs' => $breadcrumbs !== [] ? $breadcrumbs : [['label' => $title, 'href' => null]],
            'flash' => $this->flash($request),
            'pageError' => null,
            'stale' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     summary: array{total:int,on_time:int,late:int,absent:int,incomplete:int},
     *     filters: array<string, mixed>,
     *     scope: array{scope:string,label:string,employee_ids:list<string>|null},
     *     date_from: string,
     *     date_to: string,
     *     per_page: int,
     *     page: int,
     *     pages: int,
     *     total: int,
     *     page_capped: bool,
     *     max_visible_rows: int
     * }
     */
    private function attendanceRows(array $filters, Membership $membership): array
    {
        $context = $this->attendanceContext($filters, $membership);
        $counts = $this->attendanceCounts($context);
        $total = $counts['total'];
        $perPage = $context['per_page'];
        $maxPageRows = max($perPage, (int) config('reports.attendance_max_page_rows', self::ATTENDANCE_MAX_PAGE_ROWS));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $maxPage = max(1, intdiv($maxPageRows, $perPage));
        $pages = min($totalPages, $maxPage);
        $pageCapped = $total > 0 && $totalPages > $pages;
        $page = min(max(1, $context['page']), $pages);
        $rows = $this->attendancePageRows($context, $page, $perPage);

        return [
            'rows' => $rows,
            'summary' => $counts,
            'filters' => [
                'date_from' => $context['date_from'],
                'date_to' => $context['date_to'],
                'org_unit_id' => $context['org_unit_id'],
                'status' => $context['status'],
                'sort' => $context['sort'],
                'direction' => $context['direction'],
                'per_page' => $perPage,
            ],
            'scope' => $context['scope'],
            'date_from' => $context['date_from'],
            'date_to' => $context['date_to'],
            'per_page' => $perPage,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'page_capped' => $pageCapped,
            'max_visible_rows' => $pages * $perPage,
        ];
    }

    /**
     * Normalise the attendance filter set once; every chunk pass reuses it.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     date_from:string, date_to:string, org_unit_id:string|null, status:string|null,
     *     sort:string, direction:string, per_page:int, page:int,
     *     scope:array{scope:string,label:string,employee_ids:list<string>|null},
     *     employee_ids:list<string>
     * }
     */
    private function attendanceContext(array $filters, Membership $membership): array
    {
        $timezone = AttendanceCalendar::timezone();
        $today = CarbonImmutable::now($timezone);

        $dateFrom = $this->stringOrNull($filters['date_from'] ?? null) ?? $today->startOfMonth()->toDateString();
        $dateTo = $this->stringOrNull($filters['date_to'] ?? null) ?? $today->endOfMonth()->toDateString();
        $orgUnitId = $this->stringOrNull($filters['org_unit_id'] ?? null);
        $statusFilter = $this->stringOrNull($filters['status'] ?? null);
        $sort = $this->stringOrNull($filters['sort'] ?? null) ?? 'work_date';
        $direction = $this->stringOrNull($filters['direction'] ?? null) ?? 'desc';
        $perPage = (int) ($filters['per_page'] ?? 25);
        $page = max(1, (int) ($filters['page'] ?? 1));

        $sort = in_array($sort, self::SORTS_ATTENDANCE, true) ? $sort : 'work_date';
        $direction = in_array($direction, self::DIRECTIONS, true) ? $direction : 'desc';
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;

        $scope = $this->scope->forMembership($membership);
        $employeeIds = $this->scope->employeeIdsForFilters($scope['employee_ids'], $orgUnitId);

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'org_unit_id' => $orgUnitId,
            'status' => $statusFilter,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
            'page' => $page,
            'scope' => $scope,
            'employee_ids' => $employeeIds,
        ];
    }

    /**
     * Stream rows in bounded employee chunks so schedules/events for the whole
     * tenant are never resident at once. Each chunk is sorted independently;
     * callers merge/page without keeping the full dataset in memory.
     *
     * @param  array{date_from:string,date_to:string,status:string|null,sort:string,direction:string,employee_ids:list<string>}  $context
     * @return \Generator<int, list<array<string, mixed>>>
     */
    private function attendanceChunks(array $context): \Generator
    {
        foreach (array_chunk($context['employee_ids'], self::ATTENDANCE_CHUNK) as $employeeIds) {
            yield $this->attendanceChunkRows($context, $employeeIds);
        }
    }

    /**
     * Build the rows for one employee chunk (sorted, status-filtered).
     *
     * @param  array{date_from:string,date_to:string,status:string|null,sort:string,direction:string}  $context
     * @param  list<string>  $employeeIds
     * @return list<array<string, mixed>>
     */
    private function attendanceChunkRows(array $context, array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $schedules = ScheduleAssignment::query()
            ->whereDate('work_date', '>=', $context['date_from'])
            ->whereDate('work_date', '<=', $context['date_to'])
            ->whereIn('employee_id', $employeeIds)
            ->with('shift')
            ->get()
            ->keyBy(static fn (ScheduleAssignment $row): string => $row->employee_id.'|'.$row->work_date->toDateString());

        $events = $this->events->effectiveEventsForRange($employeeIds, $context['date_from'], $context['date_to']);
        $eventsByKey = [];

        foreach ($events as $event) {
            $eventsByKey[$event->employee_id.'|'.$event->work_date->toDateString()][] = $event;
        }

        $keys = [];

        foreach ($schedules as $key => $schedule) {
            if ($schedule->status !== ScheduleAssignment::STATUS_CANCELLED) {
                $keys[$key] = true;
            }
        }

        foreach ($eventsByKey as $key => $_) {
            $keys[$key] = true;
        }

        if ($keys === []) {
            return [];
        }

        $employees = $this->scope->employees($employeeIds);
        $rows = [];

        foreach (array_keys($keys) as $key) {
            [$employeeId, $workDate] = explode('|', $key, 2);
            $employee = $employees[$employeeId] ?? null;

            if (! $employee instanceof Employee) {
                continue;
            }

            $schedule = $schedules->get($key);
            $shift = $schedule instanceof ScheduleAssignment && $schedule->status !== ScheduleAssignment::STATUS_CANCELLED
                ? $schedule->shift
                : null;

            $row = $this->attendanceRawRow(
                $employee,
                $workDate,
                $shift instanceof Shift ? $shift : null,
                $eventsByKey[$key] ?? [],
            );

            if ($context['status'] !== null && $row['status'] !== $context['status']) {
                continue;
            }

            $rows[] = $row;
        }

        return $this->sortAttendanceRows($rows, $context['sort'], $context['direction']);
    }

    /**
     * Count rows + status totals without retaining rows.
     *
     * @param  array{date_from:string,date_to:string,status:string|null,sort:string,direction:string,employee_ids:list<string>}  $context
     * @return array{total:int,on_time:int,late:int,absent:int,incomplete:int}
     */
    private function attendanceCounts(array $context): array
    {
        $counts = ['total' => 0, 'on_time' => 0, 'late' => 0, 'absent' => 0, 'incomplete' => 0];

        foreach ($this->attendanceChunks($context) as $rows) {
            foreach ($rows as $row) {
                $counts['total']++;

                if (array_key_exists($row['status'], $counts)) {
                    $counts[$row['status']]++;
                }
            }
        }

        return $counts;
    }

    /**
     * Select the requested page by merging sorted chunks, capped at the page
     * window (offset + per_page). Memory stays bounded by the chunk size plus
     * the visible window instead of the full tenant result set.
     *
     * @param  array{date_from:string,date_to:string,status:string|null,sort:string,direction:string,employee_ids:list<string>}  $context
     * @return list<array<string, mixed>>
     */
    private function attendancePageRows(array $context, int $page, int $perPage): array
    {
        $offset = ($page - 1) * $perPage;
        $needed = $offset + $perPage;
        $buffer = [];

        foreach ($this->attendanceChunks($context) as $rows) {
            if ($rows === []) {
                continue;
            }

            $buffer = array_merge($buffer, $rows);

            if (count($buffer) > $needed) {
                $buffer = $this->sortAttendanceRows($buffer, $context['sort'], $context['direction']);
                $buffer = array_slice($buffer, 0, $needed);
            }
        }

        if ($buffer === []) {
            return [];
        }

        $buffer = $this->sortAttendanceRows($buffer, $context['sort'], $context['direction']);

        return array_slice($buffer, $offset, $perPage);
    }

    /**
     * @param  array{total:int,on_time:int,late:int,absent:int,incomplete:int}  $counts
     * @return array{total:int,on_time:int,late:int,absent:int,incomplete:int,period_label:string,timezone:string}
     */
    private function attendanceSummary(array $counts, string $dateFrom, string $dateTo): array
    {
        return [
            'total' => $counts['total'],
            'on_time' => $counts['on_time'],
            'late' => $counts['late'],
            'absent' => $counts['absent'],
            'incomplete' => $counts['incomplete'],
            'period_label' => $this->date($dateFrom).' – '.$this->date($dateTo),
            'timezone' => AttendanceCalendar::timezone(),
        ];
    }

    /**
     * @param  array<int, AttendanceEvent>  $events
     * @return array<string, mixed>
     */
    private function attendanceRawRow(Employee $employee, string $workDate, ?Shift $shift, array $events): array
    {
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

        $range = $shift?->timeRange();

        return [
            'employee' => $employee,
            'employee_name' => (string) $employee->full_name,
            'employee_number' => (string) $employee->employee_number,
            'work_date' => $workDate,
            'shift_name' => $shift instanceof Shift ? (string) $shift->name : '—',
            'scheduled_in' => $range['start'] ?? '—',
            'scheduled_out' => $range['end'] ?? '—',
            'actual_in' => $clockIn instanceof AttendanceEvent ? AttendanceCalendar::toLocal($clockIn->occurred_at)->format('H:i') : '—',
            'actual_out' => $clockOut instanceof AttendanceEvent ? AttendanceCalendar::toLocal($clockOut->occurred_at)->format('H:i') : '—',
            'status' => $status,
            'source' => $source,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sortAttendanceRows(array $rows, string $sort, string $direction): array
    {
        usort($rows, static fn (array $left, array $right): int => self::compareAttendanceValues(
            (string) $left['employee_name'],
            (string) $left['status'],
            (string) $left['work_date'],
            (string) $left['employee']->id,
            (string) $right['employee_name'],
            (string) $right['status'],
            (string) $right['work_date'],
            (string) $right['employee']->id,
            $sort,
            $direction,
        ));

        return $rows;
    }

    /**
     * Single comparator shared by the page merge, chunk sort, CSV k-way merge.
     * Direction applies to the whole tuple; employee id + work_date break ties
     * so the order is stable across chunks/passes.
     */
    private static function compareAttendanceValues(
        string $leftName,
        string $leftStatus,
        string $leftDate,
        string $leftId,
        string $rightName,
        string $rightStatus,
        string $rightDate,
        string $rightId,
        string $sort,
        string $direction,
    ): int {
        $result = match ($sort) {
            'employee_name' => strcasecmp($leftName, $rightName),
            'status' => strcmp($leftStatus, $rightStatus),
            default => strcmp($leftDate, $rightDate),
        };

        if ($result === 0) {
            $result = strcmp($leftName, $rightName);
        }

        if ($result === 0) {
            $result = strcmp($leftId, $rightId);
        }

        if ($result === 0) {
            $result = strcmp($leftDate, $rightDate);
        }

        return $direction === 'desc' ? -$result : $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, LeaveRequest>,
     *     rows: list<array{request: LeaveRequest}>,
     *     summary: array<string, mixed>,
     *     filters: array<string, mixed>,
     *     scope: array{scope:string,label:string,employee_ids:list<string>|null}
     * }
     */
    private function leaveQuery(array $filters, Membership $membership): array
    {
        $source = $this->leaveSourceQuery($filters, $membership);
        $query = $source['query'];
        $shape = $source['filters'];
        $sort = $shape['sort'];
        $direction = $shape['direction'];
        $perPage = $shape['per_page'];
        $page = max(1, (int) ($filters['page'] ?? 1));

        $summaryBase = clone $query;
        $summary = [
            'employees' => (int) (clone $summaryBase)->distinct()->count('employee_id'),
            'requests' => (int) (clone $summaryBase)->count(),
            'days_used' => $this->number((float) (clone $summaryBase)->where('status', LeaveRequest::STATUS_APPROVED)->sum('quantity')),
            'days_pending' => $this->number((float) (clone $summaryBase)
                ->whereIn('status', [LeaveRequest::STATUS_SUBMITTED, LeaveRequest::STATUS_AWAITING])
                ->sum('quantity')),
            'period_label' => 'Tahun '.$shape['year'],
        ];

        if ($sort === 'employee_name') {
            $query->orderBy(
                Employee::query()->select('full_name')->whereColumn('employees.id', 'leave_requests.employee_id'),
                $direction,
            );
        } else {
            $query->orderBy($sort === 'status' ? 'status' : 'start_date', $direction);
        }

        $query->orderByDesc('id');

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $rows = [];
        foreach ($paginator->items() as $request) {
            $rows[] = ['request' => $request];
        }

        return [
            'paginator' => $paginator,
            'rows' => $rows,
            'summary' => $summary,
            'filters' => $shape,
            'scope' => $source['scope'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     query: Builder<LeaveRequest>,
     *     filters: array<string, mixed>,
     *     scope: array{scope:string,label:string,employee_ids:list<string>|null}
     * }
     */
    private function leaveSourceQuery(array $filters, Membership $membership): array
    {
        $year = $this->stringOrNull($filters['year'] ?? null) ?? (string) CarbonImmutable::now(TenantContext::timezone())->year;
        $policyId = $this->stringOrNull($filters['policy_id'] ?? null);
        $status = $this->stringOrNull($filters['status'] ?? null);
        $orgUnitId = $this->stringOrNull($filters['org_unit_id'] ?? null);
        $sort = $this->stringOrNull($filters['sort'] ?? null) ?? 'start_date';
        $direction = $this->stringOrNull($filters['direction'] ?? null) ?? 'desc';
        $perPage = (int) ($filters['per_page'] ?? 25);

        $sort = in_array($sort, self::SORTS_LEAVE, true) ? $sort : 'start_date';
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;

        if (preg_match('/^\d{4}$/', $year) !== 1) {
            $year = (string) CarbonImmutable::now(TenantContext::timezone())->year;
        }

        $scope = $this->scope->forMembership($membership);
        $employeeIds = $this->scope->employeeIdsForFilters($scope['employee_ids'], $orgUnitId);

        $query = LeaveRequest::query()->with(['employee', 'policy']);

        if ($employeeIds === []) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('employee_id', $employeeIds);
        }

        $query->where('start_date', '>=', $year.'-01-01')
            ->where('start_date', '<=', $year.'-12-31');

        if ($policyId !== null) {
            $query->where('leave_policy_id', $policyId);
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        return [
            'query' => $query,
            'filters' => [
                'year' => $year,
                'policy_id' => $policyId,
                'status' => $status,
                'org_unit_id' => $orgUnitId,
                'sort' => $sort,
                'direction' => $direction,
                'per_page' => $perPage,
            ],
            'scope' => $scope,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attendancePresentRow(array $row): array
    {
        $meta = self::ATTENDANCE_STATUS_META[$row['status']] ?? self::ATTENDANCE_STATUS_META['off'];

        return [
            'id' => $row['employee']->id.'|'.$row['work_date'],
            'cells' => [
                'employee' => ['text' => $row['employee_name'], 'meta' => $row['employee_number']],
                'work_date' => ['text' => $this->date($row['work_date'])],
                'shift' => ['text' => $row['shift_name']],
                'scheduled' => ['text' => $row['scheduled_in'] === '—'
                    ? '—'
                    : $row['scheduled_in'].' / '.$row['scheduled_out']],
                'actual' => ['text' => $row['actual_in'] === '—' && $row['actual_out'] === '—'
                    ? '—'
                    : $row['actual_in'].'–'.$row['actual_out']],
                'status' => ['badge' => ['status' => $meta['tone'], 'label' => $meta['label']]],
                'source' => ['text' => self::sourceLabel($row['source'])],
            ],
            'actions' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function leavePresentRow(LeaveRequest $request, bool $includeEmployee): array
    {
        $snapshot = $request->policySnapshot();
        $meta = self::LEAVE_STATUS_META[$request->status] ?? ['tone' => 'neutral', 'label' => ucfirst($request->status)];

        $cells = [];

        if ($includeEmployee) {
            $cells['employee'] = [
                'text' => (string) $request->employee->full_name,
                'meta' => (string) $request->employee->employee_number,
            ];
        }

        $cells['policy'] = [
            'text' => (string) ($snapshot['name'] ?? $request->policy->name),
            'meta' => 'Unit '.(string) ($snapshot['unit'] ?? $request->unit),
        ];
        $cells['period'] = ['text' => $this->periodLabel($request)];
        $cells['quantity'] = [
            'text' => LeaveQuantity::human(LeaveQuantity::toMinor($request->quantity)).' '.$request->unit,
        ];
        $cells['status'] = ['badge' => ['status' => $meta['tone'], 'label' => $meta['label']]];
        $cells['approval'] = ['badge' => $this->approvalBadge($request)];

        return [
            'id' => $request->id,
            'cells' => $cells,
            'actions' => [],
        ];
    }

    /**
     * @return array{status:string,label:string}
     */
    private function approvalBadge(LeaveRequest $request): array
    {
        return match ($request->status) {
            LeaveRequest::STATUS_APPROVED => ['status' => 'success', 'label' => 'Disetujui'],
            LeaveRequest::STATUS_REJECTED => ['status' => 'danger', 'label' => 'Ditolak'],
            LeaveRequest::STATUS_AWAITING, LeaveRequest::STATUS_SUBMITTED => ['status' => 'warning', 'label' => 'Menunggu'],
            LeaveRequest::STATUS_REVERSED => ['status' => 'warning', 'label' => 'Dibalik'],
            LeaveRequest::STATUS_CANCELLED => ['status' => 'neutral', 'label' => 'Dibatalkan'],
            default => ['status' => 'neutral', 'label' => 'Belum dimulai'],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function jobRow(ReportExport $export, bool $canRetry): array
    {
        $meta = self::EXPORT_STATUS_META[$export->status] ?? ['tone' => 'neutral', 'label' => ucfirst($export->status)];

        return [
            'id' => $export->id,
            'type' => 'Export '.strtolower($export->reportLabel()),
            'status' => $export->status,
            'status_label' => $meta['label'],
            'status_tone' => $meta['tone'],
            'correlation_id' => $export->correlation_id,
            'attempts' => $export->attempts,
            'created_at' => $this->dateTime($export->created_at),
            'started_at' => $this->dateTime($export->started_at),
            'finished_at' => $this->dateTime($export->finished_at),
            'can_retry' => $canRetry && $export->isFailed(),
            'progress' => null,
            'retry_url' => route('reports.jobs.retry', $export),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function exportPanel(Membership $membership, string $reportType, array $filters): array
    {
        $hash = ReportFilters::hash($reportType, $filters);

        $export = ReportExport::query()
            ->where('requested_by_membership_id', $membership->id)
            ->where('report_type', $reportType)
            ->where('filters_hash', $hash)
            ->orderByDesc('created_at')
            ->first();

        return [
            'can_request' => TenantContext::can($membership, 'report.export'),
            'format' => ReportExport::FORMAT_CSV,
            'job_status' => $export instanceof ReportExport ? $export->status : null,
            'export_id' => $export instanceof ReportExport ? $export->id : null,
            'expires_at' => $export instanceof ReportExport ? $this->dateTime($export->expires_at) : null,
            'action' => route('reports.exports.store', array_merge(
                ['report' => $reportType],
                $this->exportQuery($reportType, $filters),
            )),
            'note' => 'Export CSV memakai kolom tetap dan menghormati izin field server.',
        ];
    }

    /**
     * Carry the current filters through the frozen export form as query
     * parameters (the form itself only posts report/format).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, string|int>
     */
    private function exportQuery(string $reportType, array $filters): array
    {
        $keys = $reportType === ReportExport::TYPE_LEAVE
            ? ['year', 'policy_id', 'status', 'org_unit_id', 'sort', 'direction', 'per_page']
            : ['date_from', 'date_to', 'org_unit_id', 'status', 'sort', 'direction', 'per_page'];

        $query = [];

        foreach ($keys as $key) {
            $value = $filters[$key] ?? null;

            if ($value !== null && $value !== '') {
                $query[$key] = is_int($value) ? $value : (string) $value;
            }
        }

        return $query;
    }

    /**
     * @return array<string, array<int, array{value:string,label:string}>>
     */
    private function attendanceFilterOptions(): array
    {
        $orgUnits = OrgUnit::query()->orderBy('name')->get()->map(static fn (OrgUnit $unit): array => [
            'value' => $unit->id,
            'label' => (string) $unit->name,
        ])->all();

        $statuses = array_map(static fn (string $status): array => [
            'value' => $status,
            'label' => self::ATTENDANCE_STATUS_META[$status]['label'],
        ], self::STATUSES_ATTENDANCE);

        return ['org_units' => $orgUnits, 'statuses' => $statuses];
    }

    /**
     * @return array<string, array<int, array{value:string,label:string}>>
     */
    private function leaveFilterOptions(): array
    {
        $year = (int) CarbonImmutable::now(TenantContext::timezone())->year;
        $years = [];

        foreach ([$year + 1, $year, $year - 1] as $value) {
            $years[] = ['value' => (string) $value, 'label' => (string) $value];
        }

        $policies = LeavePolicy::query()
            ->notArchived()
            ->orderBy('name')
            ->get()
            ->map(static fn (LeavePolicy $policy): array => [
                'value' => $policy->id,
                'label' => (string) $policy->name,
            ])->all();

        $statuses = array_map(static fn (string $status): array => [
            'value' => $status,
            'label' => self::LEAVE_STATUS_META[$status]['label'],
        ], LeaveRequest::STATUSES);

        $orgUnits = OrgUnit::query()->orderBy('name')->get()->map(static fn (OrgUnit $unit): array => [
            'value' => $unit->id,
            'label' => (string) $unit->name,
        ])->all();

        return ['years' => $years, 'policies' => $policies, 'statuses' => $statuses, 'org_units' => $orgUnits];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function attendanceFilterFields(array $filters): array
    {
        $options = $this->attendanceFilterOptions();

        return [
            ['name' => 'date_from', 'label' => 'Dari tanggal', 'type' => 'date', 'value' => $filters['date_from'], 'required' => true, 'inputAttributes' => ['required' => 'required']],
            ['name' => 'date_to', 'label' => 'Sampai tanggal', 'type' => 'date', 'value' => $filters['date_to'], 'required' => true, 'inputAttributes' => ['required' => 'required']],
            ['name' => 'org_unit_id', 'label' => 'Unit', 'type' => 'select', 'value' => $filters['org_unit_id'], 'placeholder' => 'Semua unit', 'options' => $this->optionMap($options['org_units'])],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'value' => $filters['status'], 'placeholder' => 'Semua status', 'options' => $this->optionMap($options['statuses'])],
            ['name' => 'per_page', 'label' => 'Per halaman', 'type' => 'select', 'value' => (string) $filters['per_page'], 'options' => [25 => '25', 50 => '50', 100 => '100']],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function leaveFilterFields(array $filters): array
    {
        $options = $this->leaveFilterOptions();

        return [
            ['name' => 'year', 'label' => 'Tahun', 'type' => 'select', 'value' => $filters['year'], 'required' => true, 'inputAttributes' => ['required' => 'required'], 'options' => $this->optionMap($options['years'])],
            ['name' => 'policy_id', 'label' => 'Kebijakan', 'type' => 'select', 'value' => $filters['policy_id'], 'placeholder' => 'Semua kebijakan', 'options' => $this->optionMap($options['policies'])],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'value' => $filters['status'], 'placeholder' => 'Semua status', 'options' => $this->optionMap($options['statuses'])],
            ['name' => 'org_unit_id', 'label' => 'Unit', 'type' => 'select', 'value' => $filters['org_unit_id'], 'placeholder' => 'Semua unit', 'options' => $this->optionMap($options['org_units'])],
            ['name' => 'per_page', 'label' => 'Per halaman', 'type' => 'select', 'value' => (string) $filters['per_page'], 'options' => [25 => '25', 50 => '50', 100 => '100']],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{name:string,value:mixed}>
     */
    private function hiddenFilterFields(array $filters): array
    {
        return [
            ['name' => 'sort', 'value' => $filters['sort']],
            ['name' => 'direction', 'value' => $filters['direction']],
            ['name' => 'per_page', 'value' => $filters['per_page']],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attendanceColumns(string $sort, string $direction): array
    {
        $sorted = static fn (string $key): ?string => $key === $sort ? $direction : null;

        return [
            ['key' => 'employee', 'label' => 'Karyawan', 'sortable' => true, 'sort_key' => 'employee_name', 'sorted' => $sorted('employee_name')],
            ['key' => 'work_date', 'label' => 'Tanggal kerja', 'sortable' => true, 'sort_key' => 'work_date', 'sorted' => $sorted('work_date')],
            ['key' => 'shift', 'label' => 'Shift'],
            ['key' => 'scheduled', 'label' => 'Jadwal'],
            ['key' => 'actual', 'label' => 'Aktual'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'sort_key' => 'status', 'sorted' => $sorted('status')],
            ['key' => 'source', 'label' => 'Sumber'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function leaveColumns(bool $includeEmployee, string $sort, string $direction): array
    {
        $columns = [];

        if ($includeEmployee) {
            $columns[] = ['key' => 'employee', 'label' => 'Karyawan', 'sortable' => true, 'sort_key' => 'employee_name', 'sorted' => $sort === 'employee_name' ? $direction : null];
        }

        return array_merge($columns, [
            ['key' => 'policy', 'label' => 'Kebijakan'],
            ['key' => 'period', 'label' => 'Periode', 'sortable' => true, 'sort_key' => 'start_date', 'sorted' => $sort === 'start_date' ? $direction : null],
            ['key' => 'quantity', 'label' => 'Jumlah', 'numeric' => true],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'sort_key' => 'status', 'sorted' => $sort === 'status' ? $direction : null],
            ['key' => 'approval', 'label' => 'Persetujuan'],
        ]);
    }

    /**
     * @return array{title:string,description:string,actionLabel:string|null,actionHref:string|null}
     */
    private function attendanceEmptyState(int $activeFilterCount): array
    {
        if ($activeFilterCount > 0) {
            return [
                'title' => 'Tidak ada hasil',
                'description' => 'Tidak ada absensi yang cocok dengan filter aktif. Ubah atau reset filter.',
                'actionLabel' => 'Reset filter',
                'actionHref' => route('reports.attendance', $this->attendanceDefaultQuery()),
            ];
        }

        return [
            'title' => 'Belum ada data absensi',
            'description' => 'Tidak ada event absensi pada periode ini. Ubah periode atau tunggu event tercatat.',
            'actionLabel' => null,
            'actionHref' => null,
        ];
    }

    /**
     * @return array{title:string,description:string,actionLabel:string|null,actionHref:string|null}
     */
    private function leaveEmptyState(int $activeFilterCount): array
    {
        if ($activeFilterCount > 0) {
            return [
                'title' => 'Tidak ada hasil',
                'description' => 'Tidak ada pengajuan cuti yang cocok dengan filter aktif. Ubah atau reset filter.',
                'actionLabel' => 'Reset filter',
                'actionHref' => route('reports.leave', ['year' => (string) CarbonImmutable::now(TenantContext::timezone())->year]),
            ];
        }

        return [
            'title' => 'Belum ada data cuti',
            'description' => 'Tidak ada pengajuan cuti pada tahun ini. Ubah tahun atau ajukan cuti dari halaman cuti.',
            'actionLabel' => null,
            'actionHref' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $keys
     */
    private function activeFilterCount(array $filters, array $keys): int
    {
        $count = 0;

        foreach ($keys as $key) {
            $value = $filters[$key] ?? null;

            if ($value !== null && $value !== '') {
                $count++;
            }
        }

        return $count;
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
     * @return array<int, array<string, mixed>>
     */
    private function nav(Membership $membership): array
    {
        return app(AppNavigation::class)->for($membership);
    }

    /**
     * @return array<string, list<string>|string|null>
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

    private function unreadNotifications(Membership $membership): int
    {
        $membershipMorph = (new Membership)->getMorphClass();

        return Notification::query()
            ->where('notifiable_type', $membershipMorph)
            ->where('notifiable_id', $membership->id)
            ->whereNull('read_at')
            ->count();
    }

    /**
     * @return array{date_from:string,date_to:string}
     */
    private function attendanceDefaultQuery(): array
    {
        $today = CarbonImmutable::now(TenantContext::timezone());

        return [
            'date_from' => $today->startOfMonth()->toDateString(),
            'date_to' => $today->endOfMonth()->toDateString(),
        ];
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return strtoupper(substr($parts[0] ?? 'A', 0, 1).substr($parts[1] ?? '', 0, 1));
    }

    private function date(string $value): string
    {
        return CarbonImmutable::parse($value)->format('d-m-Y');
    }

    private function dateTime(?object $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->setTimezone(TenantContext::timezone())->format('d-m-Y H:i');
        }

        return null;
    }

    private function periodLabel(LeaveRequest $request): string
    {
        $start = $request->start_date->format('d-m-Y');
        $end = $request->end_date->format('d-m-Y');

        return $start === $end ? $start : $start.'–'.$end;
    }

    private function number(float $value): int|float
    {
        return fmod($value, 1.0) === 0.0 ? (int) $value : round($value, 2);
    }

    private static function sourceLabel(string $source): string
    {
        return match ($source) {
            AttendanceEvent::SOURCE_WEB => 'Web clock',
            AttendanceEvent::SOURCE_MANUAL => 'Manual HR',
            AttendanceEvent::SOURCE_IMPORT => 'Impor CSV',
            AttendanceEvent::SOURCE_CORRECTION => 'Koreksi',
            default => $source,
        };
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
