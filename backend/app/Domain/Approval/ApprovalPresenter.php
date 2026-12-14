<?php

namespace App\Domain\Approval;

use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;
use App\Models\Delegation;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Support\Navigation\AppNavigation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

/**
 * Builds contract-shaped arrays for the T12 Blade screens.
 *
 * Views never query the database. All masking happens here or in the subject
 * handler: no decision reason from medical/private data, no NIK/NPWP, no
 * attachment content, no payroll fields.
 */
final class ApprovalPresenter
{
    public const SORTS = ['submitted_at', 'status'];

    public const DIRECTIONS = ['asc', 'desc'];

    public const PER_PAGE = [25, 50, 100];

    public const STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    /** @var array<string, array{membership_id:?string,name:string,employee_number:?string}> */
    private array $memberCache = [];

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function index(Request $request, Membership $membership, array $filters): array
    {
        $this->memberCache = [];
        $query = $this->assignedQuery($membership);

        $statusParam = $this->stringOrNull($filters['status'] ?? null);
        $status = $statusParam ?? 'pending';

        if ($status !== 'all' && in_array($status, self::STATUSES, true)) {
            $query->where('status', $status);
        }

        $featureParam = $this->stringOrNull($filters['feature'] ?? null);
        $feature = $featureParam ?? 'all';

        if ($feature === 'leave') {
            $query->where('approvable_type', 'leave_request');
        } elseif ($feature === 'attendance_correction') {
            $query->where('approvable_type', 'attendance_correction');
        }

        $q = $this->stringOrNull($filters['q'] ?? null);
        if ($q !== null && $q !== '') {
            $escaped = addcslashes($q, '\\%_');
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $inner) use ($like): void {
                $inner->where('approvable_id', 'like', $like)
                    ->orWhere('approvable_type', 'like', $like);
            });
        }

        $sort = $this->stringOrNull($filters['sort'] ?? null) ?? 'submitted_at';
        $direction = strtolower($this->stringOrNull($filters['direction'] ?? null) ?? 'desc');
        if (! in_array($sort, self::SORTS, true)) {
            $sort = 'submitted_at';
        }
        if (! in_array($direction, self::DIRECTIONS, true)) {
            $direction = 'desc';
        }

        // Subject period lives in the T13/T14 tables; T12 only sorts its own
        // snapshot timestamp so the list stays server-side and bounded.
        $column = $sort === 'status' ? 'status' : 'created_at';
        $query->orderBy($column, $direction)->orderByDesc('id');

        $perPage = (int) ($filters['per_page'] ?? 25);
        if (! in_array($perPage, self::PER_PAGE, true)) {
            $perPage = 25;
        }

        $page = max(1, (int) ($filters['page'] ?? 1));

        /** @var LengthAwarePaginator<int, ApprovalInstance> $paginator */
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $instances = $paginator->items();
        $memberIds = [];
        $requesterIds = [];

        foreach ($instances as $instance) {
            $requesterId = $instance->requesterMembershipId();
            $requesterIds[$instance->id] = $requesterId;
            $memberIds[] = $instance->resolved_approver_membership_id;
            $memberIds[] = $requesterId;
        }

        $this->preloadMembers($memberIds);
        $delegationMap = $this->delegationMapFor($membership, $instances);

        $rows = array_map(
            fn (ApprovalInstance $instance): array => $this->row(
                $instance,
                $membership,
                $delegationMap[$this->delegationKey($instance)] ?? null,
                $requesterIds[$instance->id] ?? null,
            ),
            $instances,
        );

        $activeFilterCount = 0;
        foreach ([$q, $statusParam, $featureParam] as $value) {
            if ($value !== null && $value !== '' && $value !== 'all') {
                $activeFilterCount++;
            }
        }

        $filterOptions = $this->filterOptions();
        $filtersShape = [
            'status' => $status,
            'feature' => $feature,
            'q' => $q,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];

        return [
            'table' => [
                'columns' => $this->columns($sort, $direction),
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
                'empty' => $this->emptyState($activeFilterCount),
            ],
            'filters' => $filtersShape,
            'filterFields' => $this->filterFields($filtersShape, $filterOptions),
            'hiddenFilterFields' => [
                ['name' => 'sort', 'value' => $sort],
                ['name' => 'direction', 'value' => $direction],
                ['name' => 'per_page', 'value' => (string) $perPage],
            ],
            'filterOptions' => $filterOptions,
            'sort' => [
                'key' => $sort,
                'direction' => $direction,
                'allowed' => self::SORTS,
            ],
            'activeFilterCount' => $activeFilterCount,
            'can' => ['view_assigned' => true],
            'listAction' => url('/approvals'),
        ];
    }

    /**
     * @param  array{act:bool,cancel:bool,view_subject:bool}  $can
     * @param  array<string, mixed>|null  $pageError
     * @param  array<string, mixed>|null  $stale
     * @return array<string, mixed>
     */
    public function detail(ApprovalInstance $instance, Membership $actor, array $can, ?array $pageError = null, ?array $stale = null): array
    {
        $this->memberCache = [];
        $subject = $this->subject($instance);
        $decision = $this->decision($instance);
        $requesterId = $instance->requesterMembershipId();
        $resolvedId = $instance->resolved_approver_membership_id;
        $this->preloadMembers([$requesterId, $resolvedId]);
        $requester = $this->member($requesterId);
        $resolved = $this->member($resolvedId);

        $approval = [
            'id' => $instance->id,
            'feature' => $instance->feature(),
            'status' => $instance->status,
            'approvable_type' => $instance->approvable_type,
            'approvable_id' => $instance->approvable_id,
            'approval_rule_version' => (int) $instance->approval_rule_version,
            'step_sequence' => (int) $instance->step_sequence,
            'resolved_approver' => $resolved,
            'resolved_from' => $instance->resolved_from,
            'requester' => $requester,
            'submitted_at' => $this->dateTime($instance->created_at),
            'decided_at' => $this->dateTime($decision?->decided_at),
            'decision_reason' => $decision?->reason,
            'version' => (int) $instance->version,
            'is_self_approval' => $requesterId !== null && $requesterId === $resolvedId,
        ];

        $subjectShape = is_array($subject) ? $subject : $this->fallbackSubject($instance);
        if (! $can['view_subject']) {
            $subjectShape['detail_url'] = null;
        }

        $form = [
            'expected_version' => (int) $instance->version,
            'idempotency_key' => (string) Str::uuid(),
            'approve_idempotency_key' => (string) Str::uuid(),
            'reject_idempotency_key' => (string) Str::uuid(),
            'cancel_idempotency_key' => (string) Str::uuid(),
            'approve_action' => url('/approvals/'.$instance->id.'/approve'),
            'reject_action' => url('/approvals/'.$instance->id.'/reject'),
            'cancel_action' => url('/approvals/'.$instance->id.'/cancel'),
            'reason_max' => 200,
        ];

        return [
            'approval' => $approval,
            'subject' => $subjectShape,
            'timeline' => $this->timeline($instance, $decision),
            'can' => $can,
            'form' => $form,
            'delegation' => $this->delegation($instance, $actor),
            'errors' => $this->formErrors(),
            'old' => $this->oldInput(),
            'stale' => $stale,
            'pageError' => $pageError,
            'loading' => false,
            'breadcrumbs' => [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Approval', 'href' => url('/approvals')],
                ['label' => 'Detail', 'href' => null],
            ],
            'listUrl' => url('/approvals'),
        ];
    }

    /**
     * @param  array<int, array{label:string,href:string|null}>  $breadcrumbs
     * @param  array<string, mixed>|null  $pageError
     * @return array<string, mixed>
     */
    public function shell(
        Request $request,
        Membership $membership,
        string $title,
        string $active,
        array $breadcrumbs,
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
            'pageError' => $pageError,
            'stale' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function row(
        ApprovalInstance $instance,
        Membership $actor,
        ?Delegation $delegation = null,
        ?string $requesterId = null,
    ): array {
        $subject = $this->subject($instance);
        $requester = $this->member($requesterId ?? $instance->requesterMembershipId());
        $delegationShape = $this->delegation($instance, $actor, $delegation);

        $subjectText = is_array($subject)
            ? (string) ($subject['label'] ?? $this->subjectLabel($instance))
            : $this->subjectLabel($instance);

        $period = is_array($subject) && is_array($subject['period'] ?? null)
            ? ($subject['period']['start_date'] ?? '—').' – '.($subject['period']['end_date'] ?? '—')
            : '—';

        return [
            'id' => $instance->id,
            'cells' => [
                'subject' => [
                    'text' => $subjectText,
                    'meta' => $instance->feature() === 'leave' ? 'Cuti (leave_request)' : 'Koreksi absensi (attendance_correction)',
                ],
                'requester' => [
                    'text' => $requester['name'],
                    'meta' => $requester['employee_number'],
                ],
                'period' => ['text' => $period],
                'status' => [
                    'badge' => [
                        'status' => $this->statusTone($instance->status),
                        'label' => $this->statusLabel($instance->status),
                    ],
                ],
                'submitted' => ['text' => $this->dateTime($instance->created_at)],
                'delegation' => [
                    'text' => $delegationShape !== null ? 'via delegasi '.$delegationShape['actor'] : '—',
                ],
            ],
            'actions' => [
                [
                    'label' => 'Lihat',
                    'href' => url('/approvals/'.$instance->id),
                    'icon' => 'file',
                    'srSuffix' => $subjectText.' dari '.$requester['name'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function delegation(ApprovalInstance $instance, Membership $actor, ?Delegation $delegation = null): ?array
    {
        $resolved = $instance->resolved_approver_membership_id;

        if ($resolved === null || $resolved === $actor->id) {
            return null;
        }

        $delegation ??= Delegation::query()
            ->forTenant($instance->tenant_id)
            ->where('delegator_membership_id', $resolved)
            ->where('delegate_membership_id', $actor->id)
            ->where('feature', $instance->feature())
            ->orderByDesc('starts_at')
            ->first();

        // No delegation for this exact feature: fall back to any
        // delegator→delegate row only to render the 409 diagnostic state.
        $delegation ??= Delegation::query()
            ->forTenant($instance->tenant_id)
            ->where('delegator_membership_id', $resolved)
            ->where('delegate_membership_id', $actor->id)
            ->orderByDesc('starts_at')
            ->first();

        if (! $delegation instanceof Delegation) {
            return null;
        }

        $status = $delegation->feature !== $instance->feature() || ! $delegation->isActiveAt()
            ? ($delegation->status === Delegation::STATUS_REVOKED ? Delegation::STATUS_REVOKED : Delegation::STATUS_EXPIRED)
            : $delegation->status;

        $delegator = $this->member($delegation->delegator_membership_id);
        $delegate = $this->member($delegation->delegate_membership_id);

        return [
            'id' => $delegation->id,
            'actor' => $delegate['name'],
            'acted_for' => $delegator['name'],
            'starts_at' => $this->dateTime($delegation->starts_at),
            'ends_at' => $this->dateTime($delegation->ends_at),
            'status' => $status,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function subject(ApprovalInstance $instance): ?array
    {
        $handler = SubjectHandlerRegistry::handler($instance->approvable_type);

        if ($handler === null) {
            return null;
        }

        return $handler->present($instance->tenant_id, $instance->approvable_id, $instance);
    }

    /**
     * @return array<string, mixed>
     */
    public function fallbackSubject(ApprovalInstance $instance): array
    {
        return [
            'type' => $instance->approvable_type,
            'id' => $instance->approvable_id,
            'label' => $this->subjectLabel($instance),
            'employee' => ['id' => null, 'name' => '—', 'employee_number' => null],
            'period' => null,
            'detail_url' => null,
            'summary' => 'Ringkasan pengajuan tidak tersedia.',
            'status' => $instance->status,
            'quantity' => null,
            'unit' => null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function timeline(ApprovalInstance $instance, ?ApprovalDecision $decision): array
    {
        $actorId = $decision !== null
            ? $decision->approver_membership_id
            : $instance->resolved_approver_membership_id;
        $actor = $this->member($actorId);
        $actedFor = $decision !== null && $decision->acted_for_membership_id !== null
            ? $this->member($decision->acted_for_membership_id)
            : null;

        $role = null;
        if ($actorId !== null) {
            $role = (string) (Membership::query()
                ->forTenant($instance->tenant_id)
                ->whereKey($actorId)
                ->first()?->getRoleNames()
                ->first() ?? '');
            $role = $role !== '' ? $role : null;
        }

        return [[
            'sequence' => (int) $instance->step_sequence,
            'actor' => [
                'membership_id' => $actor['membership_id'],
                'name' => $actor['name'],
            ],
            'acted_for' => $actedFor !== null
                ? ['membership_id' => $actedFor['membership_id'], 'name' => $actedFor['name']]
                : null,
            'role' => $role,
            'decision' => $instance->status,
            'reason' => $decision?->reason,
            'decided_at' => $this->dateTime($decision?->decided_at),
            'current' => $instance->isPending(),
        ]];
    }

    /**
     * @return array{membership_id:?string,name:string,employee_number:?string}
     */
    private function member(?string $membershipId): array
    {
        if ($membershipId === null) {
            return ['membership_id' => null, 'name' => '—', 'employee_number' => null];
        }

        if (array_key_exists($membershipId, $this->memberCache)) {
            return $this->memberCache[$membershipId];
        }

        $membership = Membership::query()
            ->forTenant((string) TenantContext::tenantId())
            ->with(['user', 'employee'])
            ->whereKey($membershipId)
            ->first();

        return $this->memberCache[$membershipId] = $this->memberShape($membershipId, $membership);
    }

    /**
     * Batch-load memberships used by the current page/detail.
     *
     * @param  array<int, ?string>  $membershipIds
     */
    private function preloadMembers(array $membershipIds): void
    {
        $ids = array_values(array_unique(array_filter(
            $membershipIds,
            static fn (?string $id): bool => is_string($id) && $id !== '',
        )));

        $missing = array_values(array_diff($ids, array_keys($this->memberCache)));

        if ($missing === []) {
            return;
        }

        $memberships = Membership::query()
            ->forTenant((string) TenantContext::tenantId())
            ->with(['user', 'employee'])
            ->whereIn('id', $missing)
            ->get()
            ->keyBy('id');

        foreach ($missing as $id) {
            $membership = $memberships->get($id);
            $this->memberCache[$id] = $this->memberShape(
                $id,
                $membership instanceof Membership ? $membership : null,
            );
        }
    }

    /**
     * @return array{membership_id:?string,name:string,employee_number:?string}
     */
    private function memberShape(string $membershipId, ?Membership $membership): array
    {
        $name = data_get($membership, 'user.name')
            ?? data_get($membership, 'employee.full_name')
            ?? '—';
        $employeeNumber = data_get($membership, 'employee.employee_number');

        return [
            'membership_id' => $membershipId,
            'name' => (string) $name,
            'employee_number' => is_string($employeeNumber) ? $employeeNumber : null,
        ];
    }

    /**
     * One query for all delegations relevant to the current page.
     *
     * @param  array<int, ApprovalInstance>  $instances
     * @return array<string, Delegation>
     */
    private function delegationMapFor(Membership $actor, array $instances): array
    {
        $resolvedIds = array_values(array_unique(array_filter(
            array_map(
                static fn (ApprovalInstance $instance): ?string => $instance->resolved_approver_membership_id,
                $instances,
            ),
            static fn (?string $id): bool => is_string($id) && $id !== '',
        )));

        if ($resolvedIds === []) {
            return [];
        }

        $delegations = Delegation::query()
            ->forTenant($actor->tenant_id)
            ->whereIn('delegator_membership_id', $resolvedIds)
            ->where('delegate_membership_id', $actor->id)
            ->orderByDesc('starts_at')
            ->get();

        $map = [];
        foreach ($delegations as $delegation) {
            $key = $delegation->delegator_membership_id.'|'.$delegation->feature;
            $map[$key] ??= $delegation;
        }

        return $map;
    }

    private function delegationKey(ApprovalInstance $instance): string
    {
        return ((string) $instance->resolved_approver_membership_id).'|'.$instance->feature();
    }

    private function decision(ApprovalInstance $instance): ?ApprovalDecision
    {
        $decision = ApprovalDecision::query()
            ->forTenant($instance->tenant_id)
            ->where('approval_instance_id', $instance->id)
            ->first();

        return $decision instanceof ApprovalDecision ? $decision : null;
    }

    /**
     * @return Builder<ApprovalInstance>
     */
    private function assignedQuery(Membership $membership): Builder
    {
        $tenantId = $membership->tenant_id;

        return ApprovalInstance::query()
            ->forTenant($tenantId)
            ->whereExists(static function ($query) use ($tenantId): void {
                $query->select(DB::raw('1'))
                    ->from('memberships')
                    ->whereColumn('memberships.id', 'approval_instances.resolved_approver_membership_id')
                    ->where('memberships.tenant_id', $tenantId)
                    ->where('memberships.status', 'active');
            })
            ->where(static function (Builder $query) use ($membership): void {
                $query->where('resolved_approver_membership_id', $membership->id)
                    ->orWhere(static function (Builder $delegate) use ($membership): void {
                        $delegate->whereExists(static function ($sub) use ($membership): void {
                            $sub->select(DB::raw('1'))
                                ->from('delegations')
                                ->whereColumn('delegations.delegator_membership_id', 'approval_instances.resolved_approver_membership_id')
                                ->where('delegations.delegate_membership_id', $membership->id)
                                ->where('delegations.status', 'active')
                                ->where('delegations.starts_at', '<=', now())
                                ->where('delegations.ends_at', '>=', now())
                                ->where(static function ($feature): void {
                                    $feature->where(static function ($leave): void {
                                        $leave->where('approval_instances.approvable_type', 'leave_request')
                                            ->where('delegations.feature', 'leave');
                                    })->orWhere(static function ($attendance): void {
                                        $attendance->where('approval_instances.approvable_type', 'attendance_correction')
                                            ->where('delegations.feature', 'attendance_correction');
                                    });
                                });
                        });
                    });
            });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function columns(string $sort, string $direction): array
    {
        return [
            ['key' => 'subject', 'label' => 'Pengajuan'],
            ['key' => 'requester', 'label' => 'Pemohon'],
            ['key' => 'period', 'label' => 'Periode', 'sortable' => false, 'sorted' => null],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'sort_key' => 'status', 'sorted' => $sort === 'status' ? $direction : null],
            ['key' => 'submitted', 'label' => 'Diajukan', 'sortable' => true, 'sort_key' => 'submitted_at', 'sorted' => $sort === 'submitted_at' ? $direction : null],
            ['key' => 'delegation', 'label' => 'Delegasi'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filterFields(array $filters, array $filterOptions): array
    {
        return [
            [
                'name' => 'q',
                'label' => 'Cari',
                'type' => 'search',
                'value' => $filters['q'],
                'placeholder' => 'ID pengajuan atau tipe',
            ],
            [
                'name' => 'status',
                'label' => 'Status',
                'type' => 'select',
                'value' => $filters['status'],
                'options' => $this->options($filterOptions['statuses']),
            ],
            [
                'name' => 'feature',
                'label' => 'Fitur',
                'type' => 'select',
                'value' => $filters['feature'],
                'options' => $this->options($filterOptions['features']),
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
     * @return array{statuses:array<int,array{value:string,label:string}>,features:array<int,array{value:string,label:string}>}
     */
    private function filterOptions(): array
    {
        return [
            'statuses' => [
                ['value' => 'all', 'label' => 'Semua status'],
                ['value' => 'pending', 'label' => 'Menunggu'],
                ['value' => 'approved', 'label' => 'Disetujui'],
                ['value' => 'rejected', 'label' => 'Ditolak'],
                ['value' => 'cancelled', 'label' => 'Dibatalkan'],
            ],
            'features' => [
                ['value' => 'all', 'label' => 'Semua fitur'],
                ['value' => 'leave', 'label' => 'Cuti'],
                ['value' => 'attendance_correction', 'label' => 'Koreksi absensi'],
            ],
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
     * @return array<string, mixed>
     */
    private function emptyState(int $activeFilterCount): array
    {
        if ($activeFilterCount > 0) {
            return [
                'title' => 'Tidak ada hasil',
                'description' => 'Tidak ada pengajuan yang cocok dengan filter aktif. Ubah kata kunci atau reset filter.',
                'actionLabel' => 'Reset filter',
                'actionHref' => url('/approvals'),
            ];
        }

        return [
            'title' => 'Belum ada approval untuk Anda',
            'description' => 'Tidak ada pengajuan yang saat ini ditugaskan kepada Anda.',
            'actionLabel' => null,
            'actionHref' => null,
        ];
    }

    /**
     * @return array{approve:array<string,array<int,string>>,reject:array<string,array<int,string>>,cancel:array<string,array<int,string>>}
     */
    private function formErrors(): array
    {
        $bag = session('errors');
        $errors = ['approve' => [], 'reject' => [], 'cancel' => []];

        if ($bag instanceof ViewErrorBag) {
            foreach (array_keys($errors) as $form) {
                if ($bag->hasBag($form)) {
                    $errors[$form] = $bag->getBag($form)->getMessages();
                }
            }
        }

        return $errors;
    }

    /**
     * @return array{approve:array<string,string>,reject:array<string,string>,cancel:array<string,string>}
     */
    private function oldInput(): array
    {
        $bag = session('errors');
        $activeForm = null;
        if ($bag instanceof ViewErrorBag) {
            foreach (['approve', 'reject', 'cancel'] as $form) {
                if ($bag->hasBag($form) && count($bag->getBag($form)->getMessages()) > 0) {
                    $activeForm = $form;
                    break;
                }
            }
        }

        $old = [
            'approve' => ['reason' => '', 'expected_version' => ''],
            'reject' => ['reason' => '', 'expected_version' => ''],
            'cancel' => ['reason' => '', 'expected_version' => ''],
        ];

        if ($activeForm !== null) {
            $old[$activeForm] = [
                'reason' => (string) old('reason', ''),
                'expected_version' => (string) old('expected_version', ''),
            ];
        }

        return $old;
    }

    /**
     * @return array<int, array{title:string,items:array<int,array<string,mixed>>}>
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

    private function statusTone(string $status): string
    {
        return match ($status) {
            'approved' => 'success',
            'rejected' => 'danger',
            'cancelled' => 'neutral',
            default => 'warning',
        };
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'cancelled' => 'Dibatalkan',
            default => 'Menunggu',
        };
    }

    private function subjectLabel(ApprovalInstance $instance): string
    {
        return $instance->feature() === 'attendance_correction' ? 'Koreksi absensi' : 'Cuti tahunan';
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
