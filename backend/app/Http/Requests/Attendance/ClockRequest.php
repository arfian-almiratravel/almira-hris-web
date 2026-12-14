<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\WebFormRequest;
use App\Models\AttendanceEvent;
use Illuminate\Validation\Rule;

/**
 * Web clock form (T13 contract §3.1). The client never sends the authoritative
 * time; only the event type and idempotency key are accepted.
 */
class ClockRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'event_type' => ['required', Rule::in([AttendanceEvent::TYPE_CLOCK_IN, AttendanceEvent::TYPE_CLOCK_OUT])],
            'client_event_id' => ['required', 'string', 'max:64'],
            'employee_id' => ['nullable', 'string', 'size:26'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_type.required' => 'Pilih jenis absensi.',
            'event_type.in' => 'Jenis absensi tidak valid.',
            'client_event_id.required' => 'client_event_id wajib diisi untuk mencegah duplikasi.',
        ];
    }
}
