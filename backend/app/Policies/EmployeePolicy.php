<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Models\User;

/**
 * T11 Employee & Organization policy (A04, T11 §6).
 *
 * Admin/HR: tenant-wide. Manager: direct reports + self (read only).
 * Employee: self. Auditor: no employee access. Private fields and assignment
 * history have separate checks; terminated employees cannot be edited,
 * archived again, assigned, or invited, and self-archive is always denied.
 */
class EmployeePolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'employee.directory.view');
    }

    public function view(User $user, Employee $employee): bool
    {
        if (! $this->sameTenant($employee) || ! $this->allows($user, 'employee.detail.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if (TenantContext::can($membership, 'employee.manage')) {
            return true;
        }

        return $this->isSelf($membership, $employee->id)
            || $this->isDirectReport($membership, $employee->id);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'employee.manage');
    }

    public function update(User $user, Employee $employee): bool
    {
        if (! $this->sameTenant($employee) || $employee->status === 'terminated') {
            return false;
        }

        return $this->allows($user, 'employee.manage');
    }

    public function archive(User $user, Employee $employee): bool
    {
        if (! $this->sameTenant($employee)
            || $employee->status === 'terminated'
            || ! $this->allows($user, 'employee.archive')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        // Self-archive/self-deactivation is always rejected server-side.
        return ! $this->isSelf($membership, $employee->id);
    }

    public function invite(User $user, Employee $employee): bool
    {
        if (! $this->sameTenant($employee) || $employee->status === 'terminated') {
            return false;
        }

        return $this->allows($user, 'employee.invite');
    }

    public function assign(User $user, Employee $employee): bool
    {
        if (! $this->sameTenant($employee) || $employee->status === 'terminated') {
            return false;
        }

        return $this->allows($user, 'employee.assignment.manage');
    }

    public function viewPrivate(User $user, Employee $employee): bool
    {
        if (! $this->sameTenant($employee)) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if (TenantContext::can($membership, 'employee.view.private')) {
            return true;
        }

        // Self may read the safe private subset; masking/4-digit NIK is done
        // by the DTO, never by hiding values in HTML.
        return $this->isSelf($membership, $employee->id);
    }

    public function viewAssignmentHistory(User $user, Employee $employee): bool
    {
        if (! $this->sameTenant($employee) || ! $this->allows($user, 'employee.assignment.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if (TenantContext::can($membership, 'employee.manage')) {
            return true;
        }

        return $this->isSelf($membership, $employee->id)
            || $this->isDirectReport($membership, $employee->id);
    }
}
