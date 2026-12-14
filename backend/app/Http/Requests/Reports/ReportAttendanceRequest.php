<?php

namespace App\Http\Requests\Reports;

use App\Services\Reports\ReportQueryService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * Attendance report query validation (T15 contract §2.3/§3).
 *
 * Requires an explicit date range (max 366 days), rejects unknown keys, and
 * renders the standard 422 page instead of leaking validation internals.
 */
class ReportAttendanceRequest extends FormRequest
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
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'org_unit_id' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in(ReportQueryService::STATUSES_ATTENDANCE)],
            'sort' => ['nullable', Rule::in(ReportQueryService::SORTS_ATTENDANCE)],
            'direction' => ['nullable', Rule::in(ReportQueryService::DIRECTIONS)],
            'per_page' => ['nullable', 'integer', Rule::in(ReportQueryService::PER_PAGE)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(ValidationValidator $validator): void
    {
        $validator->after(function (ValidationValidator $validator): void {
            $allowed = [
                'date_from', 'date_to', 'org_unit_id', 'status', 'sort', 'direction', 'per_page', 'page',
            ];

            foreach (array_keys($this->query()) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add((string) $key, 'Parameter tidak dikenal.');
                }
            }

            $from = $this->input('date_from');
            $to = $this->input('date_to');

            if (! is_string($from) || ! is_string($to) || $validator->errors()->isNotEmpty()) {
                return;
            }

            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $to);

            if ($start === null || $end === null) {
                return;
            }

            if ($start->diffInDays($end) + 1 > 366) {
                $validator->errors()->add('date_to', 'Rentang laporan maksimal 366 hari.');
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        $correlation = $this->attributes->get('correlation_id');

        throw new HttpResponseException(response()->view('errors.t11-422', [
            'pageError' => [
                'message' => 'Parameter laporan absensi tidak valid. Periksa rentang tanggal dan filter.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => route('reports.index'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
