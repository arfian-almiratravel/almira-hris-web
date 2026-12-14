<?php

namespace App\Http\Requests\Leave;

use App\Http\Requests\WebFormRequest;

/**
 * Submit an existing draft (T14 contract §3.1).
 *
 * Strict field validation (reason, policy effectiveness, balance, overlap,
 * attachment scan) happens in the service inside the transaction; this request
 * only guards the optimistic lock and idempotency key.
 */
class LeaveSubmitRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'expected_version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
