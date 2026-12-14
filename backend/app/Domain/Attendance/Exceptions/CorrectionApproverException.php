<?php

namespace App\Domain\Attendance\Exceptions;

final class CorrectionApproverException extends AttendanceException
{
    public function __construct(string $message = 'Tidak ada approver sah untuk koreksi ini. Koreksi tidak dibuat.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
