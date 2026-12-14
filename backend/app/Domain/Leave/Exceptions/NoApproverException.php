<?php

namespace App\Domain\Leave\Exceptions;

/**
 * No active approval rule or eligible approver for the employee (HTTP 409).
 *
 * Submission is rolled back; the request stays a draft and no approval
 * instance exists.
 */
final class NoApproverException extends LeaveException
{
    public function __construct(string $message = 'Tidak ada approver sah untuk pengajuan ini.')
    {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function auditAction(): string
    {
        return 'leave.request.submit';
    }
}
