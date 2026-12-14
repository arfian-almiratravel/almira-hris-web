<?php

namespace App\Policies;

use App\Models\Concerns\ApprovableSubject;
use App\Models\Delegation;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Models\User;

/**
 * T12 approval decisions (A04).
 *
 * Admin/HR have no blanket bypass: they must be the resolved approver or an
 * active delegate. Self-approval is always denied server-side. Cancellation is
 * limited to the resolved approver/delegate, or HR/Admin recovery for a
 * stalled instance with a reason.
 */
class ApprovalInstancePolicy extends TenantPolicy
{
    /**
     * T12 assigned list: any role with `approval.view` may open the list, but
     * the query must restrict it to resolved/delegate instances (plus the
     * requester's own read-only entries). There is no tenant-wide oversight.
     */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'approval.view');
    }

    /**
     * Assigned list gate (contract §1/§6). Employee/Auditor do not get a
     * tenant-wide approval list; Admin/HR/Manager may open their assigned list
     * (possibly empty), and an active delegate may open theirs.
     */
    public function viewAssigned(User $user): bool
    {
        if (! $this->allows($user, 'approval.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if ($membership->getRoleNames()->intersect(['Admin', 'HR', 'Manager'])->isNotEmpty()) {
            return true;
        }

        return Delegation::query()
            ->forTenant($membership->tenant_id)
            ->where('delegate_membership_id', $membership->id)
            ->activeWindow()
            ->exists();
    }

    public function view(User $user, ApprovableSubject $instance): bool
    {
        if (! $this->sameTenant($instance) || ! $this->allows($user, 'approval.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if ($instance->requesterMembershipId() === $membership->id) {
            return true;
        }

        if ($instance->resolvedApproverMembershipId() === $membership->id) {
            return true;
        }

        if ($instance->activeDelegationMembershipId() === $membership->id) {
            return true;
        }

        return $instance->isStalled()
            && TenantContext::can($membership, 'approval.cancel.recovery');
    }

    public function act(User $user, ApprovableSubject $instance): bool
    {
        if (! $this->sameTenant($instance)
            || ! $instance->isPending()
            || $instance->isStalled()
            || ! $this->allows($user, 'approval.act')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        // Self-approval is denied even when multiple roles or a routing bug
        // would otherwise make the actor the approver.
        if ($instance->requesterMembershipId() === $membership->id) {
            return false;
        }

        return $instance->resolvedApproverMembershipId() === $membership->id
            || $instance->activeDelegationMembershipId() === $membership->id;
    }

    public function cancel(User $user, ApprovableSubject $instance): bool
    {
        if (! $this->sameTenant($instance) || ! $instance->isPending()) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        // Only Admin/HR can cancel T12 approvals; Managers cannot.
        if (! TenantContext::can($membership, 'approval.cancel.recovery')) {
            return false;
        }

        if ($instance->requesterMembershipId() === $membership->id) {
            return false;
        }

        if ($instance->isStalled()) {
            return true;
        }

        if (! TenantContext::can($membership, 'approval.act')) {
            return false;
        }

        return $instance->resolvedApproverMembershipId() === $membership->id
            || $instance->activeDelegationMembershipId() === $membership->id;
    }
}
