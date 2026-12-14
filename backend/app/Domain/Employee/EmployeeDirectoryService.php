<?php

namespace App\Domain\Employee;

use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Membership;
use App\Models\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Server-side employee directory (AC-P02-1/2/4/6/7).
 *
 * Scope and private-field masking are decided here, never in the Blade view.
 * Sorting/filtering use an allowlist and bound parameters; unknown values are
 * rejected by the Form Request with a 422 error page.
 */
final class EmployeeDirectoryService
{
    public const SORTS = ['full_name', 'employee_number', 'join_date', 'status', 'org_unit', 'job_position'];

    public const DIRECTIONS = ['asc', 'desc'];

    public const PER_PAGE = [25, 50, 100];

    public function __construct(
        private readonly EmployeePresenter $presenter,
        private readonly EmployeeReferenceData $reference,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters, Membership $membership): array
    {
        $q = $this->nullableString($filters['q'] ?? null);
        $status = $this->nullableString($filters['status'] ?? null);
        $orgUnitId = $this->nullableString($filters['org_unit_id'] ?? null);
        $jobPositionId = $this->nullableString($filters['job_position_id'] ?? null);
        $jobLevelId = $this->nullableString($filters['job_level_id'] ?? null);
        $gradeId = $this->nullableString($filters['grade_id'] ?? null);
        $sortKey = $this->nullableString($filters['sort'] ?? null) ?? 'full_name';
        $direction = $this->nullableString($filters['direction'] ?? null) ?? 'asc';
        $perPage = (int) ($filters['per_page'] ?? 25);
        $page = max(1, (int) ($filters['page'] ?? 1));

        if (! in_array($sortKey, self::SORTS, true)) {
            $sortKey = 'full_name';
        }

        if (! in_array($direction, self::DIRECTIONS, true)) {
            $direction = 'asc';
        }

        if (! in_array($perPage, self::PER_PAGE, true)) {
            $perPage = 25;
        }

        $query = Employee::query();
        $this->applyScope($query, $membership);

        if ($q !== null && $q !== '') {
            $escaped = addcslashes($q, '\\%_');
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $inner) use ($like): void {
                $inner->where('full_name', 'like', $like)
                    ->orWhere('employee_number', 'like', $like);
            });
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        foreach ([
            'org_unit_id' => $orgUnitId,
            'job_position_id' => $jobPositionId,
            'job_level_id' => $jobLevelId,
            'grade_id' => $gradeId,
        ] as $column => $value) {
            if ($value === null) {
                continue;
            }

            $query->whereHas('assignments', static function (Builder $inner) use ($column, $value): void {
                $today = TenantContext::today();
                $inner->where('effective_from', '<=', $today)
                    ->where(static function (Builder $range) use ($today): void {
                        $range->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
                    })
                    ->where($column, $value);
            });
        }

        $this->applySort($query, $sortKey, $direction);

        $paginator = $query->paginate($perPage, ['employees.*'], 'page', $page);

        $today = TenantContext::today();
        $paginator->getCollection()->load([
            'assignments' => static fn ($relation) => $relation
                ->where('effective_from', '<=', $today)
                ->where(static function ($range) use ($today): void {
                    $range->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
                })
                ->with(['orgUnit', 'jobPosition', 'jobLevel', 'grade', 'manager']),
        ]);

        $canEdit = TenantContext::can($membership, 'employee.manage');

        $rows = array_map(
            fn (Employee $employee): array => $this->presenter->directoryRow($employee, $canEdit),
            $paginator->items(),
        );

        $activeFilterCount = 0;
        foreach ([$q, $status, $orgUnitId, $jobPositionId, $jobLevelId, $gradeId] as $value) {
            if ($value !== null && $value !== '') {
                $activeFilterCount++;
            }
        }

        $filterOptions = $this->filterOptions();
        $filtersShape = [
            'q' => $q,
            'status' => $status,
            'org_unit_id' => $orgUnitId,
            'job_position_id' => $jobPositionId,
            'job_level_id' => $jobLevelId,
            'grade_id' => $gradeId,
            'sort' => $sortKey,
            'direction' => $direction,
            'per_page' => $perPage,
        ];

        $table = $this->table($paginator, $rows, $sortKey, $direction, $activeFilterCount);

