<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\WebFormRequest;

/**
 * Submit an existing correction draft (T13 contract §3.2).
 */
class CorrectionSubmitRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'client_event_id' => ['required', 'string', 'max:64'],
            'expected_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
