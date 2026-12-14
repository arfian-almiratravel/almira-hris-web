<?php

namespace App\Models\Concerns;

/**
 * A tenant resource owned by exactly one membership (in-app notifications).
 */
interface OwnedByMembership extends TenantResource
{
    public function ownerMembershipId(): ?string;
}
