<?php

namespace App\Domain\Approval\Exceptions;

/**
 * The subject row is missing or belongs to a different tenant. The handler
 * must be tenant-scoped; this is a hard failure (404-equivalent for the
 * subject, mapped to 409 at the approval page because the instance exists).
 */
final class SubjectNotFoundException extends ApprovalException
{
    public function __construct()
    {
        parent::__construct('Data pengajuan tidak ditemukan pada tenant ini.');
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
