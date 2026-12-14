<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\WebFormRequest;

/**
 * Lock a monthly attendance period (T13 contract §3.3).
 */
class PeriodLockRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'period' => ['required', 'date_format:Y-m'],
            'confirm' => ['accepted'],
            'reason' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period.required' => 'Periode wajib diisi.',
            'period.date_format' => 'Periode harus dalam format YYYY-MM.',
            'confirm.accepted' => 'Konfirmasi kunci periode wajib dicentang.',
        ];
    }
}
