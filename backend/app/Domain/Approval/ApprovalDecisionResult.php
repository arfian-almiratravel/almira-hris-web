<?php

namespace App\Domain\Approval;

use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;

/**
 * Result of an approve/reject/cancel attempt.
 *
 * `replayed` is true when the same idempotency key + payload was already
 * completed; the controller returns the first result (302) without effects.
 */
final class ApprovalDecisionResult
{
    public function __construct(
        public readonly ApprovalInstance $instance,
        public readonly ?ApprovalDecision $decision,
        public readonly bool $replayed = false,
    ) {}
}
