<?php

namespace App\Domain\Approval\Exceptions;

/**
 * No active approval rule/step exists for the feature. Submission is rejected
 * before an instance is written (T13/T14 map this to a 409 page/flash).
 */
final class ApprovalRuleMissingException extends ApprovalException
{
    public function __construct()
    {
        parent::__construct('Tidak ada aturan approval aktif untuk fitur ini.');
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function auditAction(): string
    {
        return 'approval.start';
    }
}
