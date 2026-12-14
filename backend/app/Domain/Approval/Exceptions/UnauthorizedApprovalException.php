<?php

namespace App\Domain\Approval\Exceptions;

/**
 * The actor is neither the resolved approver nor an active delegate, or a
 * non-Admin/HR actor attempted cancellation.
 */
final class UnauthorizedApprovalException extends ApprovalException
{
    public function __construct(string $message = 'Anda bukan approver aktif untuk pengajuan ini.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
