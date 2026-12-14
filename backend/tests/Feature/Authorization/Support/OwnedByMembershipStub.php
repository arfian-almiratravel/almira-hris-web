<?php

namespace Tests\Feature\Authorization\Support;

use App\Models\Concerns\OwnedByMembership;

final class OwnedByMembershipStub implements OwnedByMembership
{
    public function __construct(
        private readonly ?string $tenantId,
        private readonly ?string $ownerMembershipId,
    ) {}

    public function tenantId(): ?string
    {
        return $this->tenantId;
    }

    public function ownerMembershipId(): ?string
    {
        return $this->ownerMembershipId;
    }
}
