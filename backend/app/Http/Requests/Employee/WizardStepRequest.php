<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\ManagerCycleGuard;
use App\Domain\Employee\WizardRules;
use App\Http\Requests\Employee\Concerns\RecordsDeniedAccess;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * One Form Request for all three wizard save steps. The step comes from the
 * ULID-numbered route; rules/normalisation/ref checks are selected from it so
 * the controller no longer validates inline.
 */
class WizardStepRequest extends FormRequest
{
    use RecordsDeniedAccess;

    public function authorize(): bool
    {
        $step = (int) $this->route('step');

        if ($step < 1 || $step > 3) {
            abort(404);
        }

        $user = $this->user();

        if ($user === null || ! app(EmployeePolicy::class)->create($user)) {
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
        $today = TenantContext::today();

        return match ((int) $this->route('step')) {
            1 => WizardRules::personalRules($today),
            2 => WizardRules::employmentRules($today),
            default => WizardRules::accountRules(),
        };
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
        $step = (int) $this->route('step');

        if ($step === 1) {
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

            return;
        }

        if ($step === 2) {
            $number = $this->input('employee_number');
            $manager = $this->input('manager_employee_id');

            $this->merge([
                'employee_number' => is_string($number) ? strtoupper(trim($number)) : $number,
                'manager_employee_id' => $manager === '' ? null : $manager,
            ]);

            return;
        }

        $email = $this->input('login_email');

        $this->merge([
            'login_email' => is_string($email) ? strtolower(trim($email)) : $email,
            'invite_now' => $this->boolean('invite_now'),
            'role' => 'Employee',
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ((int) $this->route('step') !== 2) {
                return;
            }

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

            if (! empty($data['job_position_id'])
                && ! JobPosition::query()->whereKey($data['job_position_id'])->whereNull('archived_at')->exists()) {
                $validator->errors()->add('job_position_id', 'Jabatan tidak valid.');
            }

            if (! empty($data['job_level_id'])
                && ! JobLevel::query()->whereKey($data['job_level_id'])->whereNull('archived_at')->exists()) {
                $validator->errors()->add('job_level_id', 'Job level tidak valid.');
            }

            $managerId = $data['manager_employee_id'] ?? null;

            if (is_string($managerId) && $managerId !== '' && ManagerCycleGuard::wouldCycle(null, $managerId)) {
                $validator->errors()->add('manager_employee_id', 'Atasan tidak boleh membentuk siklus.');
            }
        });
    }
}
