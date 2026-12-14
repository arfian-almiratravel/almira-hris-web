<?php

namespace App\Http\Requests\Reports;

use App\Models\LeaveRequest;
use App\Models\ReportExport;
use App\Services\Reports\ReportQueryService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * Export creation form (T15 contract §2.5/§3). Fixed CSV only; no user-defined
 * columns or formulas are accepted.
 */
class ReportExportRequest extends FormRequest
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
        $report = $this->route('report');
        $isAttendance = $report === ReportExport::TYPE_ATTENDANCE;

        return [
            'report' => ['required', Rule::in(ReportExport::TYPES)],
            'format' => ['required', Rule::in(ReportExport::FORMATS)],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'date_from' => [Rule::requiredIf($isAttendance), 'nullable', 'date_format:Y-m-d'],
            'date_to' => [Rule::requiredIf($isAttendance), 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'year' => [Rule::requiredIf($report === ReportExport::TYPE_LEAVE), 'nullable', 'regex:/^\d{4}$/'],
            'policy_id' => ['nullable', 'string', 'size:26'],
            'org_unit_id' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in($report === ReportExport::TYPE_LEAVE
                ? LeaveRequest::STATUSES
                : ReportQueryService::STATUSES_ATTENDANCE)],
            'sort' => ['nullable', Rule::in(array_merge(ReportQueryService::SORTS_ATTENDANCE, ReportQueryService::SORTS_LEAVE))],
            'direction' => ['nullable', Rule::in(ReportQueryService::DIRECTIONS)],
            'per_page' => ['nullable', 'integer', Rule::in(ReportQueryService::PER_PAGE)],
        ];
    }

    public function withValidator(ValidationValidator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = [
                'report', 'format', 'idempotency_key', 'date_from', 'date_to', 'year',
                'policy_id', 'org_unit_id', 'status', 'sort', 'direction', 'per_page',
            ];

            foreach (array_keys($this->request->all()) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add((string) $key, 'Parameter tidak dikenal.');
                }
            }

            if ($this->route('report') !== ReportExport::TYPE_ATTENDANCE) {
                return;
            }

            $from = $this->input('date_from');
            $to = $this->input('date_to');

            if (! is_string($from) || ! is_string($to) || $validator->errors()->isNotEmpty()) {
                return;
            }

            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $to);

            if ($start !== null && $end !== null && $start->diffInDays($end) + 1 > 366) {
                $validator->errors()->add('date_to', 'Rentang export maksimal 366 hari.');
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->view('errors.t11-422', [
            'pageError' => [
                'message' => 'Permintaan export tidak valid. Format CSV bersifat tetap.',
                'correlation' => null,
                'retryHref' => route('reports.index'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
