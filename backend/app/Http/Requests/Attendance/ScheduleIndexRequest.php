<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Schedule list query validation (T13 contract §2.3/§5). GET errors are 422.
 */
class ScheduleIndexRequest extends FormRequest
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
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'employee_id' => ['nullable', 'string', 'size:26'],
            'org_unit_id' => ['nullable', 'string', 'size:26'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = ['date_from', 'date_to', 'employee_id', 'org_unit_id'];

            foreach (array_keys($this->query()) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add((string) $key, 'Parameter tidak dikenal.');
                }
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        $correlation = $this->attributes->get('correlation_id');

        throw new HttpResponseException(response()->view('errors.t11-422', [
            'pageError' => [
                'message' => 'Parameter jadwal tidak valid. Periksa filter dan coba lagi.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => url('/attendance/schedule'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
