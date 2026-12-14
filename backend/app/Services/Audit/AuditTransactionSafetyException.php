<?php

namespace App\Services\Audit;

use RuntimeException;

/**
 * Raised when denied/failed audit evidence would be written inside an outer
 * transaction but no isolated audit connection is available (AC-P18-2).
 *
 * Silently writing on the caller's connection would let an outer rollback
 * swallow the denial evidence, so the service fails loudly instead.
 */
final class AuditTransactionSafetyException extends RuntimeException
{
    public static function missingIsolatedConnection(): self
    {
        return new self(
            'Denied/failed audit inside an outer transaction requires an isolated audit connection '
            .'(config database.connections.audit). Refusing to write evidence that an outer rollback could discard.',
        );
    }
}
