<?php

namespace App\Domain\Attendance\Exceptions;

final class PeriodLockedException extends AttendanceException
{
    public function __construct(public readonly string $periodStart, public readonly string $periodEnd)
    {
        parent::__construct('Periode absensi terkunci. Koreksi ke periode ini ditolak server (409).');
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
