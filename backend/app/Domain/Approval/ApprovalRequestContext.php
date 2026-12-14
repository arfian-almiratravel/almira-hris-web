<?php

namespace App\Domain\Approval;

/**
 * Trusted request metadata used for audit rows. Values come from the HTTP
 * request (IP/user-agent) and the correlation middleware, never from form
 * input. No body, token, or PII is stored.
 */
final class ApprovalRequestContext
{
    public function __construct(
        public readonly ?string $correlationId = null,
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
    ) {}
}
