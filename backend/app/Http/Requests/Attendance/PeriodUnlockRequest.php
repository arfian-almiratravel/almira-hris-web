<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\WebFormRequest;

/**
 * Unlock a monthly attendance period; reason is mandatory and audited.
 */
class PeriodUnlockRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:1', 'max:200'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan membuka kunci wajib diisi.',
            'reason.max' => 'Alasan maksimal 200 karakter.',
            'confirm.accepted' => 'Konfirmasi buka kunci wajib dicentang.',
        ];
    }
}
