<?php

namespace App\Policies;

use App\Models\Invitation;
use App\Models\User;

/**
 * Invitation create/resend/revoke is an explicit Admin/HR action (A10/T11).
 * Tokens never appear in views or audit payloads.
 */
class InvitationPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'employee.invite');
    }

    public function view(User $user, Invitation $invitation): bool
    {
        return $this->sameTenant($invitation) && $this->allows($user, 'employee.invite');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'employee.invite');
    }

    public function revoke(User $user, Invitation $invitation): bool
    {
        return $this->sameTenant($invitation) && $this->allows($user, 'employee.invite');
    }
}
