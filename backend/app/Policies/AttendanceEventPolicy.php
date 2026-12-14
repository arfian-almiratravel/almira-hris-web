<?php

namespace App\Policies;

use App\Models\Concerns\EmployeeScoped;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Models\User;

/**
 * T13 attendance events (A06, T13 §6). Employees see their own events, Managers
 * see direct reports + self, HR/Admin see the tenant. Auditor has no access.
 */
class AttendanceEventPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'attendance.view');
    }

    public function view(User $user, EmployeeScoped $event): bool
    {
        if (! $this->sameTenant($event) || ! $this->allows($user, 'attendance.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if (TenantContext::can($membership, 'attendance.manage')) {
            return true;
        }

        return $this->isSelf($membership, $event->employeeId())
            || $this->isDirectReport($membership, $event->employeeId());
    }

    public function clock(User $user): bool
    {
        return $this->allows($user, 'attendance.clock');
    }

    public function clockFor(User $user, EmployeeScoped $target): bool
    {
        if (! $this->sameTenant($target) || ! $this->allows($user, 'attendance.clock')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        return TenantContext::can($membership, 'attendance.manage')
            || $this->isSelf($membership, $target->employeeId());
    }
}
