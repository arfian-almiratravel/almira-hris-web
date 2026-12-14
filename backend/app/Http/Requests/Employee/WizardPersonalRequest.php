<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\WizardRules;
use App\Models\TenantContext;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;

class WizardPersonalRequest extends FormRequest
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
        return WizardRules::personalRules(TenantContext::today());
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
        $clean = [];

        foreach ([
            'full_name', 'birth_place', 'phone', 'personal_email', 'address',
            'emergency_contact_name', 'emergency_contact_phone', 'nik', 'npwp',
        ] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $clean[$field] = trim($value) === '' ? null : trim($value);
            }
        }

        $this->merge($clean);
    }
}
