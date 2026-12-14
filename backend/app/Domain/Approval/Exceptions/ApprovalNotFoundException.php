<?php

namespace App\Domain\Approval\Exceptions;

/**
 * The approval instance is missing or belongs to another tenant. The
 * controller normally resolves the instance first; this covers a race.
 */
final class ApprovalNotFoundException extends ApprovalException
{
    public function __construct()
    {
        parent::__construct('Approval tidak ditemukan pada tenant ini.');
    }

    public function httpStatus(): int
    {
        return 404;
    }
}
