<?php

namespace App\Models\Concerns;

/**
 * Subject of an approval instance (leave request or attendance correction).
 *
 * `resolvedApproverMembershipId()` is the routing snapshot from A04
 * (manager → HR → Admin fallback). `activeDelegationMembershipId()` is the
 * delegate allowed to act while the delegation is active and time bounded.
 * T12 models adapt their columns to this contract.
 */
interface ApprovableSubject extends RequestSubject
{
    public function isPending(): bool;

    public function isStalled(): bool;
}
