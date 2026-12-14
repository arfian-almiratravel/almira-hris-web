<?php

namespace App\Domain\Employee\Exceptions;

use RuntimeException;

/**
 * Optimistic-lock mismatch (AC-P02-8). Controllers translate this into a 409
 * page with the current version so the client can reload without overwriting.
 */
class StaleVersionException extends RuntimeException
{
    public function __construct(
        public readonly int $currentVersion,
        public readonly ?string $updatedAt = null,
        public readonly ?string $reloadHref = null,
    ) {
        parent::__construct('Data sudah diperbarui oleh pengguna lain. Muat ulang sebelum mencoba lagi.');
    }
}
