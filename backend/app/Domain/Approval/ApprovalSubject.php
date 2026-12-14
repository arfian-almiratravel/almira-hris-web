<?php

namespace App\Domain\Approval;

use App\Models\Concerns\EmployeeScoped;

/**
 * Minimal subject contract accepted by {@see ApprovalEngine::start()}.
 *
 * T13 attendance corrections and T14 leave requests implement this so the
 * approval engine can create an instance without importing their models. The
 * requester membership is passed explicitly because HR may submit on behalf;
 * the caller must pass the subject employee's membership, not the HR actor.
 */
interface ApprovalSubject extends EmployeeScoped
{
    /** Stored in `approval_instances.approvable_type` (leave_request|attendance_correction). */
    public function approvableType(): string;

    /** Stored in `approval_instances.approvable_id` (ULID). */
    public function approvableId(): string;
}
