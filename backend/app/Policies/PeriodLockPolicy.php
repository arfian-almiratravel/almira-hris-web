<?php

namespace App\Policies;

use App\Models\User;

/**
 * T13 period lock policy (contract §6). Only Admin/HR have `attendance.lock`;
 * Managers/Employees/Auditor are denied. Tenant isolation is enforced by the
 * tenant-scoped model binding before this policy is reached.
 */
class PeriodLockPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'attendance.lock');
    }

    public function manage(User $user): bool
    {
        return $this->allows($user, 'attendance.lock');
    }
}