        return [
            'table' => $table,
            'filters' => $filtersShape,
            'filterFields' => $this->filterFields($filtersShape, $filterOptions),
            'hiddenFilterFields' => [
                ['name' => 'sort', 'value' => $sortKey],
                ['name' => 'direction', 'value' => $direction],
                ['name' => 'per_page', 'value' => (string) $perPage],
            ],
            'filterOptions' => $filterOptions,
            'sort' => [
                'key' => $sortKey,
                'direction' => $direction,
                'allowed' => self::SORTS,
            ],
            'activeFilterCount' => $activeFilterCount,
            'emptyState' => $this->emptyState($activeFilterCount),
        ];
    }

    /**
     * @param  Builder<Employee>  $query
     */
    private function applyScope(Builder $query, Membership $membership): void
    {
        if (TenantContext::can($membership, 'employee.manage')) {
            return;
        }

        $employeeId = $membership->employee_id;

        if (! is_string($employeeId) || $employeeId === '') {
            $query->whereRaw('1 = 0');

            return;
        }

        // Manager scope: direct reports + self. Employee scope: self only.
        $isManager = $membership->getRoleNames()->contains('Manager');

        if (! $isManager) {
            $query->whereKey($employeeId);

            return;
        }

        $today = TenantContext::today();

        $query->where(static function (Builder $inner) use ($employeeId, $today): void {
            $inner->whereKey($employeeId)
                ->orWhereIn('id', EmploymentAssignment::query()
                    ->select('employee_id')
                    ->where('manager_employee_id', $employeeId)
                    ->effectiveOn($today));
        });
    }

    /**
     * @param  Builder<Employee>  $query
     */
    private function applySort(Builder $query, string $sortKey, string $direction): void
    {
        if ($sortKey === 'org_unit' || $sortKey === 'job_position') {
            $today = TenantContext::today();

            $query->leftJoin('employment_assignments as current_assignment', static function ($join) use ($today): void {
                $join->on('current_assignment.employee_id', '=', 'employees.id')
                    ->on('current_assignment.tenant_id', '=', 'employees.tenant_id')
                    ->where('current_assignment.effective_from', '<=', $today)
                    ->where(static function ($inner) use ($today): void {
                        $inner->whereNull('current_assignment.effective_to')
                            ->orWhere('current_assignment.effective_to', '>=', $today);
                    });
            });

            if ($sortKey === 'org_unit') {
                $query->leftJoin('org_units as sort_org_units', static function ($join): void {
                    $join->on('sort_org_units.id', '=', 'current_assignment.org_unit_id')
                        ->on('sort_org_units.tenant_id', '=', 'employees.tenant_id');
                })->orderBy('sort_org_units.name', $direction);
            } else {
                $query->leftJoin('job_positions as sort_job_positions', static function ($join): void {
                    $join->on('sort_job_positions.id', '=', 'current_assignment.job_position_id')
                        ->on('sort_job_positions.tenant_id', '=', 'employees.tenant_id');
                })->orderBy('sort_job_positions.name', $direction);
            }

            $query->select('employees.*')->orderBy('employees.id');
        }

        if ($sortKey === 'org_unit' || $sortKey === 'job_position') {
            return;
        }

        $query->orderBy($sortKey, $direction)->orderBy('id');
    }

    /**
     * @param  LengthAwarePaginator<int, Employee>  $paginator
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function table(
        LengthAwarePaginator $paginator,
        array $rows,
        string $sortKey,
        string $direction,
        int $activeFilterCount,
    ): array {
        $total = $paginator->total();
        $empty = $total === 0 ? $this->emptyState($activeFilterCount) : null;

        return [
            'columns' => $this->presenter->directoryColumns($sortKey, $direction),
            'rows' => $rows,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'pages' => max(1, $paginator->lastPage()),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $total,
            ],
            'loading' => false,
            'error' => null,
            'empty' => $empty,
        ];
    }

    /**
     * @return array<string, array<int, array{value:string,label:string}>>
     */
    private function filterOptions(): array
    {
        $refs = $this->reference->orgRefs();

        return [
            'statuses' => array_map(
                static fn (array $status): array => ['value' => $status['value'], 'label' => $status['label']],
                $this->reference->statusOptions(true),
            ),
            'org_units' => array_map(
                static fn (array $unit): array => ['value' => $unit['id'], 'label' => $unit['label']],
                $refs['org_units'],
            ),
            'job_positions' => array_map(
                static fn (array $job): array => ['value' => $job['id'], 'label' => $job['label']],
                $refs['job_positions'],
            ),
            'job_levels' => array_map(
                static fn (array $level): array => ['value' => $level['id'], 'label' => $level['label']],
                $refs['job_levels'],
            ),
            'grades' => array_map(
                static fn (array $grade): array => ['value' => $grade['id'], 'label' => $grade['label']],
                $refs['grades'],
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $options
     * @return list<array<string, mixed>>
     */
    private function filterFields(array $filters, array $options): array
    {
        $toMap = static function (array $items): array {
            $map = [];

            foreach ($items as $item) {
                $map[$item['value']] = $item['label'];
            }

            return $map;
        };

        return [
            [
                'name' => 'q',
                'label' => 'Cari',
                'type' => 'search',
                'value' => $filters['q'],
                'placeholder' => 'Nama atau nomor karyawan',
                'debounce' => 300,
            ],
            [
                'name' => 'status',
                'label' => 'Status',
                'type' => 'select',
                'value' => $filters['status'],
                'placeholder' => 'Semua status',
                'options' => $toMap($options['statuses']),
            ],
            [
                'name' => 'org_unit_id',
                'label' => 'Unit',
                'type' => 'select',
                'value' => $filters['org_unit_id'],
                'placeholder' => 'Semua unit',
                'options' => $toMap($options['org_units']),
            ],
            [
                'name' => 'job_position_id',
                'label' => 'Jabatan',
                'type' => 'select',
                'value' => $filters['job_position_id'],
                'placeholder' => 'Semua jabatan',
                'options' => $toMap($options['job_positions']),
            ],
            [
                'name' => 'per_page',
                'label' => 'Per halaman',
                'type' => 'select',
                'value' => (string) $filters['per_page'],
                'options' => [25 => '25', 50 => '50', 100 => '100'],
            ],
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
                'description' => 'Tidak ada karyawan yang cocok dengan filter aktif. Ubah kata kunci atau reset filter.',
                'actionLabel' => 'Reset filter',
                'actionHref' => url('/employees'),
            ];
        }

        return [
            'title' => 'Belum ada karyawan',
            'description' => 'Tenant ini belum memiliki data karyawan. Tambahkan karyawan pertama untuk memulai.',
            'actionLabel' => 'Tambah karyawan',
            'actionHref' => url('/employees/create'),
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
