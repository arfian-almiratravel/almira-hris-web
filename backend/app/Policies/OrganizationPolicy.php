<?php

namespace App\Policies;

use App\Models\User;

/**
 * Aggregate organization hub/master policy (A04/T11 §6.1).
 *
 * Admin/HR manage masters; Manager/Employee/Auditor are denied the hub and all
 * master mutations. Per-record checks reuse the same tenant boundary as the
 * master data policies.
 */
class OrganizationPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'org.view');
    }

    public function manage(User $user): bool
    {
        return $this->allows($user, 'org.manage');
    }

    public function view(User $user, object $record): bool
    {
        return $this->sameTenant($record) && $this->allows($user, 'org.view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'org.manage');
    }

    public function update(User $user, object $record): bool
    {
        return $this->sameTenant($record) && $this->allows($user, 'org.manage');
    }

    public function archive(User $user, object $record): bool
    {
        return $this->sameTenant($record) && $this->allows($user, 'org.manage');
    }
}
