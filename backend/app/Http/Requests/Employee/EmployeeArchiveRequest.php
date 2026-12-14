<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\WizardRules;
use App\Http\Requests\Employee\Concerns\RecordsDeniedAccess;
use App\Models\Employee;
use App\Models\TenantContext;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;

class EmployeeArchiveRequest extends FormRequest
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

        if ($user === null || ! app(EmployeePolicy::class)->archive($user, $employee)) {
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
        $employee = $this->employee();
        $joinDate = $employee instanceof Employee ? $employee->join_date?->toDateString() : null;

        return WizardRules::archiveRules(TenantContext::today(), $joinDate);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return WizardRules::messages();
    }

    private function employee(): ?Employee
    {
        $id = $this->route('employee');

        return is_string($id) ? Employee::query()->whereKey($id)->first() : null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'confirm' => $this->boolean('confirm'),
        ]);
    }
}
