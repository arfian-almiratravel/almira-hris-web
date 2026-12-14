<?php

namespace App\Domain\Leave\Exceptions;

use RuntimeException;

/**
 * Base class for leave domain failures mapped to HTTP status codes by the
 * controller. Messages are safe for the user (no PII or SQL).
 */
abstract class LeaveException extends RuntimeException
{
    public function httpStatus(): int
    {
        return 409;
    }

    public function auditAction(): string
    {
        return 'leave.conflict';
    }
}
