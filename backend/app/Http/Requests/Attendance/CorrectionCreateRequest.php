<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\WebFormRequest;

/**
 * Correction create-screen query (T13 contract §2.6).
 */
class CorrectionCreateRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['nullable', 'string', 'size:26'],
            'attendance_event_id' => ['nullable', 'string', 'size:26'],
            'work_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
