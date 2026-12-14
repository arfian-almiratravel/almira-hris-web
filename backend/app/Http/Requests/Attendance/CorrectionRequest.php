<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\WebFormRequest;
use App\Models\AttendanceCorrection;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * Correction create/update form (T13 contract §3.2).
 */
class CorrectionRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['nullable', 'string', 'size:26'],
            'attendance_event_id' => ['nullable', 'string', 'size:26'],
            'correction_type' => ['required', Rule::in(AttendanceCorrection::TYPES)],
            'work_date' => ['required', 'date_format:Y-m-d'],
            'new_clock_in_at' => ['nullable', 'date'],
            'new_clock_out_at' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:1', 'max:200'],
            'client_event_id' => ['required', 'string', 'max:64'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = (string) $this->input('correction_type');

            if (in_array($type, [AttendanceCorrection::TYPE_EDIT, AttendanceCorrection::TYPE_VOID], true)
                && trim((string) $this->input('attendance_event_id')) === '') {
                $validator->errors()->add('attendance_event_id', 'Event asal wajib dipilih untuk koreksi edit/void.');
            }

            if (in_array($type, [AttendanceCorrection::TYPE_ADD, AttendanceCorrection::TYPE_EDIT], true)
                && trim((string) $this->input('new_clock_in_at')) === ''
                && trim((string) $this->input('new_clock_out_at')) === '') {
                $validator->errors()->add('new_clock_in_at', 'Isi minimal satu jam baru (clock in atau clock out).');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan koreksi wajib diisi.',
            'reason.max' => 'Alasan koreksi maksimal 200 karakter.',
            'work_date.required' => 'Tanggal kerja wajib diisi.',
        ];
    }
}
