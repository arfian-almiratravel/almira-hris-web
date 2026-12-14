<?php

namespace App\Domain\Attendance\Exceptions;

use App\Domain\Approval\Exceptions\ApprovalException;

/**
 * A correction was submitted before HR locked its period. The approval apply
 * step rechecks the lock and rejects the decision with a 409; the original
 * event and correction remain untouched.
 */
final class CorrectionLockedAtApprovalException extends ApprovalException
{
    public function httpStatus(): int
    {
        return 409;
    }

    public function auditAction(): string
    {
        return 'attendance.correction.period_locked';
    }
}
