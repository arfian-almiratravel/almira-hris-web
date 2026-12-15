<?php

namespace App\Domain\Employee;

use App\Domain\Employee\Exceptions\ConflictException;
use App\Domain\Employee\Exceptions\StaleVersionException;
use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\Grade;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Employee update/archive and effective-dated assignment transfer
 * (contract §3.5/§3.6/§3.8).
 *
 * Every mutation locks the employee row, verifies the optimistic version, and
 * writes the audit row in the same transaction. Assignments are never edited
 * in place: a transfer closes the open row and opens a new one with snapshots.
 */
final class EmployeeMutationService
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, array $data, Membership $actor): Employee
    {
        return DB::transaction(function () use ($employee, $data, $actor): Employee {
            $locked = $this->lockEmployee($employee);

            if ((int) $locked->version !== (int) $data['version']) {
                throw $this->stale($locked, route('employees.edit', $locked));
            }

            if ($locked->status === 'terminated') {
                throw new ConflictException('Karyawan terminated tidak dapat diedit.');
            }

            $number = strtoupper(trim((string) $data['employee_number']));

            $duplicate = Employee::query()
                ->forTenant((string) TenantContext::tenantId())
                ->whereRaw('LOWER(employee_number) = ?', [mb_strtolower($number)])
                ->whereKeyNot($locked->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'employee_number' => ['Nomor karyawan wajib dan sudah digunakan di tenant ini.'],
                ]);
            }

            $status = (string) $data['status'];
            $reason = trim((string) ($data['reason'] ?? ''));

            if ($status !== $locked->status && $reason === '') {
                throw ValidationException::withMessages([
                    'reason' => ['Alasan wajib diisi jika status berubah.'],
                ]);
            }

            if ($status !== 'terminated' && ! empty($data['end_date'])) {
                throw ValidationException::withMessages([
                    'end_date' => ['Tanggal berakhir hanya untuk karyawan terminated.'],
                ]);
            }

            $locked->forceFill([
                'employee_number' => $number,
                'full_name' => trim((string) $data['full_name']),
                'status' => $status,
                'join_date' => $data['join_date'],
                'end_date' => $data['end_date'] ?? null,
                'version' => (int) $locked->version + 1,
            ])->save();

            // Private fields are written only when the caller was allowed to
            // validate them (Form Request drops the keys without
            // employee.view.private). Absent keys must preserve stored values,
            // never null them out.
            $privateColumns = [
                'birth_date' => 'birth_date',
                'birth_place' => 'birth_place',
                'gender' => 'gender',
                'marital_status' => 'marital_status',
                'religion' => 'religion',
                'nik' => 'nik_encrypted',
                'npwp' => 'npwp_encrypted',
                'phone' => 'phone',
                'personal_email' => 'email',
                'address' => 'address',
            ];
            $hasEmergency = array_key_exists('emergency_contact_name', $data)
                || array_key_exists('emergency_contact_phone', $data);
            $privateAttributes = [];

            foreach ($privateColumns as $key => $column) {
                if (array_key_exists($key, $data)) {
                    $privateAttributes[$column] = $data[$key];
                }
            }

            if ($hasEmergency) {
                $privateAttributes['emergency_contact'] = $this->emergencyArray($data);
            }

            if ($privateAttributes !== []) {
                $private = EmployeePrivate::query()
                    ->where('employee_id', $locked->id)
                    ->first() ?? new EmployeePrivate;

                $private->forceFill(array_merge([
                    'tenant_id' => $locked->tenant_id,
                    'employee_id' => $locked->id,
                ], $privateAttributes))->save();
            }

            $this->audit->recordSuccess(new AuditContext(
                action: 'employee.update',
                tenantId: (string) $locked->tenant_id,
                actorMembershipId: (string) $actor->id,
                entityType: 'employee',
                entityId: $locked->id,
                correlationId: $this->correlationId(),
                changedFields: [
                    'employee_number', 'full_name', 'status', 'join_date', 'end_date',
                    'birth_date', 'gender', 'marital_status', 'religion', 'phone',
                    'personal_email', 'address', 'emergency_contact', 'nik', 'npwp',
                    'reason',
                ],
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            ));

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function archive(Employee $employee, array $data, Membership $actor): Employee
    {
        return DB::transaction(function () use ($employee, $data, $actor): Employee {
            $locked = $this->lockEmployee($employee);

            if ((int) $locked->version !== (int) $data['version']) {
                throw $this->stale($locked, route('employees.show', $locked));
            }

            if ($locked->status === 'terminated') {
                throw new ConflictException('Karyawan sudah diarsipkan.');
            }

            $effectiveDate = (string) $data['effective_date'];
            $joinDate = $locked->join_date?->toDateString();

            if ($joinDate !== null && $effectiveDate < $joinDate) {
                throw ValidationException::withMessages([
                    'effective_date' => ['Tanggal efektif tidak boleh sebelum tanggal bergabung.'],
                ]);
            }

            if ($effectiveDate > TenantContext::today()) {
                throw ValidationException::withMessages([
                    'effective_date' => ['Tanggal efektif tidak boleh melewati hari ini.'],
                ]);
            }

            $active = EmploymentAssignment::query()
                ->where('employee_id', $locked->id)
                ->whereNull('effective_to')
                ->orderByDesc('effective_from')
                ->lockForUpdate()
                ->first();

            if ($active instanceof EmploymentAssignment) {
                if ($active->effective_from->toDateString() > $effectiveDate) {
                    throw new ConflictException('Assignment aktif dimulai setelah tanggal arsip. Periksa kembali data.');
                }

                $active->forceFill(['effective_to' => $effectiveDate])->save();
            }

            $locked->forceFill([
                'status' => 'terminated',
                'end_date' => $effectiveDate,
                'version' => (int) $locked->version + 1,
            ])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'employee.archive',
                tenantId: (string) $locked->tenant_id,
                actorMembershipId: (string) $actor->id,
                entityType: 'employee',
                entityId: $locked->id,
                correlationId: $this->correlationId(),
                changedFields: ['status', 'end_date', 'assignment_effective_to', 'reason'],
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            ));

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assign(Employee $employee, array $data, Membership $actor): EmploymentAssignment
    {
        return DB::transaction(function () use ($employee, $data, $actor): EmploymentAssignment {
            $locked = $this->lockEmployee($employee);

            if ((int) $locked->version !== (int) $data['version']) {
                throw $this->stale($locked, route('employees.show', $locked));
            }

            if ($locked->status === 'terminated') {
                throw new ConflictException('Karyawan terminated tidak dapat menerima assignment baru.');
            }

            $effectiveFrom = (string) $data['effective_from'];
            $effectiveTo = $data['effective_to'] ?? null;

            $this->assertAssignmentReferences($locked, $data, $effectiveFrom);

            $active = EmploymentAssignment::query()
                ->where('employee_id', $locked->id)
                ->whereNull('effective_to')
                ->orderByDesc('effective_from')
                ->lockForUpdate()
                ->first();

            if ($active instanceof EmploymentAssignment) {
                if ($effectiveFrom <= $active->effective_from->toDateString()) {
                    throw new ConflictException('Tanggal efektif harus setelah assignment aktif.');
                }

                $active->forceFill([
                    'effective_to' => Carbon::parse($effectiveFrom)->subDay()->toDateString(),
                ])->save();
            }

            $overlap = EmploymentAssignment::query()
                ->where('employee_id', $locked->id)
                ->where('effective_from', '<', $effectiveTo ?? '9999-12-31')
                ->where(static function ($query) use ($effectiveFrom): void {
                    $query->whereNull('effective_to')->orWhere('effective_to', '>=', $effectiveFrom);
                })
                ->exists();

            if ($overlap) {
                throw new ConflictException('Rentang assignment overlap dengan riwayat yang ada.');
            }

            $orgUnit = OrgUnit::query()->whereKey($data['org_unit_id'])->firstOrFail();
            $jobPosition = JobPosition::query()->whereKey($data['job_position_id'])->firstOrFail();
            $jobLevel = ! empty($data['job_level_id']) ? JobLevel::query()->whereKey($data['job_level_id'])->first() : null;
            $grade = ! empty($data['grade_id']) ? Grade::query()->whereKey($data['grade_id'])->first() : null;
            $manager = ! empty($data['manager_employee_id']) ? Employee::query()->whereKey($data['manager_employee_id'])->first() : null;

            $assignment = new EmploymentAssignment;
            $assignment->forceFill([
                'tenant_id' => $locked->tenant_id,
                'employee_id' => $locked->id,
                'org_unit_id' => $orgUnit->id,
                'job_position_id' => $jobPosition->id,
                'job_level_id' => $jobLevel?->id,
                'grade_id' => $grade?->id,
                'manager_employee_id' => $manager?->id,
                'org_unit_name' => $orgUnit->name,
                'job_position_name' => $jobPosition->name,
                'job_level_name' => $jobLevel?->name,
                'grade_name' => $grade?->name,
                'manager_name' => $manager?->full_name,
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo,
            ])->save();

            $locked->forceFill(['version' => (int) $locked->version + 1])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'employee.assignment.create',
                tenantId: (string) $locked->tenant_id,
                actorMembershipId: (string) $actor->id,
                entityType: 'employment_assignment',
                entityId: $assignment->id,
                correlationId: $this->correlationId(),
                changedFields: [
                    'effective_from', 'effective_to', 'org_unit_id', 'job_position_id',
                    'job_level_id', 'grade_id', 'manager_employee_id', 'reason',
                ],
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            ));

            return $assignment->refresh();
        });
    }

    /**
     * Re-check assignment references inside the transaction. Form validation
     * already covers the happy path; this blocks races where a master was
     * archived, an org unit was ineffective, or the manager changed between
     * the request and the locked write.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertAssignmentReferences(Employee $employee, array $data, string $effectiveFrom): void
    {
        $errors = [];

        $orgUnit = OrgUnit::query()
            ->whereKey($data['org_unit_id'] ?? null)
            ->whereNull('archived_at')
            ->where('effective_from', '<=', $effectiveFrom)
            ->where(static function ($query) use ($effectiveFrom): void {
                $query->whereNull('effective_to')->orWhere('effective_to', '>=', $effectiveFrom);
            })
            ->first();

        if (! $orgUnit instanceof OrgUnit) {
            $errors['org_unit_id'][] = 'Unit organisasi tidak efektif pada tanggal efektif.';
        }

        if (empty($data['job_position_id'])
            || ! JobPosition::query()->whereKey($data['job_position_id'])->whereNull('archived_at')->exists()) {
            $errors['job_position_id'][] = 'Jabatan tidak valid.';
        }

        if (! empty($data['job_level_id'])
            && ! JobLevel::query()->whereKey($data['job_level_id'])->whereNull('archived_at')->exists()) {
            $errors['job_level_id'][] = 'Job level tidak valid.';
        }

        if (! empty($data['grade_id'])
            && ! Grade::query()->whereKey($data['grade_id'])->whereNull('archived_at')->exists()) {
            $errors['grade_id'][] = 'Grade tidak valid.';
        }

        $managerId = $data['manager_employee_id'] ?? null;

        if (is_string($managerId) && $managerId !== '') {
            $manager = Employee::query()
                ->whereKey($managerId)
                ->where('status', 'active')
                ->first();

            if (! $manager instanceof Employee) {
                $errors['manager_employee_id'][] = 'Atasan tidak valid.';
            } elseif ($managerId === $employee->id || ManagerCycleGuard::wouldCycle($employee->id, $managerId)) {
                $errors['manager_employee_id'][] = 'Atasan tidak boleh membentuk siklus.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function lockEmployee(Employee $employee): Employee
    {
        $locked = Employee::query()->whereKey($employee->id)->lockForUpdate()->first();

        if (! $locked instanceof Employee) {
            abort(404);
        }

        return $locked;
    }

    private function stale(Employee $employee, string $reloadHref): StaleVersionException
    {
        return new StaleVersionException(
            currentVersion: (int) $employee->version,
            updatedAt: $employee->updated_at?->toIso8601String(),
            reloadHref: $reloadHref,
        );
    }

    /**
     * @return array{name:string|null,phone:string|null}|null
     */
    private function emergencyArray(array $data): ?array
    {
        $name = $data['emergency_contact_name'] ?? null;
        $phone = $data['emergency_contact_phone'] ?? null;

        if (($name === null || $name === '') && ($phone === null || $phone === '')) {
            return null;
        }

        return ['name' => $name, 'phone' => $phone];
    }

    private function correlationId(): ?string
    {
        $correlation = request()->attributes->get('correlation_id');

        return is_string($correlation) ? $correlation : null;
    }
}
