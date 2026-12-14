<?php

namespace App\Services\Audit\Logging;

use App\Services\Audit\Redactor;
use Illuminate\Log\Logger;

/**
 * Channel tap that installs the {@see RedactionProcessor} on a configured
 * Monolog channel (see `config/logging.php`).
 *
 * Configured as `'tap' => [RedactingTap::class]`. Extra tap arguments are
 * accepted and ignored so the string form with no arguments is safe.
 */
final class RedactingTap
{
    public function __invoke(Logger $logger, string ...$arguments): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof \Monolog\Logger) {
            $monolog->pushProcessor(new RedactionProcessor(app(Redactor::class)));
        }
    }
}
