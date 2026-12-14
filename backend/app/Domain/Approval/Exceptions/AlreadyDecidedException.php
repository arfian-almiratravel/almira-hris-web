<?php

namespace App\Domain\Approval\Exceptions;

use App\Models\ApprovalInstance;

/**
 * The instance was already decided without a matching idempotency replay.
 */
final class AlreadyDecidedException extends ApprovalException
{
    public function __construct(private readonly ApprovalInstance $instance)
    {
        parent::__construct('Pengajuan ini sudah diputuskan.');
    }

    public function instance(): ApprovalInstance
    {
        return $this->instance;
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
