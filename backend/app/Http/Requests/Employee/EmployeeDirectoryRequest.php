<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\EmployeeDirectoryService;
use App\Http\Requests\Employee\Concerns\RecordsDeniedAccess;
use App\Policies\EmployeePolicy;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Directory query validation (contract §2.2.2/§5).
 *
 * GET query errors are rendered as a 422 error page, never a redirect with
 * old input. Unknown keys are rejected rather than silently ignored.
 */
class EmployeeDirectoryRequest extends FormRequest
{
    use RecordsDeniedAccess;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! app(EmployeePolicy::class)->viewAny($user)) {
            $this->recordDeniedAccess('employee.access.denied');

            return false;
        }

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'terminated'])],
            'org_unit_id' => ['nullable', 'string', 'size:26'],
            'job_position_id' => ['nullable', 'string', 'size:26'],
            'job_level_id' => ['nullable', 'string', 'size:26'],
            'grade_id' => ['nullable', 'string', 'size:26'],
            'sort' => ['nullable', Rule::in(EmployeeDirectoryService::SORTS)],
            'direction' => ['nullable', Rule::in(EmployeeDirectoryService::DIRECTIONS)],
            'per_page' => ['nullable', 'integer', Rule::in(EmployeeDirectoryService::PER_PAGE)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = [
                'q', 'status', 'org_unit_id', 'job_position_id', 'job_level_id',
                'grade_id', 'sort', 'direction', 'per_page', 'page',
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
                'message' => 'Parameter query direktori tidak valid. Periksa filter dan coba lagi.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => url('/employees'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422));
    }
}
