<?php

namespace App\Domain\Approval\Exceptions;

use RuntimeException;

/**
 * Base class for approval engine failures mapped to HTTP status codes by the
 * controller. The message is safe to show to the user (no PII/SQL).
 */
abstract class ApprovalException extends RuntimeException
{
    public function httpStatus(): int
    {
        return 409;
    }

    public function auditAction(): string
    {
        return 'approval.denied';
    }
}
