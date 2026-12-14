<?php

namespace App\Http\Requests\Approval;

/**
 * Approve form: optional reason, required version and idempotency key.
 */
class ApprovalApproveRequest extends ApprovalDecisionRequest
{
    protected $errorBag = 'approve';

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'expected_version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
            'reason' => ['nullable', 'string', 'max:200'],
        ];
    }
}
