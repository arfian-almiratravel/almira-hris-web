<?php

namespace App\Http\Requests\Organization;

use App\Policies\OrganizationPolicy;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Master list query validation. GET errors render the 422 page (contract §5).
 */
class MasterIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(OrganizationPolicy::class)->viewAny($user);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'archived' => ['nullable', Rule::in(['0', '1'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = ['q', 'archived', 'page'];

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
        $master = (string) $this->route('master');

        throw new HttpResponseException(response()->view('errors.t11-422', [
            'pageError' => [
                'message' => 'Parameter query master tidak valid. Periksa filter dan coba lagi.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => url('/organization/'.$master),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
