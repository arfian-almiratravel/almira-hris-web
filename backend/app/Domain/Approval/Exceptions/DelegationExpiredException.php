<?php

namespace App\Domain\Approval\Exceptions;

/**
 * A delegation exists for this actor/feature but is expired, revoked, future,
 * or belongs to a different resolved approver. T12 returns 409 rather than a
 * generic 403 so the UI can explain the delegation window.
 */
final class DelegationExpiredException extends ApprovalException
{
    public function __construct(string $message = 'Delegasi Anda untuk pengajuan ini tidak aktif atau sudah berakhir.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
