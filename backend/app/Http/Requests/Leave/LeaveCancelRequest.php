<?php

namespace App\Http\Requests\Leave;

use App\Http\Requests\WebFormRequest;

/**
 * Cancel a draft/submitted/awaiting/approved request (T14 contract §3.2).
 */
class LeaveCancelRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:1', 'max:200'],
            'expected_version' => ['required', 'integer', 'min:1'],
            'confirm' => ['required', 'accepted'],
            'idempotency_key' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.max' => 'Alasan pembatalan maksimal 200 karakter.',
            'confirm.accepted' => 'Konfirmasi pembatalan wajib dicentang.',
        ];
    }
}
