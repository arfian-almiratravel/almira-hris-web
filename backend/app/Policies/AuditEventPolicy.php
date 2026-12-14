<?php

namespace App\Policies;

use App\Models\Concerns\TenantResource;
use App\Models\User;

/**
 * Audit metadata is available to Admin and the optional Auditor role only.
 * HR does not get audit access automatically (A04). Sensitive values are
 * redacted by the audit service before the policy is reached.
 */
class AuditEventPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'audit.view');
    }

    public function view(User $user, TenantResource $event): bool
    {
        return $this->sameTenant($event) && $this->viewAny($user);
    }
}
