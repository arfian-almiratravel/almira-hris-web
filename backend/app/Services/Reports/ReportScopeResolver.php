<?php

namespace App\Services\Reports;

use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Membership;
use App\Models\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolves the report data scope for one membership (T15 contract §2.3/§2.4).
 *
 * Scope is always derived on the server from the active membership, never from
 * request input:
 *  - Admin/HR (attendance.manage or leave.manage) see the whole tenant;
 *  - Manager sees self + direct reports (active assignment, A04);
 *  - Employee sees self only;
 *  - anyone without an employee link sees nothing.
 */
final class ReportScopeResolver
{
    public const SCOPE_ALL = 'all';

    public const SCOPE_TEAM = 'team';

    public const SCOPE_SELF = 'self';

    public const SCOPE_NONE = 'none';

    /**
     * @return array{scope: string, label: string, employee_ids: list<string>|null}
     */
    public function forMembership(Membership $membership): array
    {
        $scope = $this->scope($membership);

        return [
            'scope' => $scope,
            'label' => $this->label($scope),
            'employee_ids' => $this->employeeIds($membership, $scope),
        ];
    }

    /**
     * Persistable scope snapshot used by report exports (T15 QA follow-up).
     *
     * `employee_ids === null` means whole tenant; otherwise the hash covers the
     * sorted employee ULIDs only (no names/PII). Re-deriving the current scope
     * at generate/download shows whether the actor was demoted.
     *
     * @return array{scope: string, label: string, employee_ids: list<string>|null, hash: string}
     */
    public function snapshot(Membership $membership): array
    {
        $current = $this->forMembership($membership);

        return $current + ['hash' => $this->hashFor($current['employee_ids'])];
    }

    /**
     * @param  list<string>|null  $employeeIds
     */
    public function hashFor(?array $employeeIds): string
    {
        if ($employeeIds === null) {
            return 'all';
        }

        $ids = array_values(array_unique($employeeIds));
        sort($ids);

        return hash('sha256', implode('|', $ids));
    }

    public function scope(Membership $membership): string
    {
        if (TenantContext::can($membership, 'attendance.manage')
            || TenantContext::can($membership, 'leave.manage')) {
            return self::SCOPE_ALL;
        }

        if ($membership->employee_id === null) {
            return self::SCOPE_NONE;
        }

        if ($membership->getRoleNames()->contains('Manager')
            && (TenantContext::can($membership, 'attendance.view') || TenantContext::can($membership, 'leave.view'))) {
            return self::SCOPE_TEAM;
        }

        return self::SCOPE_SELF;
    }

    public function label(string $scope): string
    {
        return match ($scope) {
            self::SCOPE_ALL => 'Seluruh tenant',
            self::SCOPE_TEAM => 'Tim langsung + diri sendiri',
            self::SCOPE_SELF => 'Data Anda sendiri',
            default => 'Tidak tersedia',
        };
    }

    public function canViewAll(Membership $membership): bool
    {
        return $this->scope($membership) === self::SCOPE_ALL;
    }

    public function canViewTeam(Membership $membership): bool
    {
        return in_array($this->scope($membership), [self::SCOPE_ALL, self::SCOPE_TEAM], true);
    }

    /**
     * @return list<string>|null Null means every employee in the tenant.
     */
    public function employeeIds(Membership $membership, ?string $scope = null): ?array
    {
        $scope ??= $this->scope($membership);

        if ($scope === self::SCOPE_ALL) {
            return null;
        }

        if ($scope === self::SCOPE_NONE) {
            return [];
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

            return array_values(array_unique(array_merge([$self], $direct)));
        }

        return [$self];
    }

    /**
     * Employee ids after applying the optional org-unit filter on the active
     * assignment.
     *
     * @param  list<string>|null  $scopeIds
     * @return list<string>
     */
    public function employeeIdsForFilters(?array $scopeIds, ?string $orgUnitId): array
    {
        $query = Employee::query();

        if ($scopeIds !== null) {
            $query->whereIn('id', $scopeIds);
        }

        if ($orgUnitId !== null && $orgUnitId !== '') {
            $today = TenantContext::today();
            $query->whereIn('id', EmploymentAssignment::query()
                ->select('employee_id')
                ->where('org_unit_id', $orgUnitId)
                ->effectiveOn($today));
        }

        return $query->pluck('id')->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, Employee>
     */
    public function employees(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Employee::query()->whereIn('id', $ids)->get()->keyBy('id')->all();
    }

    /**
     * @return Builder<Employee>
     */
    public function employeeQuery(?array $scopeIds): Builder
    {
        $query = Employee::query()->where('status', 'active');

        if ($scopeIds !== null) {
            $query->whereIn('id', $scopeIds);
        }

        return $query;
    }
}
