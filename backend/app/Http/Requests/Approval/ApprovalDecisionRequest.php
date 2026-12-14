<?php

namespace App\Http\Requests\Approval;

use App\Http\Requests\WebFormRequest;

/**
 * Shared fields for approve/reject/cancel. `decision` is derived from the
 * route, never accepted from input.
 */
abstract class ApprovalDecisionRequest extends WebFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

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
