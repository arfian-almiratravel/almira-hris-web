<?php

namespace App\Domain\Employee;

use App\Models\Employee;
use App\Models\Grade;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Single source of truth for T11 validation (contract §3). Form Requests and
 * the wizard commit reuse these rules so a draft cannot be replayed with a
 * weaker rule set at commit time.
 */
final class WizardRules
{
    public const GENDERS = ['male', 'female', 'other'];

    public const MARITAL_STATUSES = ['single', 'married', 'divorced', 'widowed'];

    public const RELIGIONS = ['islam', 'christian', 'catholic', 'hindu', 'buddhist', 'confucian', 'other'];

    public const EMPLOYEE_STATUSES = ['active', 'inactive'];

    public const EMPLOYEE_NUMBER_PATTERN = '/^[A-Z0-9._-]+$/';

    public const MASTER_CODE_PATTERN = '/^[A-Z0-9._-]+$/';

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function personalRules(string $today): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'birth_date' => ['required', 'date', 'before_or_equal:'.$today],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(self::GENDERS)],
            'marital_status' => ['nullable', Rule::in(self::MARITAL_STATUSES)],
            'religion' => ['nullable', Rule::in(self::RELIGIONS)],
            'nik' => ['nullable', 'string', 'max:32'],
            'npwp' => ['nullable', 'string', 'max:32'],
            'phone' => ['nullable', 'string', 'max:30'],
            'personal_email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150', 'required_with:emergency_contact_phone'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30', 'required_with:emergency_contact_name'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function employmentRules(string $today, ?string $ignoreEmployeeId = null): array
    {
        return [
            'employee_number' => [
                'required',
                'string',
                'max:50',
                'regex:'.self::EMPLOYEE_NUMBER_PATTERN,
                self::uniqueEmployeeNumberRule($ignoreEmployeeId),
            ],
            'join_date' => ['required', 'date'],
            'status' => ['required', Rule::in(self::EMPLOYEE_STATUSES)],
            'org_unit_id' => [
                'required',
                'string',
                'size:26',
                self::masterExistsRule(OrgUnit::class, false),
            ],
            'job_position_id' => [
                'required',
                'string',
                'size:26',
                self::masterExistsRule(JobPosition::class, true),
            ],
            'job_level_id' => [
                'nullable',
                'string',
                'size:26',
                self::masterExistsRule(JobLevel::class, true),
            ],
            'grade_id' => [
                'nullable',
                'string',
                'size:26',
                self::masterExistsRule(Grade::class, true),
            ],
            'manager_employee_id' => ['nullable', 'string', 'size:26', self::managerRule($ignoreEmployeeId)],
            'effective_from' => ['required', 'date', 'after_or_equal:join_date'],
            'effective_to' => ['nullable', 'date', 'after:effective_from'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function updateEmploymentRules(string $today, string $employeeId): array
    {
        $rules = self::employmentRules($today, $employeeId);
        unset($rules['effective_from'], $rules['effective_to']);

        $rules['end_date'] = ['nullable', 'date', 'after_or_equal:join_date'];
        $rules['version'] = ['required', 'integer', 'min:1'];
        $rules['reason'] = ['nullable', 'string', 'max:200'];

        return $rules;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function assignmentRules(string $today, string $employeeId): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'effective_from' => ['required', 'date', 'after_or_equal:'.$today],
            'effective_to' => ['nullable', 'date', 'after:effective_from'],
            'org_unit_id' => [
                'required',
                'string',
                'size:26',
                self::masterExistsRule(OrgUnit::class, false),
            ],
            'job_position_id' => [
                'required',
                'string',
                'size:26',
                self::masterExistsRule(JobPosition::class, true),
            ],
            'job_level_id' => [
                'nullable',
                'string',
                'size:26',
                self::masterExistsRule(JobLevel::class, true),
            ],
            'grade_id' => [
                'nullable',
                'string',
                'size:26',
                self::masterExistsRule(Grade::class, true),
            ],
            'manager_employee_id' => ['nullable', 'string', 'size:26', self::managerRule($employeeId)],
            'reason' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function accountRules(): array
    {
        return [
            'login_email' => ['required', 'email', 'max:190'],
            'invite_now' => ['sometimes', 'boolean'],
            'role' => ['sometimes', 'string', Rule::in(['Employee'])],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function commitRules(): array
    {
        return [
            'commit_token' => ['required', 'string', 'max:64'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function archiveRules(string $today, ?string $joinDate): array
    {
        $after = $joinDate !== null ? 'after_or_equal:'.$joinDate : 'date';

        return [
            'reason' => ['required', 'string', 'max:200'],
            'effective_date' => array_values(array_filter([
                'required',
                'date',
                $joinDate !== null ? $after : null,
                'before_or_equal:'.$today,
            ])),
            'version' => ['required', 'integer', 'min:1'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function invitationRules(): array
    {
        return [
            'email' => ['required', 'email', 'max:190'],
            'resend' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Case-insensitive uniqueness per tenant. The MySQL unique index is also
     * case-insensitive under utf8mb4_unicode_ci, but SQLite is not, so the
     * rule enforces the same behaviour in every environment.
     *
     * @return \Closure(string, mixed, \Closure(string): void): void
     */
    public static function uniqueEmployeeNumberRule(?string $ignoreEmployeeId = null): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($ignoreEmployeeId): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $tenantId = TenantContext::tenantId();

            if ($tenantId === null) {
                $fail('Nomor karyawan wajib dan sudah digunakan di tenant ini.');

                return;
            }

            $query = Employee::query()
                ->forTenant($tenantId)
                ->whereRaw('LOWER(employee_number) = ?', [mb_strtolower($value)]);

            if ($ignoreEmployeeId !== null) {
                $query->whereKeyNot($ignoreEmployeeId);
            }

            if ($query->exists()) {
                $fail('Nomor karyawan wajib dan sudah digunakan di tenant ini.');
            }
        };
    }

    /**
     * @param  class-string<Model>  $model
     * @return \Closure(string, mixed, \Closure(string): void): void
     */
    public static function masterExistsRule(string $model, bool $mustNotBeArchived): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($model, $mustNotBeArchived): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $tenantId = TenantContext::tenantId();

            if ($tenantId === null) {
                $fail('Data master tidak valid.');

                return;
            }

            $query = $model::query()->where('tenant_id', $tenantId)->whereKey($value);

            if ($mustNotBeArchived) {
                $query->whereNull('archived_at');
            }

            if (! $query->exists()) {
                $fail('Data master tidak valid.');
            }
        };
    }

    public static function managerRule(?string $ignoreEmployeeId = null): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($ignoreEmployeeId): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! is_string($value)) {
                $fail('Atasan tidak valid.');

                return;
            }

            if ($ignoreEmployeeId !== null && $value === $ignoreEmployeeId) {
                $fail('Atasan tidak boleh diri sendiri.');

                return;
            }

            $tenantId = TenantContext::tenantId();

            if ($tenantId === null) {
                $fail('Atasan tidak valid.');

                return;
            }

            $manager = Employee::query()
                ->forTenant($tenantId)
                ->whereKey($value)
                ->where('status', 'active')
                ->exists();

            if (! $manager) {
                $fail('Atasan tidak valid.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'full_name.required' => 'Nama lengkap wajib diisi.',
            'full_name.max' => 'Nama lengkap maksimal 150 karakter.',
            'birth_date.required' => 'Tanggal lahir wajib dan tidak boleh di masa depan.',
            'birth_date.before_or_equal' => 'Tanggal lahir wajib dan tidak boleh di masa depan.',
            'birth_date.date' => 'Tanggal lahir wajib dan tidak boleh di masa depan.',
            'birth_place.max' => 'Tempat lahir maksimal 100 karakter.',
            'gender.in' => 'Pilihan jenis kelamin tidak valid.',
            'marital_status.in' => 'Status perkawinan tidak valid.',
            'religion.in' => 'Agama tidak valid.',
            'nik.max' => 'NIK maksimal 32 karakter.',
            'npwp.max' => 'NPWP maksimal 32 karakter.',
            'phone.max' => 'Nomor telepon maksimal 30 karakter.',
            'personal_email.email' => 'Format email pribadi tidak valid.',
            'personal_email.max' => 'Format email pribadi tidak valid.',
            'address.max' => 'Alamat maksimal 1000 karakter.',
            'emergency_contact_name.max' => 'Nama kontak darurat maksimal 150 karakter.',
            'emergency_contact_name.required_with' => 'Nama kontak darurat wajib jika telepon diisi.',
            'emergency_contact_phone.max' => 'Telepon kontak darurat maksimal 30 karakter.',
            'emergency_contact_phone.required_with' => 'Telepon kontak darurat wajib jika nama diisi.',
            'employee_number.required' => 'Nomor karyawan wajib dan sudah digunakan di tenant ini.',
            'employee_number.max' => 'Nomor karyawan maksimal 50 karakter.',
            'employee_number.regex' => 'Nomor karyawan hanya boleh huruf besar, angka, titik, garis bawah, atau tanda hubung.',
            'join_date.required' => 'Tanggal bergabung wajib diisi.',
            'join_date.date' => 'Tanggal bergabung wajib diisi.',
            'status.required' => 'Status karyawan tidak valid.',
            'status.in' => 'Status karyawan tidak valid.',
            'org_unit_id.required' => 'Unit organisasi wajib dipilih.',
            'org_unit_id.size' => 'Unit organisasi wajib dipilih.',
            'job_position_id.required' => 'Jabatan wajib dipilih.',
            'job_position_id.size' => 'Jabatan wajib dipilih.',
            'job_level_id.size' => 'Job level tidak valid.',
            'grade_id.size' => 'Grade tidak valid.',
            'manager_employee_id.size' => 'Atasan tidak valid.',
            'effective_from.required' => 'Tanggal efektif wajib diisi.',
            'effective_from.after_or_equal' => 'Tanggal efektif harus setelah/sama dengan tanggal bergabung.',
            'effective_to.after' => 'Tanggal akhir harus setelah tanggal efektif.',
            'end_date.after_or_equal' => 'Tanggal berakhir harus setelah/sama dengan tanggal bergabung.',
            'login_email.required' => 'Email login wajib dan valid.',
            'login_email.email' => 'Email login wajib dan valid.',
            'login_email.max' => 'Email login wajib dan valid.',
            'commit_token.required' => 'Token commit tidak valid. Muat ulang wizard.',
            'confirm.accepted' => 'Konfirmasi wajib dicentang.',
            'reason.required' => 'Alasan wajib diisi.',
            'reason.max' => 'Alasan maksimal 200 karakter.',
            'effective_date.required' => 'Tanggal efektif wajib diisi.',
            'effective_date.after_or_equal' => 'Tanggal efektif tidak boleh sebelum tanggal bergabung.',
            'effective_date.before_or_equal' => 'Tanggal efektif tidak boleh melewati hari ini.',
            'version.required' => 'Versi data wajib diisi.',
            'version.integer' => 'Versi data tidak valid.',
            'version.min' => 'Versi data tidak valid.',
            'email.required' => 'Email login wajib dan valid.',
            'email.email' => 'Email login wajib dan valid.',
            'email.max' => 'Email login wajib dan valid.',
        ];
    }

    public static function confirmed(): string
    {
        return 'Konfirmasi wajib dicentang.';
    }
}
