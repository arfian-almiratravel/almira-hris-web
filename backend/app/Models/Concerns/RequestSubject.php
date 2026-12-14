<?php

namespace App\Models\Concerns;

/**
 * Employee-owned request that can be routed through the R1 approval engine.
 *
 * T13 attendance corrections and T14 leave requests implement this contract.
 */
interface RequestSubject extends EmployeeScoped
{
    public function requesterMembershipId(): ?string;

    public function status(): string;

    /**
     * ISO-8601 date (Y-m-d) in the tenant timezone.
     */
    public function startDate(): ?string;

    public function resolvedApproverMembershipId(): ?string;

    public function activeDelegationMembershipId(): ?string;
}
