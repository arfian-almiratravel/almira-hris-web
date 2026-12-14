<?php

namespace App\Policies;

use App\Models\Concerns\TenantResource;
use App\Models\User;

/**
 * T15 report export/job metadata. Admin and (optional) Auditor may read job
 * status; only Admin may retry. HR does not get job access by default.
 */
class ReportJobPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'report.job.view')
            || $this->allows($user, 'job.view');
    }

    public function view(User $user, TenantResource $job): bool
    {
        return $this->sameTenant($job) && $this->viewAny($user);
    }

    public function retry(User $user, TenantResource $job): bool
    {
        return $this->sameTenant($job)
            && ($this->allows($user, 'report.job.retry') || $this->allows($user, 'job.retry'));
    }
}
