<?php

namespace App\Domain\Attendance;

use App\Domain\Attendance\Exceptions\ScheduleConflictException;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Backend schedule assignment CRUD (AC-P05-9).
 *
 * One row per employee/work date: assigning a different shift updates the same
 * row and status. Cancellation is a status change, never a hard delete.
 */
final class ScheduleService
{
    public function __construct(private readonly AuditService $audit) {}

    public function assign(
        Employee $employee,
        Shift $shift,
        string $workDate,
        Membership $actor,
    ): ScheduleAssignment {
        $tenantId = (string) TenantContext::tenantId();

        if ($employee->tenant_id !== $tenantId || $shift->tenant_id !== $tenantId) {
            throw new InvalidArgumentException('Karyawan atau shift bukan milik tenant aktif.');
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $workDate);
        } catch (\Throwable) {
            $parsed = null;
        }

        if (! $parsed instanceof CarbonImmutable || $parsed->format('Y-m-d') !== $workDate) {
            throw ValidationException::withMessages([
                'work_date' => ['Tanggal kerja tidak valid (format YYYY-MM-DD).'],
            ]);
        }

        try {
            return DB::transaction(function () use ($tenantId, $employee, $shift, $workDate, $actor): ScheduleAssignment {
                $row = ScheduleAssignment::query()
                    ->forTenant($tenantId)
                    ->where('employee_id', $employee->id)
                    ->whereIn('work_date', $this->workDateValues($workDate))
                    ->lockForUpdate()
                    ->first();

                if (! $row instanceof ScheduleAssignment) {
                    $row = new ScheduleAssignment;
                    $row->forceFill([
                        'tenant_id' => $tenantId,
                        'employee_id' => $employee->id,
                        'work_date' => $workDate,
                    ]);
                }

                $row->forceFill([
                    'shift_id' => $shift->id,
                    'status' => ScheduleAssignment::STATUS_SCHEDULED,
                ])->save();

                $this->audit->recordSuccess(new AuditContext(
                    action: 'attendance.schedule.assign',
                    tenantId: $tenantId,
                    actorMembershipId: $actor->id,
                    entityType: 'schedule_assignment',
                    entityId: $row->id,
                    changedFields: ['shift_id', 'work_date', 'status'],
                ));

                return $row;
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ScheduleConflictException;
            }

            throw $exception;
        }
    }

    public function changeStatus(
        ScheduleAssignment $assignment,
        string $status,
        Membership $actor,
    ): ScheduleAssignment {
        if (! in_array($status, [
            ScheduleAssignment::STATUS_SCHEDULED,
            ScheduleAssignment::STATUS_CHANGED,
            ScheduleAssignment::STATUS_CANCELLED,
        ], true)) {
            throw new InvalidArgumentException('Status jadwal tidak valid.');
        }

        $tenantId = (string) TenantContext::tenantId();

        return DB::transaction(function () use ($assignment, $status, $tenantId, $actor): ScheduleAssignment {
            $assignment->forceFill(['status' => $status])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'attendance.schedule.status',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'schedule_assignment',
                entityId: $assignment->id,
                changedFields: ['status'],
            ));

            return $assignment;
        });
    }

    /**
     * @return list<string>
     */
    private function workDateValues(string $workDate): array
    {
        return [$workDate, $workDate.' 00:00:00'];
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');

        return in_array($sqlState, ['23000', '23505'], true)
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}
