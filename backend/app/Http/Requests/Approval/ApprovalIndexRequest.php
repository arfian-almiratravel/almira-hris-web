<?php

namespace App\Http\Requests\Approval;

use App\Domain\Approval\ApprovalPresenter;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Approval list query validation (contract §2.2/§5).
 *
 * Invalid GET filters/sort/pagination return the HTML 422 page without data,
 * never a redirect with old input.
 */
class ApprovalIndexRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'cancelled', 'all'])],
            'feature' => ['nullable', Rule::in(['leave', 'attendance_correction', 'all'])],
            'sort' => ['nullable', Rule::in(ApprovalPresenter::SORTS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in(ApprovalPresenter::PER_PAGE)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = ['q', 'status', 'feature', 'sort', 'direction', 'per_page', 'page'];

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
                'message' => 'Parameter daftar approval tidak valid. Periksa filter dan coba lagi.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => url('/approvals'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
