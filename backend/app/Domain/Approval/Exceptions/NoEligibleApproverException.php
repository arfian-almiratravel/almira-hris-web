<?php

namespace App\Domain\Approval\Exceptions;

/**
 * No eligible approver could be resolved (manager → HR → Admin). The caller
 * must roll back the submission; T12 never creates an instance without an
 * approver.
 */
final class NoEligibleApproverException extends ApprovalException
{
    public function __construct()
    {
        parent::__construct('Tidak ada approver aktif yang sah untuk pengajuan ini.');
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
