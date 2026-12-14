<?php

namespace App\Policies;

use App\Models\Membership;
use App\Models\User;

/**
 * Membership and role administration is Admin-only (A04/AC-X17). HR can see
 * memberships but cannot grant/revoke roles.
 */
class MembershipPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'membership.view');
    }

    public function view(User $user, Membership $membership): bool
    {
        return $this->sameTenant($membership) && $this->allows($user, 'membership.view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'membership.manage');
    }

    public function update(User $user, Membership $membership): bool
    {
        return $this->sameTenant($membership) && $this->allows($user, 'membership.manage');
    }

    public function delete(User $user, Membership $membership): bool
    {
        return $this->sameTenant($membership) && $this->allows($user, 'membership.manage');
    }

    public function assignRole(User $user, Membership $membership): bool
    {
        return $this->sameTenant($membership) && $this->allows($user, 'role.assign');
    }

    public function revokeRole(User $user, Membership $membership): bool
    {
        return $this->sameTenant($membership) && $this->allows($user, 'role.assign');
    }
}
