<?php

namespace App\Domain\Attendance\Exceptions;

final class DuplicateClockException extends AttendanceException
{
    public function __construct(string $message = 'Event absensi untuk tanggal kerja ini sudah tercatat.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
