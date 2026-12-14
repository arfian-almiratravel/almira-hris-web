<?php

namespace App\Services\Reports;

use RuntimeException;

/**
 * A report export cannot move to the requested state (invalid transition).
 */
final class ExportStateException extends RuntimeException
{
    public function httpStatus(): int
    {
        return 409;
    }
}
