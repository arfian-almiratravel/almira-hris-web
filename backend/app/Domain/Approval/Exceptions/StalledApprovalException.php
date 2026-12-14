<?php

namespace App\Domain\Approval\Exceptions;

/**
 * The resolved approver, rule, or snapshot step is inactive/missing. T12 never
 * re-routes; Admin/HR may cancel the instance as recovery.
 */
final class StalledApprovalException extends ApprovalException
{
    public function __construct()
    {
        parent::__construct('Langkah approval ini tidak lagi aktif (stalled). Hanya Admin/HR yang dapat membatalkan sebagai pemulihan.');
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
