<?php

namespace App\Domain\Employee\Exceptions;

use RuntimeException;

/**
 * An action is refused because another record still references it or the
 * current state forbids it (archive blocked, invitation conflict, assignment
 * overlap). Rendered as a 409 page, never a redirect.
 */
class ConflictException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $references = null,
        public readonly ?string $reloadHref = null,
    ) {
        parent::__construct($message);
    }
}
