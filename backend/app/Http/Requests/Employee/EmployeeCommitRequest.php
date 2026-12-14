<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\WizardRules;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;

class EmployeeCommitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(EmployeePolicy::class)->create($user);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return WizardRules::commitRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return WizardRules::messages();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'confirm' => $this->boolean('confirm'),
        ]);
    }
}
