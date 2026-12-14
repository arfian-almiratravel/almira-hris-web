<?php

namespace App\Domain\Approval;

use App\Domain\Approval\Exceptions\NoEligibleApproverException;
use App\Models\ApprovalRule;
use App\Models\ApprovalStep;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Membership;
use App\Models\TenantContext;

/**
 * A04 routing snapshot: manager → HR → Admin.
 *
 * The resolved membership is stored on the instance. Self-approval is never
 * allowed, so an approver equal to the requester is skipped and the fallback
 * continues. R1 evaluates exactly one level.
 */
final class ApproverResolver
{
    public function resolve(ApprovalRule $rule, ApprovalStep $step, Membership $requester): ResolvedApprover
    {
        $tenantId = $rule->tenant_id;
        $today = TenantContext::today();

        if ($step->approver_type === 'manager') {
            $manager = $this->managerMembership($tenantId, $requester, $today);

            if ($manager instanceof Membership) {
                return new ResolvedApprover($manager, 'manager');
            }
        } elseif ($step->approver_type === 'role' && $step->approver_role_id !== null) {
            $roleName = (string) $step->role?->name;

            if ($roleName !== '') {
                $from = $this->resolvedFromForRole($roleName);
                $membership = $this->roleMembership($tenantId, $roleName, $requester);

                if ($membership instanceof Membership) {
                    return new ResolvedApprover($membership, $from);
                }
            }
        } elseif ($step->approver_type === 'user' && $step->approver_user_id !== null) {
            $membership = $this->userMembership($tenantId, $step->approver_user_id, $requester);

            if ($membership instanceof Membership) {
                return new ResolvedApprover($membership, 'admin');
            }
        }

        foreach ([['HR', 'hr'], ['Admin', 'admin']] as [$role, $from]) {
            $membership = $this->roleMembership($tenantId, $role, $requester);

            if ($membership instanceof Membership) {
                return new ResolvedApprover($membership, $from);
            }
        }

        throw new NoEligibleApproverException;
    }

    private function managerMembership(string $tenantId, Membership $requester, string $today): ?Membership
    {
        $employeeId = $requester->employee_id;

        if (! is_string($employeeId) || $employeeId === '') {
            return null;
        }

        $managerEmployeeId = EmploymentAssignment::query()
            ->forTenant($tenantId)
            ->where('employee_id', $employeeId)
            ->where('effective_from', '<=', $today)
            ->where(static function ($query) use ($today): void {
                $query->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
            })
            ->whereNotNull('manager_employee_id')
            ->orderByDesc('effective_from')
            ->value('manager_employee_id');

        if (! is_string($managerEmployeeId) || $managerEmployeeId === '') {
            return null;
        }

        $manager = Employee::query()->whereKey($managerEmployeeId)->first();

        if (! $manager instanceof Employee || $manager->status !== 'active') {
            return null;
        }

        return Membership::query()
            ->forTenant($tenantId)
            ->where('employee_id', $managerEmployeeId)
            ->where('status', 'active')
            ->whereKeyNot($requester->id)
            ->first();
    }

    private function roleMembership(string $tenantId, string $roleName, Membership $requester): ?Membership
    {
        return Membership::query()
            ->forTenant($tenantId)
            ->where('status', 'active')
            ->whereKeyNot($requester->id)
            ->whereHas('roles', static fn ($query) => $query->where('name', $roleName))
            ->orderBy('created_at')
            ->first();
    }

    private function userMembership(string $tenantId, string $userId, Membership $requester): ?Membership
    {
        return Membership::query()
            ->forTenant($tenantId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereKeyNot($requester->id)
            ->first();
    }

    private function resolvedFromForRole(string $roleName): string
    {
        return match ($roleName) {
            'HR' => 'hr',
            'Admin' => 'admin',
            default => 'manager',
        };
    }
}
