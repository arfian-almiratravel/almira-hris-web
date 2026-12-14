<?php

namespace App\Domain\Employee;

use App\Domain\Employee\Exceptions\ConflictException;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Grade;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Organization master data (contract §2.6/§3.9, AC-P04).
 *
 * Codes are unique per tenant/master, archive is soft (never hard delete), and
 * an archive is refused with a 409 while active assignments or child units
 * still reference the record. Org-unit parents are tenant-scoped and cycle-free.
 */
final class OrganizationService
{
    public const ORG_UNITS = 'org-units';

    public const JOB_POSITIONS = 'job-positions';

    public const JOB_LEVELS = 'job-levels';

    public const GRADES = 'grades';

    /** @var array<string, array<string, mixed>> */
    public const MASTERS = [
        self::ORG_UNITS => [
            'label' => 'Unit organisasi',
            'description' => 'Branch, departemen, divisi, dan tim beserta hierarki induk.',
            'name_max' => 150,
            'columns' => ['code', 'name', 'type', 'parent', 'usage', 'status'],
        ],
        self::JOB_POSITIONS => [
            'label' => 'Jabatan',
            'description' => 'Daftar jabatan tenant yang dapat dipakai pada assignment.',
            'name_max' => 150,
            'columns' => ['code', 'name', 'usage', 'status'],
        ],
        self::JOB_LEVELS => [
            'label' => 'Job level',
            'description' => 'Level jabatan dengan peringkat; rank bukan otorisasi.',
            'name_max' => 100,
            'columns' => ['code', 'name', 'rank', 'usage', 'status'],
        ],
        self::GRADES => [
            'label' => 'Grade',
            'description' => 'Grade kompensasi internal, bukan data payroll.',
            'name_max' => 100,
            'columns' => ['code', 'name', 'usage', 'status'],
        ],
    ];

    public const ORG_UNIT_TYPES = [
        ['value' => 'branch', 'label' => 'Branch'],
        ['value' => 'department', 'label' => 'Departemen'],
        ['value' => 'division', 'label' => 'Divisi'],
        ['value' => 'team', 'label' => 'Tim'],
    ];

