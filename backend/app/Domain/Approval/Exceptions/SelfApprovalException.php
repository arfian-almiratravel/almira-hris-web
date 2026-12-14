<?php

namespace App\Domain\Approval\Exceptions;

/**
 * The actor is the requester (or a delegate who is also the requester). Self
 * approval is always denied server-side, including multi-role actors.
 */
final class SelfApprovalException extends ApprovalException
{
    public function __construct()
    {
        parent::__construct('Anda tidak dapat menyetujui atau menolak pengajuan Anda sendiri.');
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
