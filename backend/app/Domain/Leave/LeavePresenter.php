<?php

namespace App\Domain\Leave;

use App\Domain\Approval\ApprovalPresenter;
use App\Models\ApprovalInstance;
use App\Models\Delegation;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\LeaveLedger;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Support\Navigation\AppNavigation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

/**
 * Contract-shaped view data for T14 leave screens (contract §2).
 *
 * All balances, scopes and status calculations happen here on the server;
 * Blade only renders the supplied arrays. No salary/payroll data is produced,
 * and a list row never exposes the free-text reason.
 */
final class LeavePresenter
{
    public const SORTS = ['start_date', 'status', 'submitted_at'];

    public const DIRECTIONS = ['asc', 'desc'];

    public const PER_PAGE = [25, 50, 100];

    public const STATUSES = LeaveRequest::STATUSES;

    public const SCOPES = ['mine', 'team', 'all'];

    private const STATUS_META = [
        'draft' => ['tone' => 'neutral', 'label' => 'Draf'],
        'submitted' => ['tone' => 'warning', 'label' => 'Terkirim'],
        'awaiting_approval' => ['tone' => 'warning', 'label' => 'Menunggu persetujuan'],
        'approved' => ['tone' => 'success', 'label' => 'Disetujui'],
        'rejected' => ['tone' => 'danger', 'label' => 'Ditolak'],
        'cancelled' => ['tone' => 'neutral', 'label' => 'Dibatalkan'],
        'reversed' => ['tone' => 'warning', 'label' => 'Dibalik'],
    ];

