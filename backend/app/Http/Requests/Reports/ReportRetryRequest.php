<?php

namespace App\Http\Requests\Reports;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Retry job form (T15 contract §0/§3). The idempotency key is optional but, if
 * supplied, bounded so it fits `idempotency_records.idempotency_key`.
 */
class ReportRetryRequest extends FormRequest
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
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->view('errors.t11-422', [
            'pageError' => [
                'message' => 'Kunci idempotensi retry tidak valid (maksimal 100 karakter).',
                'correlation' => null,
                'retryHref' => route('reports.jobs'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
