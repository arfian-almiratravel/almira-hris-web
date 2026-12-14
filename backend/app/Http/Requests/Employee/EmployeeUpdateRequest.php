<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\ManagerCycleGuard;
use App\Domain\Employee\WizardRules;
use App\Http\Requests\Employee\Concerns\RecordsDeniedAccess;
use App\Models\Employee;
use App\Models\TenantContext;
use App\Policies\EmployeePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class EmployeeUpdateRequest extends FormRequest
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

        if ($user === null || ! app(EmployeePolicy::class)->update($user, $employee)) {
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

        return array_merge(
            WizardRules::personalRules(TenantContext::today()),
            WizardRules::updateEmploymentRules(
                TenantContext::today(),
                $employee instanceof Employee ? $employee->id : '',
            ),
        );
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

        $clean = [
            'employee_number' => is_string($number) ? strtoupper(trim($number)) : $number,
            'manager_employee_id' => $manager === '' ? null : $manager,
        ];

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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $employee = $this->employee();

            if (! $employee instanceof Employee) {
                return;
            }

            $data = $validator->getData();
            $managerId = $data['manager_employee_id'] ?? null;

            if (is_string($managerId) && ManagerCycleGuard::wouldCycle($employee->id, $managerId)) {
                $validator->errors()->add('manager_employee_id', 'Atasan tidak boleh membentuk siklus.');
            }

            $status = (string) ($data['status'] ?? '');
            $reason = trim((string) ($data['reason'] ?? ''));

            if ($status !== '' && $status !== $employee->status && $reason === '') {
                $validator->errors()->add('reason', 'Alasan wajib diisi jika status berubah.');
            }

            if ($status !== 'terminated' && ! empty($data['end_date'])) {
                $validator->errors()->add('end_date', 'Tanggal berakhir hanya untuk karyawan terminated.');
            }
        });
    }

    private function employee(): ?Employee
    {
        $id = $this->route('employee');

        return is_string($id) ? Employee::query()->whereKey($id)->first() : null;
    }
}
