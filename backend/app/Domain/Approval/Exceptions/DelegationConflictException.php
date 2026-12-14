<?php

namespace App\Domain\Approval\Exceptions;

/**
 * Delegation invariants were violated (self delegation, inactive delegate,
 * invalid feature, duplicate active delegation).
 */
final class DelegationConflictException extends ApprovalException
{
    public function __construct(string $message = 'Delegasi tidak valid.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
