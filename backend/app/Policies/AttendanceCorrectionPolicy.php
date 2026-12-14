<?php

namespace App\Policies;

use App\Models\Concerns\EmployeeScoped;
use App\Models\Concerns\RequestSubject;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Models\User;

/**
 * T13 attendance correction policy (A06). Approved corrections create a new
 * immutable event; the correction itself is routed through T12. Period lock
 * enforcement lives in the domain service (409), not in this policy.
 */
class AttendanceCorrectionPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'attendance.view');
    }

    public function view(User $user, RequestSubject $correction): bool
    {
        if (! $this->sameTenant($correction) || ! $this->allows($user, 'attendance.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if (TenantContext::can($membership, 'attendance.manage')) {
            return true;
        }

        if ($correction->requesterMembershipId() === $membership->id) {
            return true;
        }

        if ($correction->resolvedApproverMembershipId() === $membership->id
            || $correction->activeDelegationMembershipId() === $membership->id) {
            return true;
        }

        return $this->isDirectReport($membership, $correction->employeeId());
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'attendance.correct');
    }

    public function createFor(User $user, EmployeeScoped $target): bool
    {
        if (! $this->sameTenant($target) || ! $this->allows($user, 'attendance.correct')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        return TenantContext::can($membership, 'attendance.manage')
            || $this->isSelf($membership, $target->employeeId());
    }

    public function update(User $user, RequestSubject $correction): bool
    {
        return $this->isDraftActionableBy($user, $correction);
    }

    public function submit(User $user, RequestSubject $correction): bool
    {
        return $this->isDraftActionableBy($user, $correction);
    }

    private function isDraftActionableBy(User $user, RequestSubject $correction): bool
    {
        if (! $this->sameTenant($correction)
            || $correction->status() !== 'draft'
            || ! $this->allows($user, 'attendance.correct')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        return $correction->requesterMembershipId() === $membership->id
            || TenantContext::can($membership, 'attendance.manage');
    }
}
