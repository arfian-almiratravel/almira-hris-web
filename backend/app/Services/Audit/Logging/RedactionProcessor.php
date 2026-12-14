<?php

namespace App\Services\Audit\Logging;

use App\Services\Audit\Redactor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Monolog processor that redacts every log record before it is handled
 * (AC-P18-5, AC-X13).
 *
 * It scrubs the rendered message and both the `context` and `extra` arrays so
 * framework/query logs that carry password/token/cookie/NIK/NPWP/email/phone/
 * address/salary values never reach a file, stream, or socket. In particular it
 * also masks bare emails and long digit runs (NIK/NPWP/phone) even when they
 * appear under a non-sensitive key.
 */
final class RedactionProcessor implements ProcessorInterface
{
    public function __construct(private readonly Redactor $redactor) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redactor->redactString($record->message),
            context: $this->redactor->redact($record->context),
            extra: $this->redactor->redact($record->extra),
        );
    }
}
