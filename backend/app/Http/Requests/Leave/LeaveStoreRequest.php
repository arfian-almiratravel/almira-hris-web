<?php

namespace App\Http\Requests\Leave;

use App\Http\Requests\WebFormRequest;
use App\Models\LeaveRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * Draft create/update form (T14 contract §3.1).
 *
 * The form only ever saves a draft (`action=draft`); submit has its own
 * endpoint so idempotency and strict validation stay on one path.
 */
class LeaveStoreRequest extends WebFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['nullable', 'string', 'size:26'],
            'leave_policy_id' => ['required', 'string', 'size:26'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'duration_type' => ['required', Rule::in(LeaveRequest::DURATION_TYPES)],
            'half_day_period' => ['nullable', Rule::in(['AM', 'PM'])],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'request_type' => ['required', Rule::in(LeaveRequest::REQUEST_TYPES)],
            'reason' => ['nullable', 'string', 'max:200'],
            'action' => ['required', Rule::in(['draft'])],
            'expected_version' => [
                Rule::requiredIf(fn (): bool => $this->route('leaveRequest') !== null),
                'nullable',
                'integer',
                'min:1',
            ],
            'idempotency_key' => ['nullable', 'uuid'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => [
                'file',
                'max:10240',
                'mimes:jpg,jpeg,png,pdf,csv,xlsx',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $duration = (string) $this->input('duration_type');

            if ($duration === LeaveRequest::DURATION_HALF_DAY
                && trim((string) $this->input('half_day_period')) === '') {
                $validator->errors()->add('half_day_period', 'Sesi setengah hari wajib dipilih (AM/PM).');
            }

            if ($duration === LeaveRequest::DURATION_HOUR
                && (trim((string) $this->input('start_time')) === ''
                    || trim((string) $this->input('end_time')) === '')) {
                $validator->errors()->add('start_time', 'Durasi per jam memerlukan jam mulai dan selesai.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'leave_policy_id.required' => 'Kebijakan cuti wajib dipilih.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.required' => 'Tanggal selesai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai harus setelah atau sama dengan tanggal mulai.',
            'duration_type.required' => 'Tipe durasi wajib dipilih.',
            'request_type.required' => 'Jenis pengajuan wajib dipilih.',
            'reason.max' => 'Alasan pengajuan maksimal 200 karakter.',
            'attachments.max' => 'Maksimal 5 lampiran per pengajuan.',
            'attachments.*.max' => 'Ukuran tiap lampiran maksimal 10 MB.',
            'attachments.*.mimes' => 'Tipe lampiran harus JPG, JPEG, PNG, PDF, CSV, atau XLSX.',
        ];
    }
}
