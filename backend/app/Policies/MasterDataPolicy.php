<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Organization master data (org units, job positions, job levels, grades).
 * Admin/HR only; Manager/Employee/Auditor are read-only or denied entirely.
 */
abstract class MasterDataPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'org.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->sameTenant($record) && $this->allows($user, 'org.view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'org.manage');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->sameTenant($record) && $this->allows($user, 'org.manage');
    }

    public function archive(User $user, Model $record): bool
    {
        return $this->sameTenant($record) && $this->allows($user, 'org.manage');
    }
}