    public function __construct(
        private readonly AuditService $audit,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function hub(): array
    {
        $masters = [];

        foreach (self::MASTERS as $key => $definition) {
            $model = $this->modelClass($key);
            $masters[] = [
                'key' => $key,
                'label' => $definition['label'],
                'description' => $definition['description'],
                'count' => $model::query()->whereNull('archived_at')->count(),
                'archived_count' => $model::query()->whereNotNull('archived_at')->count(),
                'href' => route('organization.masters.index', ['master' => $key]),
            ];
        }

        return $masters;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(string $master, array $filters, Membership $membership): array
    {
        $definition = $this->definition($master);
        $model = $this->modelClass($master);
        $q = isset($filters['q']) && is_string($filters['q']) ? trim($filters['q']) : null;
        $archived = (string) ($filters['archived'] ?? '0') === '1';
        $perPage = 25;
        $page = max(1, (int) ($filters['page'] ?? 1));

        $query = $model::query();

        if ($archived) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        if ($q !== null && $q !== '') {
            $escaped = addcslashes($q, '\\%_');
            $like = '%'.$escaped.'%';
            $query->where(static function ($inner) use ($like): void {
                $inner->where('code', 'like', $like)->orWhere('name', 'like', $like);
            });
        }

        $paginator = $query->orderBy('name')->paginate($perPage, ['*'], 'page', $page);

        $rows = [];

        foreach ($paginator->items() as $record) {
            $rows[] = $this->row($master, $record);
        }

        $canManage = TenantContext::can($membership, 'org.manage');
        $empty = $paginator->total() === 0
            ? [
                'title' => $archived ? 'Tidak ada master diarsipkan' : 'Belum ada master',
                'description' => $archived ? 'Belum ada data arsip untuk master ini.' : 'Tambahkan master pertama untuk tenant ini.',
                'actionLabel' => $archived || ! $canManage ? null : 'Tambah '.strtolower((string) $definition['label']),
                'actionHref' => $archived || ! $canManage ? null : route('organization.masters.create', ['master' => $master]),
            ]
            : null;

        return [
            'master' => [
                'key' => $master,
                'label' => $definition['label'],
                'description' => $definition['description'],
                'can_manage' => $canManage,
            ],
            'table' => [
                'columns' => $this->columns($master),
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
                'empty' => $empty,
            ],
            'filters' => ['q' => $q, 'archived' => $archived ? '1' : '0'],
            'filterFields' => [
                [
                    'name' => 'q',
                    'label' => 'Cari',
                    'type' => 'search',
                    'value' => $q,
                    'placeholder' => 'Kode atau nama',
                ],
                [
                    'name' => 'archived',
                    'label' => 'Arsip',
                    'type' => 'select',
                    'value' => $archived ? '1' : '0',
                    'options' => ['0' => 'Aktif', '1' => 'Diarsipkan'],
                ],
            ],
            'filterOptions' => [
                'archived' => [
                    ['value' => '0', 'label' => 'Aktif'],
                    ['value' => '1', 'label' => 'Diarsipkan'],
                ],
            ],
            'types' => $master === self::ORG_UNITS ? self::ORG_UNIT_TYPES : [],
            'parentOptions' => $master === self::ORG_UNITS ? $this->parentOptions() : [],
            'can' => ['manage' => $canManage],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formData(string $master, Membership $membership, ?Model $record = null): array
    {
        $definition = $this->definition($master);

        return [
            'master' => [
                'key' => $master,
                'label' => $definition['label'],
                'description' => $definition['description'],
                'can_manage' => TenantContext::can($membership, 'org.manage'),
            ],
            'record' => $record !== null ? $this->row($master, $record, includeActions: false) : null,
            'types' => $master === self::ORG_UNITS ? self::ORG_UNIT_TYPES : [],
            'parentOptions' => $master === self::ORG_UNITS ? $this->parentOptions($record?->getKey()) : [],
            'can' => ['manage' => TenantContext::can($membership, 'org.manage')],
            'formAction' => $record !== null
                ? route('organization.masters.update', ['master' => $master, 'record' => $record->getKey()])
                : route('organization.masters.store', ['master' => $master]),
            'cancelHref' => route('organization.masters.index', ['master' => $master]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(string $master, array $data, Membership $actor): Model
    {
        $this->assertCodeAvailable($master, (string) $data['code']);
        $this->assertParentValid($master, $data['parent_id'] ?? null, null);

        return DB::transaction(function () use ($master, $data, $actor): Model {
            $model = $this->modelClass($master);
            $record = new $model;
            $record->forceFill($this->attributes($master, $data, null))->save();

            $this->audit->recordSuccess($this->auditContext($master, 'organization.master.create', $record, $actor));

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(string $master, Model $record, array $data, Membership $actor): Model
    {
        $this->assertCodeAvailable($master, (string) $data['code'], (string) $record->getKey());
        $this->assertParentValid($master, $data['parent_id'] ?? null, (string) $record->getKey());

        return DB::transaction(function () use ($master, $record, $data, $actor): Model {
            $record->forceFill($this->attributes($master, $data, $record))->save();

            $this->audit->recordSuccess($this->auditContext($master, 'organization.master.update', $record, $actor));

            return $record;
        });
    }

    public function archive(string $master, Model $record, string $reason, Membership $actor): Model
    {
        if ($record->getAttribute('archived_at') !== null) {
            throw new ConflictException('Master sudah diarsipkan.');
        }

        $references = $this->activeReferenceCount($master, $record);

        if ($references > 0) {
            throw new ConflictException(
                "Master masih direferensikan oleh {$references} assignment/child aktif. Pindahkan referensi terlebih dahulu sebelum mengarsipkan.",
                references: $references,
            );
        }

        return DB::transaction(function () use ($master, $record, $actor): Model {
            $record->forceFill(['archived_at' => now()])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'organization.master.archive',
                tenantId: (string) TenantContext::tenantId(),
                actorMembershipId: (string) $actor->id,
                entityType: $this->entityType($master),
                entityId: (string) $record->getKey(),
                correlationId: $this->correlationId(),
                changedFields: ['archived_at', 'archive_reason'],
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            ));

            return $record;
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function structure(bool $includeArchived): array
    {
        $today = TenantContext::today();

        $query = OrgUnit::query();

        if (! $includeArchived) {
            $query->whereNull('archived_at')
                ->where('effective_from', '<=', $today)
                ->where(static function ($inner) use ($today): void {
                    $inner->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
                });
        }

        $units = $query->orderBy('name')->get();

        $byParent = [];

        foreach ($units as $unit) {
            $byParent[$unit->parent_id ?? '__root'][] = $unit;
        }

        $build = function (?string $parentId) use (&$build, $byParent): array {
            $nodes = [];

            foreach ($byParent[$parentId ?? '__root'] ?? [] as $unit) {
                $nodes[] = [
                    'id' => $unit->id,
                    'code' => $unit->code,
                    'name' => $unit->name,
                    'type' => $unit->type,
                    'archived_at' => $unit->archived_at?->toIso8601String(),
                    'children' => $build($unit->id),
                ];
            }

            return $nodes;
        };

        return $build(null);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function statuses(): array
    {
        $counts = Employee::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $statuses = [];

        foreach (['active', 'inactive', 'terminated'] as $status) {
            $definition = EmployeeReferenceData::STATUS_MAP[$status];
            $statuses[] = [
                'value' => $status,
                'label' => $definition['label'],
                'tone' => $definition['tone'],
                'employee_count' => (int) ($counts[$status] ?? 0),
                'editable' => false,
            ];
        }

        return $statuses;
    }

    /**
     * @return list<array{id:string,label:string,type:string}>
     */
    public function parentOptions(?string $excludeId = null): array
    {
        return OrgUnit::query()
            ->whereNull('archived_at')
            ->when($excludeId !== null, static fn ($query) => $query->whereKeyNot($excludeId))
            ->orderBy('name')
            ->get()
            ->map(static fn (OrgUnit $unit): array => [
                'id' => $unit->id,
                'label' => $unit->name,
                'type' => $unit->type,
            ])
            ->all();
    }

    public function findRecord(string $master, string $id): Model
    {
        $model = $this->modelClass($master);

        return $model::query()->whereKey($id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $master, Model $record, bool $includeActions = true): array
    {
        $usage = $this->usageCount($master, $record);
        $row = [
            'id' => (string) $record->getKey(),
            'code' => (string) $record->getAttribute('code'),
            'name' => (string) $record->getAttribute('name'),
            'usage_count' => $usage,
            'archived_at' => $record->getAttribute('archived_at') !== null
                ? Carbon::parse($record->getAttribute('archived_at'))->toIso8601String()
                : null,
        ];

        if ($master === self::ORG_UNITS) {
            $parent = $record->getAttribute('parent_id') !== null
                ? OrgUnit::query()->whereKey($record->getAttribute('parent_id'))->first()
                : null;

            $row['type'] = (string) $record->getAttribute('type');
            $row['parent'] = $parent !== null
                ? ['id' => $parent->id, 'name' => $parent->name]
                : null;
        }

        if ($master === self::JOB_LEVELS) {
            $row['rank'] = $record->getAttribute('rank');
        }

        if ($includeActions) {
            $row['actions'] = [
                [
                    'label' => 'Edit',
                    'href' => route('organization.masters.edit', ['master' => $master, 'record' => $record->getKey()]),
                    'icon' => 'file',
                    'srSuffix' => (string) $record->getAttribute('name'),
                ],
            ];
        }

        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function columns(string $master): array
    {
        $columns = [
            ['key' => 'code', 'label' => 'Kode', 'sortable' => false],
            ['key' => 'name', 'label' => 'Nama', 'sortable' => false],
        ];

        if ($master === self::ORG_UNITS) {
            $columns[] = ['key' => 'type', 'label' => 'Tipe'];
            $columns[] = ['key' => 'parent', 'label' => 'Induk'];
        }

        if ($master === self::JOB_LEVELS) {
            $columns[] = ['key' => 'rank', 'label' => 'Rank', 'numeric' => true];
        }

        $columns[] = ['key' => 'usage', 'label' => 'Dipakai', 'numeric' => true];
        $columns[] = ['key' => 'status', 'label' => 'Status'];

        return $columns;
    }

    private function usageCount(string $master, Model $record): int
    {
        if ($master === self::ORG_UNITS) {
            return EmploymentAssignment::query()
                ->where('org_unit_id', $record->getKey())
                ->where(static function ($query): void {
                    $query->whereNull('effective_to')->orWhere('effective_to', '>=', TenantContext::today());
                })
                ->count();
        }

        $column = match ($master) {
            self::JOB_POSITIONS => 'job_position_id',
            self::JOB_LEVELS => 'job_level_id',
            default => 'grade_id',
        };

        return EmploymentAssignment::query()
            ->where($column, $record->getKey())
            ->where(static function ($query): void {
                $query->whereNull('effective_to')->orWhere('effective_to', '>=', TenantContext::today());
            })
            ->count();
    }

    private function activeReferenceCount(string $master, Model $record): int
    {
        if ($master !== self::ORG_UNITS) {
            return $this->usageCount($master, $record);
        }

        $children = OrgUnit::query()
            ->where('parent_id', $record->getKey())
            ->whereNull('archived_at')
            ->count();

        return $this->usageCount($master, $record) + $children;
    }

    private function assertCodeAvailable(string $master, string $code, ?string $ignoreId = null): void
    {
        $model = $this->modelClass($master);

        $query = $model::query()
            ->where('tenant_id', (string) TenantContext::tenantId())
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)]);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'code' => ['Kode sudah digunakan di tenant ini.'],
            ]);
        }
    }

    private function assertParentValid(string $master, mixed $parentId, ?string $recordId): void
    {
        if ($master !== self::ORG_UNITS || $parentId === null || $parentId === '') {
            return;
        }

        if (! is_string($parentId)) {
            throw ValidationException::withMessages(['parent_id' => ['Induk tidak valid.']]);
        }

        if ($recordId !== null && $parentId === $recordId) {
            throw ValidationException::withMessages(['parent_id' => ['Induk tidak boleh diri sendiri.']]);
        }

        $parent = OrgUnit::query()->whereKey($parentId)->first();

        if (! $parent instanceof OrgUnit || $parent->archived_at !== null) {
            throw ValidationException::withMessages(['parent_id' => ['Induk tidak valid.']]);
        }

        // Walk upward to ensure the chosen parent is not a descendant of $recordId.
        $cursor = $parent;
        $seen = [];

        while ($cursor instanceof OrgUnit) {
            if ($recordId !== null && $cursor->id === $recordId) {
                throw ValidationException::withMessages(['parent_id' => ['Induk membentuk siklus.']]);
            }

            if (isset($seen[$cursor->id]) || $cursor->parent_id === null) {
                return;
            }

            $seen[$cursor->id] = true;
            $cursor = OrgUnit::query()->whereKey($cursor->parent_id)->first();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(string $master, array $data, ?Model $record): array
    {
        $attributes = [
            'tenant_id' => TenantContext::tenantId(),
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
        ];

        if ($master === self::ORG_UNITS) {
            $attributes['type'] = (string) $data['type'];
            $attributes['parent_id'] = $data['parent_id'] ?? null;
            $attributes['effective_from'] = $data['effective_from'];
            $attributes['effective_to'] = $data['effective_to'] ?? null;
        }

        if ($master === self::JOB_LEVELS) {
            $attributes['rank'] = $data['rank'] ?? null;
        }

        if ($record !== null) {
            $attributes['tenant_id'] = $record->getAttribute('tenant_id');
        }

        return $attributes;
    }

    private function auditContext(string $master, string $action, Model $record, Membership $actor): AuditContext
    {
        return new AuditContext(
            action: $action,
            tenantId: (string) TenantContext::tenantId(),
            actorMembershipId: (string) $actor->id,
            entityType: $this->entityType($master),
            entityId: (string) $record->getKey(),
            correlationId: $this->correlationId(),
            changedFields: ['code', 'name', 'type', 'parent_id', 'rank', 'effective_from', 'effective_to'],
            ipAddress: request()->ip(),
            userAgent: request()->userAgent(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $master): array
    {
        if (! isset(self::MASTERS[$master])) {
            abort(404);
        }

        return self::MASTERS[$master];
    }

    /**
     * @return class-string<Model>
     */
    private function modelClass(string $master): string
    {
        return match ($master) {
            self::ORG_UNITS => OrgUnit::class,
            self::JOB_POSITIONS => JobPosition::class,
            self::JOB_LEVELS => JobLevel::class,
            self::GRADES => Grade::class,
            default => abort(404),
        };
    }

    private function entityType(string $master): string
    {
        return match ($master) {
            self::ORG_UNITS => 'org_unit',
            self::JOB_POSITIONS => 'job_position',
            self::JOB_LEVELS => 'job_level',
            default => 'grade',
        };
    }

    private function correlationId(): ?string
    {
        $correlation = request()->attributes->get('correlation_id');

        return is_string($correlation) ? $correlation : null;
    }
}
