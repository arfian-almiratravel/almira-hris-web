<?php

namespace App\Domain\Attendance;

use App\Models\Membership;
use App\Models\Shift;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Backend shift master CRUD (AC-P05-9). There is deliberately no UI route for
 * this in T13-FE; the service is the authoritative backend path.
 */
final class ShiftService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Membership $actor): Shift
    {
        $tenantId = (string) TenantContext::tenantId();

        $payload = $this->normalize($data);
        $payload['tenant_id'] = $tenantId;

        return DB::transaction(function () use ($payload, $tenantId, $actor): Shift {
            $shift = new Shift;
            $shift->forceFill($payload)->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'attendance.shift.create',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'shift',
                entityId: $shift->id,
                changedFields: ['name', 'start_time', 'end_time', 'spans_next_day', 'break_minutes'],
            ));

            return $shift;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Shift $shift, array $data, Membership $actor): Shift
    {
        $tenantId = (string) TenantContext::tenantId();
        $payload = $this->normalize($data);

        return DB::transaction(function () use ($shift, $payload, $tenantId, $actor): Shift {
            $shift->forceFill($payload)->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'attendance.shift.update',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'shift',
                entityId: $shift->id,
                changedFields: array_keys($payload),
            ));

            return $shift;
        });
    }

    public function archive(Shift $shift, Membership $actor): Shift
    {
        $tenantId = (string) TenantContext::tenantId();

        return DB::transaction(function () use ($shift, $tenantId, $actor): Shift {
            $shift->forceFill(['archived_at' => now()])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'attendance.shift.archive',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'shift',
                entityId: $shift->id,
                changedFields: ['archived_at'],
            ));

            return $shift;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $start = AttendanceCalendar::localTime((string) ($data['start_time'] ?? ''));
        $end = AttendanceCalendar::localTime((string) ($data['end_time'] ?? ''));
        $breakMinutes = (int) ($data['break_minutes'] ?? 0);
        $effectiveFrom = (string) ($data['effective_from'] ?? '');

        if ($start === '' || $end === '') {
            throw new InvalidArgumentException('Jam mulai dan selesai shift wajib diisi.');
        }

        if ($breakMinutes < 0) {
            throw new InvalidArgumentException('Break shift tidak boleh negatif.');
        }

        if ($effectiveFrom === '') {
            throw new InvalidArgumentException('Tanggal efektif shift wajib diisi.');
        }

        return [
            'name' => (string) ($data['name'] ?? ''),
            'start_time' => $start,
            'end_time' => $end,
            'spans_next_day' => $end <= $start,
            'break_minutes' => $breakMinutes,
            'effective_from' => $effectiveFrom,
            'effective_to' => $data['effective_to'] ?? null,
        ];
    }
}
