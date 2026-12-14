<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\WizardRules;
use App\Http\Requests\Employee\Concerns\RecordsDeniedAccess;
use App\Models\Employee;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;

class EmployeeInvitationRequest extends FormRequest
{
    use RecordsDeniedAccess;

    public function authorize(): bool
    {
        $user = $this->user();
        $id = $this->route('employee');
        $employee = is_string($id) ? Employee::query()->whereKey($id)->first() : null;

        if (! $employee instanceof Employee) {
            $this->recordDeniedAccess('employee.access.denied', is_string($id) ? $id : null);
            abort(404);
        }

        if ($user === null || ! app(EmployeePolicy::class)->invite($user, $employee)) {
            $this->recordDeniedAccess('employee.access.denied', $employee->id);

            return false;
        }

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return WizardRules::invitationRules();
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
        $email = $this->input('email');

        $this->merge([
            'email' => is_string($email) ? strtolower(trim($email)) : $email,
            'resend' => $this->boolean('resend'),
        ]);
    }
}
