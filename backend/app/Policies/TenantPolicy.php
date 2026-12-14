<?php

namespace App\Policies;

use App\Models\Concerns\EmployeeScoped;
use App\Models\Concerns\TenantResource;
use App\Models\EmploymentAssignment;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared tenant/role plumbing for all R1 policies.
 *
 * - `before()` denies inactive users, missing/inactive memberships, and any
 *   request without a trusted tenant context (fail closed).
 * - Permission checks go through the per-membership cache in TenantContext.
 * - Every subject must belong to the active tenant; cross-tenant access is
 *   denied here (route model binding also returns 404 for tenant-scoped IDs).
 */
abstract class TenantPolicy
{
    public function before(User $user): ?bool
    {
        return $this->actorMembership($user) instanceof Membership ? null : false;
    }

    protected function actorMembership(User $user): ?Membership
    {
        if ($user->status !== 'active') {
            return null;
        }

        $membership = TenantContext::membership();

        if (! $membership instanceof Membership) {
            return null;
        }

        if (! $membership->isActive()) {
            return null;
        }

        if ((string) $membership->user_id !== (string) $user->getAuthIdentifier()) {
            return null;
        }

        return $membership;
    }

    protected function allows(User $user, string $permission): bool
    {
        $membership = $this->actorMembership($user);

        return $membership instanceof Membership
            && TenantContext::can($membership, $permission);
    }

    protected function tenantIdOf(object $subject): ?string
    {
        if ($subject instanceof TenantResource) {
            return $subject->tenantId();
        }

        if ($subject instanceof Model) {
            $tenantId = $subject->getAttribute('tenant_id');

            return is_string($tenantId) ? $tenantId : null;
        }

        return null;
    }

    protected function sameTenant(object $subject): bool
    {
        $tenantId = $this->tenantIdOf($subject);

        return $tenantId !== null && $tenantId === TenantContext::tenantId();
    }

    protected function employeeIdOf(object $subject): ?string
    {
        if ($subject instanceof EmployeeScoped) {
            return $subject->employeeId();
        }

        if ($subject instanceof Model) {
            $employeeId = $subject->getAttribute('employee_id');

            return is_string($employeeId) ? $employeeId : null;
        }

        return null;
    }

    protected function isSelf(Membership $membership, ?string $employeeId): bool
    {
        return $employeeId !== null
            && $membership->employee_id !== null
            && $membership->employee_id === $employeeId;
    }

    protected function isDirectReport(Membership $membership, ?string $employeeId): bool
    {
        if ($employeeId === null || $membership->employee_id === null) {
            return false;
        }

        $today = TenantContext::today();

        return EmploymentAssignment::query()
            ->where('employee_id', $employeeId)
            ->where('manager_employee_id', $membership->employee_id)
            ->where('effective_from', '<=', $today)
            ->where(static function ($query) use ($today): void {
                $query->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $today);
            })
            ->exists();
    }
}
