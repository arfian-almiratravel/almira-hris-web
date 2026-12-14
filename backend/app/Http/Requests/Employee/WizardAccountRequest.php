<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\WizardRules;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;

class WizardAccountRequest extends FormRequest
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
        return WizardRules::accountRules();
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
        $email = $this->input('login_email');

        $this->merge([
            'login_email' => is_string($email) ? strtolower(trim($email)) : $email,
            'invite_now' => $this->boolean('invite_now'),
            'role' => 'Employee',
        ]);
    }
}
