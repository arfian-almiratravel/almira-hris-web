<?php

namespace App\Domain\Leave\Exceptions;

/**
 * At least one attachment is still pending/rejected; submit is rejected (409).
 */
final class AttachmentNotReadyException extends LeaveException
{
    public function __construct(string $message = 'Semua lampiran harus lolos pemindaian sebelum pengajuan dikirim.')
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
