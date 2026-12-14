<?php

namespace App\Policies;

use App\Models\Membership;
use App\Models\ReportExport;
use App\Models\User;

/**
 * T15 fixed reports. Scope (tenant/team/self) is enforced by the report query
 * service; this policy answers whether the role may use the report family and
 * whether a specific export may be viewed/downloaded.
 *
 * Export ownership never replaces permission: a demoted/revoked owner is
 * denied on the next download/status request.
 */
class ReportPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'report.view');
    }

    public function export(User $user): bool
    {
        return $this->allows($user, 'report.export');
    }

    public function requestExport(User $user, string $reportType): bool
    {
        return in_array($reportType, ReportExport::TYPES, true)
            && $this->allows($user, 'report.view')
            && $this->allows($user, 'report.export');
    }

    public function viewExport(User $user, ReportExport $export): bool
    {
        return $this->sameTenant($export)
            && $this->allows($user, 'report.view')
            && ($this->isExportOwner($user, $export) || $this->isAdminOrHr($user));
    }

    public function downloadExport(User $user, ReportExport $export): bool
    {
        return $this->sameTenant($export)
            && $this->allows($user, 'report.view')
            && $this->allows($user, 'report.export')
            && ($this->isExportOwner($user, $export) || $this->isAdminOrHr($user));
    }

    private function isExportOwner(User $user, ReportExport $export): bool
    {
        $membership = $this->actorMembership($user);

        return $membership instanceof Membership
            && $export->requested_by_membership_id === $membership->id;
    }

    private function isAdminOrHr(User $user): bool
    {
        $membership = $this->actorMembership($user);

        if (! $membership instanceof Membership) {
            return false;
        }

        return $membership->getRoleNames()->intersect(['Admin', 'HR'])->isNotEmpty();
    }
}
