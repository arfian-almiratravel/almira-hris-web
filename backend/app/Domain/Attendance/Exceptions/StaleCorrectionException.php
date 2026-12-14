<?php

namespace App\Domain\Attendance\Exceptions;

final class StaleCorrectionException extends AttendanceException
{
    public function __construct(public readonly int $currentVersion)
    {
        parent::__construct('Koreksi sudah diperbarui oleh pengguna lain. Muat ulang sebelum mencoba lagi.');
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
