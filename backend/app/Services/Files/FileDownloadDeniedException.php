<?php

namespace App\Services\Files;

use RuntimeException;

/**
 * Raised when a file exists but must not be served (AC-X07, AC-P07-9).
 *
 * Pending/rejected/expired files are indistinguishable from "not available" to
 * the caller so download state cannot be probed beyond what the policy allows.
 */
final class FileDownloadDeniedException extends RuntimeException
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function forbidden(): self
    {
        return new self('forbidden', 'Actor is not authorized to download this file.');
    }

    public static function notClean(): self
    {
        return new self('not_clean', 'File has not passed scanning.');
    }

    public static function expired(): self
    {
        return new self('expired', 'File has expired.');
    }

    public static function missing(): self
    {
        return new self('missing', 'File bytes are unavailable.');
    }

    public static function unavailable(): self
    {
        return new self('unavailable', 'File cannot be downloaded.');
    }
}
