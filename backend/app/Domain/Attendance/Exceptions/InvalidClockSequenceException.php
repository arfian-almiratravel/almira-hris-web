<?php

namespace App\Domain\Attendance\Exceptions;

final class InvalidClockSequenceException extends AttendanceException
{
    public function __construct(string $message = 'Clock out tidak dapat dicatat tanpa clock in pada tanggal kerja yang sama.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
