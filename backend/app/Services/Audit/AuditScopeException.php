<?php

namespace App\Services\Audit;

use RuntimeException;

/**
 * Raised when an audit write would cross the active tenant boundary (AC-X01,
 * AC-P18-1). Audit rows must never be written for a tenant other than the
 * trusted request context unless the caller is on an explicit system path.
 */
final class AuditScopeException extends RuntimeException
{
    public static function tenantMismatch(): self
    {
        return new self('Audit tenant does not match the active tenant context.');
    }

    public static function tenantRequired(): self
    {
        return new self('Audit writes for a tenant require an active tenant context.');
    }
}
