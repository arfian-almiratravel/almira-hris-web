<?php

namespace App\Domain\Attendance\Exceptions;

final class CorrectionConflictException extends AttendanceException
{
    public function __construct(string $message = 'Koreksi tidak dapat diproses karena statusnya sudah berubah.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
