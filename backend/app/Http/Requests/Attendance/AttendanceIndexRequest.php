<?php

namespace App\Http\Requests\Attendance;

use App\Domain\Attendance\AttendancePresenter;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Attendance list query validation (T13 contract §2.2/§5).
 *
 * Invalid GET filters/sort render the 422 page; unknown keys are rejected.
 */
class AttendanceIndexRequest extends FormRequest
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
            'status' => ['nullable', Rule::in(AttendancePresenter::STATUSES)],
            'source' => ['nullable', Rule::in(AttendancePresenter::SOURCES)],
            'sort' => ['nullable', Rule::in(AttendancePresenter::SORTS)],
            'direction' => ['nullable', Rule::in(AttendancePresenter::DIRECTIONS)],
            'per_page' => ['nullable', 'integer', Rule::in(AttendancePresenter::PER_PAGE)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = [
                'date_from', 'date_to', 'employee_id', 'org_unit_id', 'status',
                'source', 'sort', 'direction', 'per_page', 'page',
            ];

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
                'message' => 'Parameter daftar absensi tidak valid. Periksa filter dan coba lagi.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => url('/attendance'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
