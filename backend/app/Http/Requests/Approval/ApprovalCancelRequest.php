<?php

namespace App\Http\Requests\Approval;

/**
 * Cancel form: reason 1..200 is mandatory.
 */
class ApprovalCancelRequest extends ApprovalDecisionRequest
{
    protected $errorBag = 'cancel';

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'expected_version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:1', 'max:200', 'not_regex:/^\s*$/'],
        ];
    }
}
