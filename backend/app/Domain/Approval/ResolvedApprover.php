<?php

namespace App\Domain\Approval;

use App\Models\Membership;

/**
 * Snapshot of the routing decision made when an instance is created.
 */
final class ResolvedApprover
{
    public function __construct(
        public readonly Membership $membership,
        public readonly string $resolvedFrom,
    ) {}
}
