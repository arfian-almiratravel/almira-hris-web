<?php

namespace App\Domain\Leave\Exceptions;

use App\Models\LeaveRequest;

/**
 * `expected_version` does not match the locked request version (HTTP 409).
 */
final class StaleLeaveRequestException extends LeaveException
{
    public function __construct(private readonly LeaveRequest $request)
    {
        parent::__construct('Pengajuan cuti sudah berubah sejak halaman dimuat. Muat ulang sebelum melanjutkan.');
    }

    public function request(): LeaveRequest
    {
        return $this->request;
    }

    public function currentVersion(): int
    {
        return (int) $this->request->version;
    }

    public function updatedAt(): string
    {
        return $this->request->updated_at->toDateTimeString();
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function auditAction(): string
    {
        return 'leave.request.stale';
    }
}
