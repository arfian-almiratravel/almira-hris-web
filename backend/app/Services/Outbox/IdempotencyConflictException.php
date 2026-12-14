<?php

namespace App\Services\Outbox;

use RuntimeException;

/**
 * Same idempotency key reused with a different request payload (409 upstream).
 * The key and payload are never embedded in the message.
 */
final class IdempotencyConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $operation,
        public readonly string $idempotencyKey,
    ) {
        parent::__construct('Idempotency key was reused with a different request hash.');
    }
}
