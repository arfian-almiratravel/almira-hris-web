<?php

namespace App\Domain\Approval\Exceptions;

/**
 * The subject type has no registered handler (T13/T14 not wired yet, or a
 * corrupt row). The engine refuses to write a decision without a subject lock.
 */
final class SubjectHandlerMissingException extends ApprovalException
{
    public function __construct(string $approvableType)
    {
        parent::__construct('Handler subjek approval tidak tersedia untuk tipe '.$approvableType.'.');
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
