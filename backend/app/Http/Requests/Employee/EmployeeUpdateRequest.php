<?php

namespace App\Http\Requests\Employee;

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

    /** @var list<string> */
    private const PRIVATE_FIELDS = [
        'birth_date',
        'birth_place',
        'gender',
        'marital_status',
        'religion',
        'nik',
        'npwp',
        'phone',
        'personal_email',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
    ];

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
        $employment = WizardRules::updateEmploymentRules(
            TenantContext::today(),
            $employee instanceof Employee ? $employee->id : '',
        );

        // The edit screen never changes assignment/history (contract §2.5/§3.5).
        // Assignment transfer is a separate route/service, so org/job/level/grade
        // and manager must not be required by the core/private update payload.
        unset(
            $employment['org_unit_id'],
            $employment['job_position_id'],
            $employment['job_level_id'],
            $employment['grade_id'],
            $employment['manager_employee_id'],
        );

        $personal = WizardRules::personalRules(TenantContext::today());

        // A caller may manage employees without seeing private data. In that
        // case private keys are not validated, so `validated()` omits them and
        // the mutation service preserves the stored values instead of nulling.
        if (! $employee instanceof Employee || ! $this->canWritePrivate($employee)) {
            foreach (self::PRIVATE_FIELDS as $field) {
                unset($personal[$field]);
            }
        }

        return array_merge($personal, $employment);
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

    private function canWritePrivate(Employee $employee): bool
    {
        $user = $this->user();

        return $user !== null && app(EmployeePolicy::class)->viewPrivate($user, $employee);
    }

    private function employee(): ?Employee
    {
        $id = $this->route('employee');

        return is_string($id) ? Employee::query()->whereKey($id)->first() : null;
    }
}
