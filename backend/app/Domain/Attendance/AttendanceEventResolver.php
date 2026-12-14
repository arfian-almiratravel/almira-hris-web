<?php

namespace App\Domain\Attendance;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\TenantContext;
use Illuminate\Support\Collection;

/**
 * Resolves the effective attendance events after applied corrections.
 *
 * A correction never mutates the original event. For `void`, the applied
 * correction marks the original event as voided; list/clock/correction views
 * and clock pairing must ignore that original event.
 */
final class AttendanceEventResolver
{
    /**
     * @param  list<string>  $employeeIds
     * @return list<string>
     */
    public function voidedEventIds(array $employeeIds, string $dateFrom, string $dateTo): array
    {
        if ($employeeIds === []) {
            return [];
        }

        return AttendanceCorrection::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', '>=', $dateFrom)
            ->whereDate('work_date', '<=', $dateTo)
            ->where('correction_type', AttendanceCorrection::TYPE_VOID)
            ->whereIn('status', [AttendanceCorrection::STATUS_APPLIED, AttendanceCorrection::STATUS_APPROVED])
            ->whereNotNull('attendance_event_id')
            ->pluck('attendance_event_id')
            ->all();
    }

    /**
     * @return Collection<int, AttendanceEvent>
     */
    public function effectiveEvents(string $employeeId, string $workDate): Collection
    {
        $voided = $this->voidedEventIds([$employeeId], $workDate, $workDate);

        return AttendanceEvent::query()
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', $workDate)
            ->when($voided !== [], fn ($query) => $query->whereNotIn('id', $voided))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<string>  $employeeIds
     * @return Collection<int, AttendanceEvent>
     */
    public function effectiveEventsForRange(array $employeeIds, string $dateFrom, string $dateTo): Collection
    {
        if ($employeeIds === []) {
            return collect();
        }

        $voided = $this->voidedEventIds($employeeIds, $dateFrom, $dateTo);

        return AttendanceEvent::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', '>=', $dateFrom)
            ->whereDate('work_date', '<=', $dateTo)
            ->when($voided !== [], fn ($query) => $query->whereNotIn('id', $voided))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function isVoided(string $eventId): bool
    {
        return AttendanceCorrection::query()
            ->forTenant((string) TenantContext::tenantId())
            ->where('attendance_event_id', $eventId)
            ->where('correction_type', AttendanceCorrection::TYPE_VOID)
            ->whereIn('status', [AttendanceCorrection::STATUS_APPLIED, AttendanceCorrection::STATUS_APPROVED])
            ->exists();
    }
}
