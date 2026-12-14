<?php

namespace App\Policies;

use App\Models\Concerns\AttachmentSubject;
use App\Models\Concerns\EmployeeScoped;
use App\Models\Concerns\RequestSubject;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Models\User;

/**
 * T14 leave request policy (A07, T14 §6).
 *
 * Employees act on their own requests; Manager reads direct reports; HR/Admin
 * are tenant-wide and may act on behalf explicitly (service/audit owns that).
 * Approvers/delegates can read the request through the T12 timeline. Draft
 * edits/submits are restricted to the requester or HR/Admin.
 */
class LeaveRequestPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'leave.view');
    }

    public function view(User $user, RequestSubject $request): bool
    {
        if (! $this->sameTenant($request) || ! $this->allows($user, 'leave.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if (TenantContext::can($membership, 'leave.manage')) {
            return true;
        }

        if ($request->requesterMembershipId() === $membership->id) {
            return true;
        }

        if ($request->resolvedApproverMembershipId() === $membership->id
            || $request->activeDelegationMembershipId() === $membership->id) {
            return true;
        }

        return $this->isDirectReport($membership, $request->employeeId());
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'leave.request');
    }

    public function createFor(User $user, EmployeeScoped $target): bool
    {
        if (! $this->sameTenant($target) || ! $this->allows($user, 'leave.request')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        // HR/Admin on-behalf is explicit and audited; Manager may only create
        // their own request (approval goes through T12).
        if (TenantContext::can($membership, 'leave.manage')) {
            return true;
        }

        return $this->isSelf($membership, $target->employeeId());
    }

    public function update(User $user, RequestSubject $request): bool
    {
        return $this->isDraftActionableBy($user, $request);
    }

    public function submit(User $user, RequestSubject $request): bool
    {
        return $this->isDraftActionableBy($user, $request);
    }

    public function cancel(User $user, RequestSubject $request): bool
    {
        if (! $this->sameTenant($request) || ! $this->allows($user, 'leave.request')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        // HR/Admin may cancel any time (after start included) with a reason.
        if (TenantContext::can($membership, 'leave.manage')) {
            return true;
        }

        // Requester: own request and before the leave starts only.
        if ($request->requesterMembershipId() !== $membership->id) {
            return false;
        }

        $startDate = $request->startDate();

        return $startDate !== null && $startDate > TenantContext::today();
    }

    public function downloadAttachment(User $user, AttachmentSubject $attachment): bool
    {
        if ($attachment->scanStatus() !== 'clean'
            || ! $this->sameTenant($attachment)
            || ! $this->allows($user, 'leave.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        if (TenantContext::can($membership, 'leave.manage')) {
            return true;
        }

        if ($attachment->requesterMembershipId() === $membership->id) {
            return true;
        }

        if ($attachment->resolvedApproverMembershipId() === $membership->id
            || $attachment->activeDelegationMembershipId() === $membership->id) {
            return true;
        }

        return $this->isDirectReport($membership, $attachment->employeeId());
    }

    private function isDraftActionableBy(User $user, RequestSubject $request): bool
    {
        if (! $this->sameTenant($request)
            || $request->status() !== 'draft'
            || ! $this->allows($user, 'leave.request')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        return $request->requesterMembershipId() === $membership->id
            || TenantContext::can($membership, 'leave.manage');
    }
}
