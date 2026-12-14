<?php

namespace App\Services\Files;

use RuntimeException;

/**
 * Raised when an upload is rejected before/when it is stored (AC-X07).
 *
 * The reason is a stable machine code; the raw filename or content is never
 * embedded in the message so it cannot leak into logs.
 */
final class FileValidationException extends RuntimeException
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function tooLarge(int $maxBytes): self
    {
        return new self('too_large', "File exceeds the {$maxBytes}-byte limit.");
    }

    public static function empty(): self
    {
        return new self('empty', 'File is empty or was not uploaded.');
    }

    public static function mimeNotAllowed(): self
    {
        return new self('mime_not_allowed', 'File type is not on the allowlist.');
    }

    public static function tooManyFiles(int $maxFiles): self
    {
        return new self('too_many_files', "At most {$maxFiles} files are allowed per owner.");
    }

    public static function uploadFailed(): self
    {
        return new self('upload_failed', 'The upload could not be read.');
    }

    public static function inactiveTenant(): self
    {
        return new self('inactive_tenant', 'Files require an active tenant context that matches the target tenant.');
    }

    public static function invalidIdentifier(): self
    {
        return new self('invalid_identifier', 'Tenant or owner identifier is not a valid ULID.');
    }

    public static function ownerNotAllowed(): self
    {
        return new self('owner_not_allowed', 'The file owner type is not registered.');
    }

    public static function ownerNotFound(): self
    {
        return new self('owner_not_found', 'The file owner does not belong to the active tenant.');
    }
}
