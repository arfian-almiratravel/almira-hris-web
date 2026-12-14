<?php

namespace App\Domain\Leave\Exceptions;

use App\Domain\Approval\Exceptions\ApprovalException;

/**
 * Final approval would drive the ledger balance negative and the policy does
 * not allow it (A07/AC-P06-5).
 *
 * Thrown by the T14 subject handler inside the approval transaction *before*
 * any ledger write, decision row, or subject status change. T12 maps it to a
 * 409 page; the request stays awaiting and can be rejected/cancelled later.
 */
final class LeaveBalanceAtApprovalException extends ApprovalException
{
    public function __construct()
    {
        parent::__construct('Saldo cuti tidak mencukupi saat approval final. Pengajuan tidak dapat disetujui.');
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function auditAction(): string
    {
        return 'leave.request.approved';
    }
}
