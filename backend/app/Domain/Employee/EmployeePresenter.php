<?php

namespace App\Domain\Employee;

use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Server-side DTO builder for T11 screens (contract §2).
 *
 * Private keys are omitted entirely when the actor is not allowed to see them
 * (`private` absent, not null). NIK/NPWP are masked in the DTO for employee
 * self-access; the full value is never sent to the view and hidden with CSS.
 * No payroll/salary/bank/tax field exists here.
 */
final class EmployeePresenter
{
    /**
     * @return array<string, mixed>
     */
    public function directoryRow(Employee $employee, bool $canEdit): array
    {
        $assignment = $this->currentAssignmentModel($employee);
        $status = EmployeeReferenceData::STATUS_MAP[$employee->status]
            ?? ['value' => $employee->status, 'label' => ucfirst($employee->status), 'tone' => 'neutral'];

        $actions = [
            [
                'label' => 'Lihat',
                'href' => route('employees.show', $employee),
                'icon' => 'chevron-right',
                'srSuffix' => $employee->full_name,
            ],
        ];

        if ($canEdit && $employee->status !== 'terminated') {
            $actions[] = [
                'label' => 'Edit',
                'href' => route('employees.edit', $employee),
                'icon' => 'file',
                'srSuffix' => $employee->full_name,
            ];
        }

        return [
            'id' => $employee->id,
            'cells' => [
                'name' => [
                    'text' => $employee->full_name,
                    'meta' => $employee->employee_number,
                ],
                'org_unit' => [
                    'text' => $assignment !== null ? $assignment->orgUnit->name : '—',
                    'meta' => $assignment?->orgUnit->type,
                ],
                'job_position' => [
                    'text' => $assignment !== null ? $assignment->jobPosition->name : '—',
                    'meta' => $assignment?->jobLevel?->name,
                ],
                'status' => [
                    'badge' => [
                        'status' => $status['tone'],
                        'label' => $status['label'],
                    ],
                ],
                'join_date' => [
                    'text' => $this->date($employee->join_date),
                ],
            ],
            'actions' => $actions,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function directoryColumns(string $sortKey, string $direction): array
    {
        $sorted = static fn (string $key): ?string => $key === $sortKey ? $direction : null;

        return [
            ['key' => 'name', 'label' => 'Nama / Nomor', 'sortable' => true, 'sort_key' => 'full_name', 'sorted' => $sorted('full_name')],
            ['key' => 'org_unit', 'label' => 'Unit / Branch', 'sortable' => true, 'sort_key' => 'org_unit', 'sorted' => $sorted('org_unit')],
            ['key' => 'job_position', 'label' => 'Jabatan / Level', 'sortable' => true, 'sort_key' => 'job_position', 'sorted' => $sorted('job_position')],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'sort_key' => 'status', 'sorted' => $sorted('status')],
            ['key' => 'join_date', 'label' => 'Tanggal Bergabung', 'sortable' => true, 'sort_key' => 'join_date', 'sorted' => $sorted('join_date')],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Employee $employee, Membership $membership, bool $viewPrivate, bool $viewHistory): array
    {
        $assignment = $this->currentAssignmentModel($employee);
        $status = EmployeeReferenceData::STATUS_MAP[$employee->status]
            ?? ['value' => $employee->status, 'label' => ucfirst($employee->status), 'tone' => 'neutral'];

        $detail = [
            'id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'full_name' => $employee->full_name,
            'status' => $status,
            'join_date' => $this->date($employee->join_date),
            'end_date' => $this->date($employee->end_date),
            'org_unit' => $this->ref($assignment?->orgUnit?->name, $assignment?->org_unit_id),
            'job_position' => $this->ref($assignment?->jobPosition?->name, $assignment?->job_position_id),
            'job_level' => $this->ref($assignment?->jobLevel?->name, $assignment?->job_level_id),
            'grade' => $this->ref($assignment?->grade?->name, $assignment?->grade_id),
            'manager' => $this->ref($assignment?->manager?->full_name, $assignment?->manager_employee_id),
            'version' => (int) $employee->version,
            'created_at' => $this->timestamp($employee->created_at),
            'updated_at' => $this->timestamp($employee->updated_at),
        ];

        if ($viewPrivate) {
            $self = $this->isSelf($membership, $employee);
            $detail['private'] = $this->privateFields($employee->privateProfile, $self);
        }

        return $detail;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentAssignment(Employee $employee): ?array
    {
        $assignment = $this->currentAssignmentModel($employee);

        return $assignment !== null ? $this->assignment($assignment) : null;
    }

    public function currentAssignmentModel(Employee $employee): ?EmploymentAssignment
    {
        if ($employee->relationLoaded('assignments')) {
            $today = TenantContext::today();
            $assignment = $employee->assignments
                ->filter(static fn (EmploymentAssignment $item): bool => $item->isEffectiveOn($today))
                ->sortByDesc(static fn (EmploymentAssignment $item): string => $item->effective_from?->toDateString() ?? '')
                ->first();

            return $assignment instanceof EmploymentAssignment ? $assignment : null;
        }

        return EmploymentAssignment::query()
            ->where('employee_id', $employee->id)
            ->effectiveOn(TenantContext::today())
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function assignment(EmploymentAssignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'effective_from' => $this->date($assignment->effective_from),
            'effective_to' => $this->date($assignment->effective_to),
            'org_unit' => [
                'id' => $assignment->org_unit_id,
                'name' => $assignment->org_unit_name ?: $assignment->orgUnit->name,
            ],
            'job_position' => [
                'id' => $assignment->job_position_id,
                'name' => $assignment->job_position_name ?: $assignment->jobPosition->name,
            ],
            'job_level' => $assignment->job_level_id !== null ? [
                'id' => $assignment->job_level_id,
                'name' => $assignment->job_level_name ?: $assignment->jobLevel?->name,
            ] : null,
            'grade' => $assignment->grade_id !== null ? [
                'id' => $assignment->grade_id,
                'name' => $assignment->grade_name ?: $assignment->grade?->name,
            ] : null,
            'manager' => $assignment->manager_employee_id !== null ? [
                'id' => $assignment->manager_employee_id,
                'name' => $assignment->manager_name ?: $assignment->manager?->full_name,
            ] : null,
            'snapshots' => [
                'org_unit_name' => $assignment->org_unit_name,
                'job_position_name' => $assignment->job_position_name,
                'job_level_name' => $assignment->job_level_name,
                'grade_name' => $assignment->grade_name,
                'manager_name' => $assignment->manager_name,
            ],
            'created_at' => $this->timestamp($assignment->created_at),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function assignmentHistory(Employee $employee): array
    {
        return EmploymentAssignment::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('effective_from')
            ->get()
            ->map(fn (EmploymentAssignment $assignment): array => $this->assignment($assignment))
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function account(Employee $employee): ?array
    {
        $membership = Membership::query()
            ->where('tenant_id', TenantContext::tenantId())
            ->where('employee_id', $employee->id)
            ->first();

        if (! $membership instanceof Membership) {
            return null;
        }

        $invitation = Invitation::query()
            ->where('membership_id', $membership->id)
            ->orderByDesc('created_at')
            ->first();

        $status = match (true) {
            $membership->status === 'active' => ['value' => 'active', 'label' => 'Aktif', 'tone' => 'success'],
            $membership->status === 'inactive' => ['value' => 'inactive', 'label' => 'Nonaktif', 'tone' => 'warning'],
            $invitation?->status === 'invited' => ['value' => 'invited', 'label' => 'Diundang', 'tone' => 'accent'],
            default => ['value' => 'pending', 'label' => 'Menunggu', 'tone' => 'neutral'],
        };

        return [
            'status' => $status,
            'login_email' => $membership->user->email,
            'membership_status' => $membership->status,
            'invitation_status' => $invitation?->status,
            'invitation_expires_at' => $invitation?->expires_at?->toIso8601String(),
            'invitation_created_at' => $invitation?->created_at?->toIso8601String(),
            'invitation_id' => $invitation?->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function privateFields(?EmployeePrivate $private, bool $mask): array
    {
        $nik = $private?->nik_encrypted;
        $npwp = $private?->npwp_encrypted;

        return [
            'birth_date' => $this->date($private?->birth_date),
            'birth_place' => $private?->birth_place,
            'gender' => $this->labelled($private?->gender, EmployeeReferenceData::GENDER_LABELS),
            'marital_status' => $this->labelled($private?->marital_status, EmployeeReferenceData::MARITAL_LABELS),
            'religion' => $this->labelled($private?->religion, EmployeeReferenceData::RELIGION_LABELS),
            'phone' => $private?->phone,
            'email' => $private?->email,
            'address' => $private?->address,
            'emergency_contact' => $this->emergencyContact($private),
            'nik' => [
                'value' => $this->maskValue($nik, $mask),
                'masked' => $mask,
            ],
            'npwp' => [
                'value' => $this->maskValue($npwp, $mask),
                'masked' => $mask,
            ],
        ];
    }

    /**
     * @return array{name:string|null,phone:string|null}|null
     */
    private function emergencyContact(?EmployeePrivate $private): ?array
    {
        $contact = $private?->emergency_contact;

        if (! is_array($contact)) {
            return null;
        }

        $name = isset($contact['name']) ? (string) $contact['name'] : null;
        $phone = isset($contact['phone']) ? (string) $contact['phone'] : null;

        if (($name === null || $name === '') && ($phone === null || $phone === '')) {
            return null;
        }

        return ['name' => $name, 'phone' => $phone];
    }

    /**
     * @param  array<string, string>  $labels
     * @return array{value:string,label:string}|null
     */
    private function labelled(?string $value, array $labels): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        return [
            'value' => $value,
            'label' => $labels[$value] ?? ucfirst($value),
        ];
    }

    private function maskValue(?string $value, bool $mask): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! $mask) {
            return $value;
        }

        $lastFour = substr($value, -4);

        return str_repeat('•', max(0, strlen($value) - 4)).$lastFour;
    }

    /**
     * @return array{id:string,name:string|null}|null
     */
    private function ref(?string $name, ?string $id): ?array
    {
        if ($id === null) {
            return null;
        }

        return ['id' => $id, 'name' => $name];
    }

    private function isSelf(Membership $membership, Employee $employee): bool
    {
        return is_string($membership->employee_id) && $membership->employee_id === $employee->id;
    }

    private function date(CarbonInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value)->toDateString();
    }

    private function timestamp(CarbonInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value)->toIso8601String();
    }
}
