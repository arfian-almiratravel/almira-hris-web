<?php

namespace App\Http\Requests\Leave;

use App\Domain\Leave\LeavePresenter;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * Leave list query validation (T14 §2.2/§5).
 *
 * Invalid filters/sort render the standard 422 page; unknown keys are rejected
 * so a crafted query can never reach an unvalidated column.
 */
class LeaveIndexRequest extends FormRequest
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
            'status' => ['nullable', Rule::in(LeavePresenter::STATUSES)],
            'year' => ['nullable', 'regex:/^\d{4}$/'],
            'policy_id' => ['nullable', 'string', 'size:26'],
            'scope' => ['nullable', Rule::in(LeavePresenter::SCOPES)],
            'q' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', Rule::in(LeavePresenter::SORTS)],
            'direction' => ['nullable', Rule::in(LeavePresenter::DIRECTIONS)],
            'per_page' => ['nullable', 'integer', Rule::in(LeavePresenter::PER_PAGE)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(ValidationValidator $validator): void
    {
        $validator->after(function (ValidationValidator $validator): void {
            $allowed = [
                'status', 'year', 'policy_id', 'scope', 'q', 'sort', 'direction', 'per_page', 'page',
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
                'message' => 'Parameter daftar cuti tidak valid. Periksa filter dan coba lagi.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => url('/time-off'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
