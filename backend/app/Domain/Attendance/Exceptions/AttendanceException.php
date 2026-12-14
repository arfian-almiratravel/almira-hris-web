<?php

namespace App\Domain\Attendance\Exceptions;

use RuntimeException;

/**
 * Base exception for T13 attendance domain failures. Controllers map these to
 * a safe 409/422 page without leaking values.
 */
abstract class AttendanceException extends RuntimeException
{
    abstract public function httpStatus(): int;
}
