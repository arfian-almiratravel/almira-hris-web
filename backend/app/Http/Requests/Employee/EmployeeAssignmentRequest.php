<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\ManagerCycleGuard;
use App\Domain\Employee\WizardRules;
use App\Http\Requests\Employee\Concerns\RecordsDeniedAccess;
use App\Models\Employee;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class EmployeeAssignmentRequest extends FormRequest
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

        if ($user === null || ! app(EmployeePolicy::class)->assign($user, $employee)) {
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

        return WizardRules::assignmentRules(
            TenantContext::today(),
            $employee instanceof Employee ? $employee->id : '',
        );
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
        $manager = $this->input('manager_employee_id');

        $this->merge([
            'manager_employee_id' => $manager === '' ? null : $manager,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $employee = $this->employee();
            $data = $validator->getData();
            $managerId = $data['manager_employee_id'] ?? null;

            if ($employee instanceof Employee
                && is_string($managerId)
                && ManagerCycleGuard::wouldCycle($employee->id, $managerId)) {
                $validator->errors()->add('manager_employee_id', 'Atasan tidak boleh membentuk siklus.');
            }

            $effectiveFrom = (string) ($data['effective_from'] ?? '');
            $orgUnitId = $data['org_unit_id'] ?? null;

            if (is_string($orgUnitId) && $orgUnitId !== '' && $effectiveFrom !== '') {
                $effective = OrgUnit::query()
                    ->whereKey($orgUnitId)
                    ->whereNull('archived_at')
                    ->where('effective_from', '<=', $effectiveFrom)
                    ->where(static function ($query) use ($effectiveFrom): void {
                        $query->whereNull('effective_to')->orWhere('effective_to', '>=', $effectiveFrom);
                    })
                    ->exists();

                if (! $effective) {
                    $validator->errors()->add('org_unit_id', 'Unit organisasi tidak efektif pada tanggal efektif.');
                }
            }
        });
    }
}