    public function __construct(
        private readonly LeaveBalanceService $balances,
        private readonly LeavePolicyCatalog $policies,
        private readonly LeaveAttachmentService $attachments,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function index(array $filters, Membership $membership): array
    {
        $scope = $this->normalizeScope($filters['scope'] ?? null, $membership);
        $status = $this->stringOrNull($filters['status'] ?? null);
        $year = $this->stringOrNull($filters['year'] ?? null);
        $policyId = $this->stringOrNull($filters['policy_id'] ?? null);
        $q = $this->stringOrNull($filters['q'] ?? null);
        $sort = $this->stringOrNull($filters['sort'] ?? null) ?? 'start_date';
        $direction = strtolower($this->stringOrNull($filters['direction'] ?? null) ?? 'desc');
        $perPage = (int) ($filters['per_page'] ?? 25);
        $page = max(1, (int) ($filters['page'] ?? 1));

        $sort = in_array($sort, self::SORTS, true) ? $sort : 'start_date';
        $direction = in_array($direction, self::DIRECTIONS, true) ? $direction : 'desc';
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;

        $query = LeaveRequest::query()
            ->with(['employee', 'policy'])
            ->withCount('attachments');

        $this->applyScope($query, $scope, $membership);

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($year !== null && preg_match('/^\d{4}$/', $year) === 1) {
            $query->where('start_date', '>=', $year.'-01-01')
                ->where('start_date', '<=', $year.'-12-31');
        }

        if ($policyId !== null) {
            $query->where('leave_policy_id', $policyId);
        }

        if ($q !== null && $q !== '') {
            $escaped = addcslashes($q, '\\%_');
            $like = '%'.$escaped.'%';

            $query->where(static function (Builder $inner) use ($like): void {
                $inner->whereHas('employee', static function (Builder $employee) use ($like): void {
                    $employee->where('full_name', 'like', $like)
                        ->orWhere('employee_number', 'like', $like);
                })->orWhereHas('policy', static function (Builder $policy) use ($like): void {
                    $policy->where('name', 'like', $like);
                });
            });
        }

        $column = $sort === 'status' ? 'status' : ($sort === 'submitted_at' ? 'submitted_at' : 'start_date');
        $query->orderBy($column, $direction)->orderByDesc('id');

        /** @var LengthAwarePaginator<int, LeaveRequest> $paginator */
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $includeEmployeeColumn = $scope !== 'mine';

        $rows = array_map(
            fn (LeaveRequest $request): array => $this->row($request, $includeEmployeeColumn),
            $paginator->items(),
        );

        $activeFilterCount = 0;
        foreach ([$q, $status, $year, $policyId] as $value) {
            if ($value !== null && $value !== '') {
                $activeFilterCount++;
            }
        }

        if ($scope !== $this->defaultScope($membership)) {
            $activeFilterCount++;
        }

        $filterOptions = $this->filterOptions($membership);
        $filterShape = [
            'q' => $q,
            'status' => $status,
            'year' => $year,
            'policy_id' => $policyId,
            'scope' => $scope,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];

        $emptyState = $this->emptyState($activeFilterCount);

        return [
            'balances' => $this->balances->balancesFor($membership->employee_id),
            'table' => [
                'columns' => $this->columns($includeEmployeeColumn, $sort, $direction),
                'rows' => $rows,
                'pagination' => $paginator->total() > 0 ? [
                    'page' => $paginator->currentPage(),
                    'pages' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                ] : null,
                'loading' => false,
                'error' => null,
                'empty' => $paginator->total() === 0 ? $emptyState : null,
            ],
            'emptyState' => $emptyState,
            'filters' => $filterShape,
            'filterFields' => $this->filterFields($filterShape, $filterOptions),
            'hiddenFilterFields' => [
                ['name' => 'sort', 'value' => $sort],
                ['name' => 'direction', 'value' => $direction],
            ],
            'filterOptions' => $filterOptions,
            'sort' => ['key' => $sort, 'direction' => $direction, 'allowed' => self::SORTS],
            'scope' => $scope,
            'activeFilterCount' => $activeFilterCount,
            'can' => [
                'create' => TenantContext::can($membership, 'leave.request')
                    && (TenantContext::can($membership, 'leave.manage') || $membership->employee_id !== null),
                'view_team' => $this->canViewTeam($membership),
            ],
            'filterAction' => url('/time-off'),
            'createHref' => route('leave.create'),
            'resetHref' => url('/time-off'),
            'timezone' => TenantContext::timezone(),
            'denied' => false,
            'pageError' => null,
        ];
    }

    /**
     * @param  array<int, array{label:string,href:string|null}>  $breadcrumbs
     * @return array<string, mixed>
     */
    public function shell(
        Request $request,
        Membership $membership,
        string $title,
        string $active,
        array $breadcrumbs,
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
        $userName = $user !== null ? (string) $user->name : 'Pengguna';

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
            'breadcrumbs' => $breadcrumbs,
            'flash' => $this->flash($request),
            'pageError' => null,
            'stale' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createForm(Membership $membership, ?LeaveRequest $editing = null, ?string $selectedEmployeeId = null): array
    {
        $employee = $this->targetEmployee($membership, $editing, $selectedEmployeeId);
        $manage = TenantContext::can($membership, 'leave.manage');

        $policies = $this->policies->activePolicies(TenantContext::today());

        if ($editing instanceof LeaveRequest) {
            $editingPolicy = $editing->policy;

            if (! $policies->contains(static fn (LeavePolicy $policy): bool => $policy->id === $editingPolicy->id)) {
                $policies = $policies->prepend($editingPolicy);
            }
        }

        $employees = [];
        if ($manage) {
            $employees = Employee::query()
                ->where('status', 'active')
                ->orderBy('full_name')
                ->get()
                ->map(static fn (Employee $row): array => [
                    'id' => $row->id,
                    'name' => $row->full_name,
                    'employee_number' => $row->employee_number,
                    'label' => $row->full_name.' · '.$row->employee_number,
                ])
                ->values()
                ->all();
        } elseif ($employee instanceof Employee) {
            $employees = [[
                'id' => $employee->id,
                'name' => $employee->full_name,
                'employee_number' => $employee->employee_number,
                'label' => $employee->full_name.' · '.$employee->employee_number,
            ]];
        }

        $canDraft = $employee instanceof Employee;

        return [
            'balances' => $employee instanceof Employee
                ? $this->balances->balancesFor($employee->id)
                : [],
            'policies' => $policies->map(static fn (LeavePolicy $policy): array => [
                'id' => $policy->id,
                'label' => $policy->name,
                'name' => $policy->name,
                'unit' => $policy->unit,
                'balance_type' => $policy->balance_type,
                'allow_negative' => (bool) $policy->allow_negative,
                'allow_half_day' => (bool) $policy->allow_half_day,
                'allow_hour' => (bool) $policy->allow_hour,
                'effective' => true,
            ])->values()->all(),
            'employees' => $employees,
            'employee' => $employee instanceof Employee ? [
                'id' => $employee->id,
                'name' => $employee->full_name,
                'employee_number' => $employee->employee_number,
            ] : [],
            'form' => [
                'action_store' => route('leave.store'),
                'action_update' => $editing instanceof LeaveRequest ? route('leave.update', $editing) : route('leave.store'),
                'action_submit' => $editing instanceof LeaveRequest ? route('leave.submit', $editing) : null,
                'idempotency_key' => (string) Str::uuid(),
                'max_reason' => 200,
                'max_files' => 5,
                'max_file_size' => '10 MB',
                'accept' => '.jpg,.jpeg,.png,.pdf,.csv,.xlsx',
            ],
            'attachments' => $editing instanceof LeaveRequest
                ? $this->attachments->listFor($editing)
                    ->map(fn ($file): array => $this->attachments->metadata($file, true))
                    ->values()
                    ->all()
                : [],
            'version' => $editing?->version,
            'approvalDelegation' => $employee instanceof Employee ? $this->approvalDelegation($employee) : null,
            'errors' => $this->formErrors(),
            'old' => $this->oldInput(),
            'can' => [
                'draft' => $canDraft,
                'submit' => $editing instanceof LeaveRequest && $editing->isDraft(),
                'edit' => $editing instanceof LeaveRequest && $editing->isDraft(),
            ],
            'notice' => null,
            'backHref' => route('leave.index'),
            'denied' => false,
            'pageError' => null,
            'loading' => false,
            'title' => $editing instanceof LeaveRequest ? 'Edit draft cuti' : 'Ajukan cuti',
            'breadcrumbs' => [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Cuti & izin', 'href' => route('leave.index')],
                ['label' => $editing instanceof LeaveRequest ? 'Edit draft' : 'Ajukan cuti', 'href' => null],
            ],
        ];
    }

    /**
     * @param  array<string, bool>  $can
     * @return array<string, mixed>
     */
    public function detail(LeaveRequest $request, Membership $membership, array $can): array
    {
        $policy = $request->policy;
        $snapshot = $request->policySnapshot();
        $instance = $request->approvalInstance();
        $timeline = [];

        if ($instance instanceof ApprovalInstance) {
            $timeline = app(ApprovalPresenter::class)
                ->detail($instance, $membership, ['act' => false, 'cancel' => false, 'view_subject' => true])['timeline'] ?? [];
        }

        $files = $this->attachments->listFor($request);
        $canDownload = (bool) ($can['download_attachment'] ?? false);

        $reversal = LeaveLedger::query()
            ->where('leave_request_id', $request->id)
            ->where('source_type', LeaveLedger::SOURCE_REVERSAL)
            ->orderByDesc('created_at')
            ->first();

        $requestShape = $this->requestShape($request);

        if (! (bool) ($can['view_reason'] ?? false)) {
            // Direct-report managers who are not the resolved approver/delegate
            // only get the metadata, never the free-text leave/sick reason.
            $requestShape['reason'] = null;
        }

        return [
            'request' => $requestShape,
            'policy' => $this->balances->policyShape($policy),
            'balance' => $this->balances->forRequest($request),
            'timeline' => $timeline,
            'attachments' => $files
                ->map(fn ($file): array => $this->attachments->metadata($file, $canDownload))
                ->values()
                ->all(),
            'can' => $can,
            'reversal' => $reversal instanceof LeaveLedger ? [
                'ledger_id' => $reversal->id,
                'delta' => LeaveQuantity::human(LeaveQuantity::toMinor($reversal->delta)),
                'balance_after' => LeaveQuantity::human(LeaveQuantity::toMinor($reversal->balance_after)),
                'created_at' => $reversal->created_at->format('d-m-Y H:i'),
            ] : null,
            'form' => [
                'cancel_action' => route('leave.cancel', $request),
                'action_submit' => route('leave.submit', $request),
                'edit_action' => route('leave.edit', $request),
                'expected_version' => (int) $request->version,
                'idempotency_key' => (string) Str::uuid(),
                'reason_max' => 200,
            ],
            'errors' => $this->formErrors(),
            'old' => $this->oldInput(),
            'notice' => null,
            'stale' => null,
            'pageError' => null,
            'loading' => false,
            'denied' => false,
            'title' => 'Detail pengajuan cuti',
            'breadcrumbs' => [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Cuti & izin', 'href' => route('leave.index')],
                ['label' => 'Detail pengajuan', 'href' => null],
            ],
            'backHref' => route('leave.index'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function requestShape(LeaveRequest $request): array
    {
        $snapshot = $request->policySnapshot();

        return [
            'id' => $request->id,
            'employee' => [
                'id' => $request->employee_id,
                'name' => $request->employee->full_name,
                'employee_number' => $request->employee->employee_number,
            ],
            'policy_id' => $request->leave_policy_id,
            'policy_name' => (string) ($snapshot['name'] ?? $request->policy->name),
            'start_date' => $request->startDate(),
            'end_date' => $request->endDate(),
            'duration_type' => $request->duration_type,
            'half_day_period' => $request->half_day_period,
            'start_time' => $request->start_time,
            'end_time' => $request->end_time,
            'quantity' => LeaveQuantity::human(LeaveQuantity::toMinor($request->quantity)),
            'unit' => $request->unit,
            'request_type' => $request->request_type,
            'reason' => $request->reason,
            'status' => $request->status,
            'version' => (int) $request->version,
            'submitted_at' => $this->dateTime($request->submitted_at),
            'decided_at' => $this->dateTime($request->decided_at),
            'cancelled_at' => $this->dateTime($request->cancelled_at),
            'cancellation_reason' => $request->cancellation_reason,
            'created_at' => $this->dateTime($request->created_at),
            'updated_at' => $this->dateTime($request->updated_at),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function filterFields(array $filters, array $options): array
    {
        return [
            [
                'name' => 'q',
                'label' => 'Cari',
                'type' => 'search',
                'value' => $filters['q'],
                'placeholder' => 'Nama karyawan, nomor, atau kebijakan',
                'debounce' => 300,
            ],
            [
                'name' => 'status',
                'label' => 'Status',
                'type' => 'select',
                'value' => $filters['status'],
                'placeholder' => 'Semua status',
                'options' => $this->options($options['statuses']),
            ],
            [
                'name' => 'year',
                'label' => 'Tahun',
                'type' => 'select',
                'value' => $filters['year'],
                'placeholder' => 'Semua tahun',
                'options' => $this->options($options['years']),
            ],
            [
                'name' => 'policy_id',
                'label' => 'Kebijakan',
                'type' => 'select',
                'value' => $filters['policy_id'],
                'placeholder' => 'Semua kebijakan',
                'options' => $this->options($options['policies']),
            ],
            [
                'name' => 'scope',
                'label' => 'Cakupan',
                'type' => 'select',
                'value' => $filters['scope'],
                'options' => $this->options($options['scopes']),
            ],
            [
                'name' => 'per_page',
                'label' => 'Per halaman',
                'type' => 'select',
                'value' => (string) $filters['per_page'],
                'options' => ['25' => '25', '50' => '50', '100' => '100'],
            ],
        ];
    }

    /**
     * @return array{statuses: array<int, array{value:string,label:string}>, years: array<int, array{value:string,label:string}>, policies: array<int, array{value:string,label:string}>, scopes: array<int, array{value:string,label:string}>}
     */
    private function filterOptions(Membership $membership): array
    {
        $year = (int) Carbon::parse(TenantContext::today())->format('Y');
        $years = [];

        foreach ([$year + 1, $year, $year - 1] as $value) {
            $years[] = ['value' => (string) $value, 'label' => (string) $value];
        }

        return [
            'statuses' => array_map(
                static fn (string $status): array => ['value' => $status, 'label' => self::STATUS_META[$status]['label']],
                self::STATUSES,
            ),
            'years' => $years,
            'policies' => array_map(
                static fn (array $policy): array => ['value' => $policy['id'], 'label' => $policy['label']],
                $this->policies->options(TenantContext::today()),
            ),
            'scopes' => $this->scopeOptions($membership),
        ];
    }

    /**
     * @return list<array{value:string,label:string}>
     */
    private function scopeOptions(Membership $membership): array
    {
        if (TenantContext::can($membership, 'leave.manage')) {
            return [
                ['value' => 'all', 'label' => 'Semua tenant'],
                ['value' => 'team', 'label' => 'Tim saya'],
                ['value' => 'mine', 'label' => 'Saya'],
            ];
        }

        if ($this->canViewTeam($membership)) {
            return [
                ['value' => 'team', 'label' => 'Tim saya'],
                ['value' => 'mine', 'label' => 'Saya'],
            ];
        }

        return [['value' => 'mine', 'label' => 'Saya']];
    }

    private function canViewTeam(Membership $membership): bool
    {
        return TenantContext::can($membership, 'leave.manage')
            || (TenantContext::can($membership, 'leave.approve') && $membership->employee_id !== null);
    }

    private function defaultScope(Membership $membership): string
    {
        if (TenantContext::can($membership, 'leave.manage')) {
            return 'all';
        }

        return $this->canViewTeam($membership) ? 'team' : 'mine';
    }

    private function normalizeScope(mixed $scope, Membership $membership): string
    {
        $value = is_string($scope) && in_array($scope, self::SCOPES, true)
            ? $scope
            : $this->defaultScope($membership);

        if (TenantContext::can($membership, 'leave.manage')) {
            return $value;
        }

        if ($value === 'all') {
            return 'mine';
        }

        if ($value === 'team' && ! $this->canViewTeam($membership)) {
            return 'mine';
        }

        return $value;
    }

    /**
     * @param  Builder<LeaveRequest>  $query
     */
    private function applyScope(Builder $query, string $scope, Membership $membership): void
    {
        if ($scope === 'all') {
            return;
        }

        if ($scope === 'team') {
            $ids = $this->teamEmployeeIds($membership);

            if ($ids === []) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->whereIn('employee_id', $ids);

            return;
        }

        if ($membership->employee_id === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('employee_id', $membership->employee_id);
    }

    /**
     * @return list<string>
     */
    private function teamEmployeeIds(Membership $membership): array
    {
        $self = $membership->employee_id;
        $ids = $self !== null ? [$self] : [];

        if ($self === null) {
            return $ids;
        }

        $today = TenantContext::today();

        $direct = EmploymentAssignment::query()
            ->where('manager_employee_id', $self)
            ->where('effective_from', '<=', $today)
            ->where(static function (Builder $inner) use ($today): void {
                $inner->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
            })
            ->pluck('employee_id')
            ->filter(static fn (mixed $id): bool => is_string($id) && $id !== '')
            ->values()
            ->all();

        return array_values(array_unique(array_merge($ids, $direct)));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(LeaveRequest $request, bool $includeEmployee): array
    {
        $meta = self::STATUS_META[$request->status] ?? ['tone' => 'neutral', 'label' => ucfirst($request->status)];
        $snapshot = $request->policySnapshot();
        $duration = match ($request->duration_type) {
            LeaveRequest::DURATION_HALF_DAY => 'Setengah hari',
            LeaveRequest::DURATION_HOUR => 'Per jam',
            default => 'Sehari penuh',
        };

        if ($request->half_day_period !== null) {
            $duration .= ' · '.$request->half_day_period;
        }

        $cells = [];

        if ($includeEmployee) {
            $cells['employee'] = [
                'text' => $request->employee->full_name,
                'meta' => $request->employee->employee_number,
            ];
        }

        $cells['policy'] = [
            'text' => (string) ($snapshot['name'] ?? $request->policy->name),
            'meta' => 'Unit '.(string) ($snapshot['unit'] ?? $request->unit),
        ];
        $cells['period'] = ['text' => $this->periodLabel($request)];
        $cells['duration'] = [
            'text' => $duration,
            'meta' => LeaveQuantity::human(LeaveQuantity::toMinor($request->quantity)).' '.$request->unit,
        ];
        $cells['status'] = ['badge' => ['status' => $meta['tone'], 'label' => $meta['label']]];
        $cells['submitted'] = ['text' => $this->dateTime($request->submitted_at) ?? '—'];
        $cells['attachments'] = ['text' => (string) ((int) ($request->attachments_count ?? 0)).' file'];
        $cells['approval'] = ['badge' => $this->approvalBadge($request)];

        return [
            'id' => $request->id,
            'cells' => $cells,
            'actions' => [[
                'label' => 'Lihat',
                'href' => route('leave.show', $request),
                'icon' => 'chevron-right',
                'srSuffix' => (string) ($snapshot['name'] ?? 'pengajuan cuti'),
            ]],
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
     * @return array<int, array<string, mixed>>
     */
    private function columns(bool $includeEmployee, string $sort, string $direction): array
    {
        $columns = [];

        if ($includeEmployee) {
            $columns[] = ['key' => 'employee', 'label' => 'Karyawan', 'sortable' => false];
        }

        return array_merge($columns, [
            ['key' => 'policy', 'label' => 'Kebijakan', 'sortable' => false],
            ['key' => 'period', 'label' => 'Periode', 'sortable' => true, 'sort_key' => 'start_date', 'sorted' => $sort === 'start_date' ? $direction : null],
            ['key' => 'duration', 'label' => 'Durasi', 'sortable' => false],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'sort_key' => 'status', 'sorted' => $sort === 'status' ? $direction : null],
            ['key' => 'submitted', 'label' => 'Dikirim', 'sortable' => true, 'sort_key' => 'submitted_at', 'sorted' => $sort === 'submitted_at' ? $direction : null],
            ['key' => 'attachments', 'label' => 'Lampiran', 'numeric' => true],
            ['key' => 'approval', 'label' => 'Approval'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyState(int $activeFilterCount): array
    {
        if ($activeFilterCount > 0) {
            return [
                'title' => 'Tidak ada hasil',
                'description' => 'Tidak ada pengajuan yang cocok dengan filter aktif. Ubah kata kunci atau reset filter.',
                'actionLabel' => 'Reset filter',
                'actionHref' => url('/time-off'),
            ];
        }

        return [
            'title' => 'Belum ada pengajuan cuti',
            'description' => 'Belum ada pengajuan pada tenant ini. Ajukan cuti pertama atau periksa saldo cuti Anda.',
            'actionLabel' => 'Ajukan cuti',
            'actionHref' => route('leave.create'),
        ];
    }

    private function targetEmployee(
        Membership $membership,
        ?LeaveRequest $editing,
        ?string $selectedEmployeeId,
    ): ?Employee {
        if ($editing instanceof LeaveRequest) {
            return Employee::query()->whereKey($editing->employee_id)->first();
        }

        if (TenantContext::can($membership, 'leave.manage') && $selectedEmployeeId !== null) {
            return Employee::query()->whereKey($selectedEmployeeId)->first();
        }

        if (TenantContext::can($membership, 'leave.manage')) {
            return Employee::query()->where('status', 'active')->orderBy('full_name')->first();
        }

        if ($membership->employee_id !== null) {
            return Employee::query()->whereKey($membership->employee_id)->first();
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function approvalDelegation(Employee $employee): ?array
    {
        $today = TenantContext::today();

        $managerEmployeeId = EmploymentAssignment::query()
            ->where('employee_id', $employee->id)
            ->where('effective_from', '<=', $today)
            ->where(static function (Builder $inner) use ($today): void {
                $inner->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
            })
            ->whereNotNull('manager_employee_id')
            ->orderByDesc('effective_from')
            ->value('manager_employee_id');

        if (! is_string($managerEmployeeId) || $managerEmployeeId === '') {
            return null;
        }

        $manager = Membership::query()
            ->forTenant((string) $employee->tenant_id)
            ->where('employee_id', $managerEmployeeId)
            ->where('status', 'active')
            ->first();

        if (! $manager instanceof Membership) {
            return null;
        }

        $delegation = Delegation::query()
            ->forTenant((string) $employee->tenant_id)
            ->where('delegator_membership_id', $manager->id)
            ->where('feature', 'leave')
            ->activeWindow()
            ->orderByDesc('starts_at')
            ->first();

        if (! $delegation instanceof Delegation) {
            return null;
        }

        $delegate = Membership::query()
            ->forTenant((string) $employee->tenant_id)
            ->with('user')
            ->whereKey($delegation->delegate_membership_id)
            ->first();

        $delegateName = data_get($delegate, 'user.name');

        return [
            'name' => is_string($delegateName) ? $delegateName : '—',
            'period' => $delegation->starts_at->format('d-m-Y').'–'.$delegation->ends_at->format('d-m-Y'),
            'note' => 'Approver Anda sedang didelegasikan. Info ini hanya untuk membaca; pemohon tidak memilih approver.',
        ];
    }

    /**
     * @param  array<int, array{value:string,label:string}>  $options
     * @return array<string, string>
     */
    private function options(array $options): array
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
     * @return array{status:array<int,string>,error:?string,warning:?string}
     */
    private function flash(Request $request): array
    {
        $status = $request->session()->get('status');
        $statuses = [];

        if (is_array($status)) {
            $statuses = array_values(array_map(static fn (mixed $message): string => (string) $message, $status));
        } elseif (is_string($status) && $status !== '') {
            $statuses = [$status];
        }

        $error = $request->session()->get('error');
        $warning = $request->session()->get('warning');

        return [
            'status' => $statuses,
            'error' => is_string($error) && $error !== '' ? $error : null,
            'warning' => is_string($warning) && $warning !== '' ? $warning : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formErrors(): array
    {
        $bag = session('errors');

        if ($bag instanceof ViewErrorBag) {
            return $bag->getBag('default')->getMessages();
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function oldInput(): array
    {
        $old = request()->old();

        return is_array($old) ? $old : [];
    }

    private function periodLabel(LeaveRequest $request): string
    {
        $start = $request->startDate();
        $end = $request->endDate();

        if ($start === null || $end === null) {
            return '—';
        }

        $startLabel = Carbon::parse($start)->format('d-m-Y');
        $endLabel = Carbon::parse($end)->format('d-m-Y');

        return $startLabel === $endLabel ? $startLabel : $startLabel.'–'.$endLabel;
    }

    private function dateTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        try {
            $date = $value instanceof Carbon ? $value : Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }

        return $date->setTimezone(TenantContext::timezone())->format('d-m-Y H:i');
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return strtoupper(substr($parts[0] ?? 'A', 0, 1).substr($parts[1] ?? '', 0, 1));
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
