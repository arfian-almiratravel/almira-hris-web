<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\ManagerCycleGuard;
use App\Domain\Employee\WizardRules;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class WizardEmploymentRequest extends FormRequest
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
        return WizardRules::employmentRules(TenantContext::today());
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
        $number = $this->input('employee_number');
        $manager = $this->input('manager_employee_id');

        $this->merge([
            'employee_number' => is_string($number) ? strtoupper(trim($number)) : $number,
            'manager_employee_id' => $manager === '' ? null : $manager,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $data = $validator->getData();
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

            $managerId = $data['manager_employee_id'] ?? null;

            if (is_string($managerId) && ManagerCycleGuard::wouldCycle(null, $managerId)) {
                $validator->errors()->add('manager_employee_id', 'Atasan tidak boleh membentuk siklus.');
            }
        });
    }
}
