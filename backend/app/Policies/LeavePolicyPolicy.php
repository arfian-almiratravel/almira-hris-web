<?php

namespace App\Policies;

use App\Models\LeavePolicy;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Models\User;

/**
 * T14 leave policy administration policy (A04/A07).
 *
 * R1 does not expose a policy-management UI; this policy exists so any future
 * service/controller can authorize without trusting role names. Only Admin/HR
 * with `leave.manage` may manage tenant policies; cross-tenant rows deny.
 */
class LeavePolicyPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'leave.manage');
    }

    public function view(User $user, LeavePolicy $policy): bool
    {
        return $this->sameTenant($policy) && $this->allows($user, 'leave.manage');
    }

    public function manage(User $user): bool
    {
        return $this->allows($user, 'leave.manage');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'leave.manage');
    }

    public function update(User $user, LeavePolicy $policy): bool
    {
        $membership = $this->actorMembership($user);

        return $this->sameTenant($policy)
            && $membership instanceof Membership
            && TenantContext::can($membership, 'leave.manage');
    }
}
