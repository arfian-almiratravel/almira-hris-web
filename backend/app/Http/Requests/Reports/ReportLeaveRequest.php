<?php

namespace App\Http\Requests\Reports;

use App\Models\LeaveRequest;
use App\Services\Reports\ReportQueryService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * Leave report query validation (T15 contract §2.4/§3).
 */
class ReportLeaveRequest extends FormRequest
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
            'year' => ['required', 'regex:/^\d{4}$/'],
            'policy_id' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in(LeaveRequest::STATUSES)],
            'org_unit_id' => ['nullable', 'string', 'size:26'],
            'sort' => ['nullable', Rule::in(ReportQueryService::SORTS_LEAVE)],
            'direction' => ['nullable', Rule::in(ReportQueryService::DIRECTIONS)],
            'per_page' => ['nullable', 'integer', Rule::in(ReportQueryService::PER_PAGE)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(ValidationValidator $validator): void
    {
        $validator->after(function (ValidationValidator $validator): void {
            $allowed = ['year', 'policy_id', 'status', 'org_unit_id', 'sort', 'direction', 'per_page', 'page'];

            foreach (array_keys($this->query()) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add((string) $key, 'Parameter tidak dikenal.');
                }
            }

            $year = $this->input('year');

            if (is_string($year) && preg_match('/^\d{4}$/', $year) === 1) {
                $value = (int) $year;

                if ($value < 2000 || $value > 2100) {
                    $validator->errors()->add('year', 'Tahun laporan tidak valid.');
                }
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        $correlation = $this->attributes->get('correlation_id');

        throw new HttpResponseException(response()->view('errors.t11-422', [
            'pageError' => [
                'message' => 'Parameter laporan cuti tidak valid. Periksa tahun dan filter.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => route('reports.index'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
