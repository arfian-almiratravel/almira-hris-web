<?php

namespace App\Domain\Attendance\Exceptions;

/**
 * Concurrent schedule assignment won the unique
 * `(tenant, employee, work_date)` race. The caller sees 409 and must reload.
 */
final class ScheduleConflictException extends AttendanceException
{
    public function __construct(string $message = 'Jadwal karyawan untuk tanggal ini baru saja diubah. Muat ulang data.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
