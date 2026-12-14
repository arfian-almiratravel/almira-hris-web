<?php

namespace App\Domain\Leave\Exceptions;

/**
 * Illegal state transition or an already-applied action (HTTP 409).
 */
final class LeaveConflictException extends LeaveException
{
    public function __construct(string $message = 'Pengajuan cuti tidak dapat diproses pada status ini.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function auditAction(): string
    {
        return 'leave.request.conflict';
    }
}
