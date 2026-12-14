<?php

namespace App\Domain\Attendance\Exceptions;

final class DuplicatePeriodLockException extends AttendanceException
{
    public function __construct(string $message = 'Periode ini sudah dikunci.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
