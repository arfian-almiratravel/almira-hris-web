<?php

namespace App\Domain\Attendance;

use App\Domain\Attendance\Exceptions\DuplicateClockException;
use App\Domain\Attendance\Exceptions\InvalidClockSequenceException;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\OutboxService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Web/manual/import clock ingestion (A06, AC-P05-2/3/8).
 *
 * The server always owns `occurred_at` for web clocks. `client_event_id` is
 * unique per tenant: the same key + same payload replays the first event, and
 * a different payload is a 409 conflict. Pairing rules reject clock-out
 * without clock-in and duplicate event types per employee/work date.
 */
final class ClockService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly OutboxService $outbox,
        private readonly AttendanceEventResolver $events,
    ) {}

    /**
     * Record a web clock for self or on-behalf HR/Admin.
     */
    public function clock(
        Employee $employee,
        Membership $actor,
        string $eventType,
        string $clientEventId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AttendanceEvent {
        $onBehalf = $actor->employee_id !== $employee->id;
        $source = $onBehalf ? AttendanceEvent::SOURCE_MANUAL : AttendanceEvent::SOURCE_WEB;
        $now = CarbonImmutable::now('UTC');

        return $this->record(
            employee: $employee,
            actor: $actor,
            eventType: $eventType,
            occurrence: $now,
            clientEventId: $clientEventId,
            source: $source,
            workDate: AttendanceCalendar::workDateForClock($employee->id, $now),
            externalId: null,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    /**
     * Manual HR entry / CSV import helper. `occurredAt` may be a UTC instant
     * or a tenant-local datetime string.
     */
    public function recordManual(
        Employee $employee,
        Membership $actor,
        string $eventType,
        CarbonInterface|string $occurredAt,
        ?string $workDate = null,
        ?string $clientEventId = null,
        ?string $externalId = null,
        string $source = AttendanceEvent::SOURCE_MANUAL,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AttendanceEvent {
        $occurrence = $occurredAt instanceof CarbonInterface
            ? CarbonImmutable::instance($occurredAt)->utc()
            : AttendanceCalendar::toUtc((string) $occurredAt);

        return $this->record(
            employee: $employee,
            actor: $actor,
            eventType: $eventType,
            occurrence: $occurrence,
            clientEventId: $clientEventId ?? (string) Str::ulid(),
            source: $source,
            workDate: $workDate ?? AttendanceCalendar::workDateForClock($employee->id, $occurrence),
            externalId: $externalId,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    private function record(
        Employee $employee,
        Membership $actor,
        string $eventType,
        CarbonImmutable $occurrence,
        string $clientEventId,
        string $source,
        string $workDate,
        ?string $externalId,
        ?string $ipAddress,
        ?string $userAgent,
    ): AttendanceEvent {
        if (! in_array($eventType, [AttendanceEvent::TYPE_CLOCK_IN, AttendanceEvent::TYPE_CLOCK_OUT], true)) {
            throw new InvalidClockSequenceException('Jenis event absensi tidak valid.');
        }

        $tenantId = (string) TenantContext::tenantId();
        $this->assertTenant($employee, $tenantId);

        try {
            return DB::transaction(function () use (
                $tenantId,
                $employee,
                $actor,
                $eventType,
                $occurrence,
                $clientEventId,
                $source,
                $workDate,
                $externalId,
                $ipAddress,
                $userAgent,
            ): AttendanceEvent {
                // Serialize clocks for one employee so two concurrent distinct
                // client ids cannot both pass the pairing check. InnoDB row
                // lock makes the second call see the first committed event.
                Employee::query()
                    ->forTenant($tenantId)
                    ->whereKey($employee->id)
                    ->lockForUpdate()
                    ->first();

                $existing = AttendanceEvent::query()
                    ->forTenant($tenantId)
                    ->where('client_event_id', $clientEventId)
                    ->first();

                if ($existing instanceof AttendanceEvent) {
                    if ($this->samePayload($existing, $employee, $eventType, $source, $externalId)) {
                        return $existing;
                    }

                    throw new DuplicateClockException(
                        'client_event_id sudah dipakai untuk event lain. Muat ulang form dan coba lagi.',
                    );
                }

                if ($externalId !== null) {
                    $imported = AttendanceEvent::query()
                        ->forTenant($tenantId)
                        ->where('external_id', $externalId)
                        ->first();

                    if ($imported instanceof AttendanceEvent) {
                        return $imported;
                    }
                }

                $sameDay = $this->events->effectiveEvents($employee->id, $workDate);
                $events = AttendanceCalendar::latestEvents($sameDay);
                $hasIn = $events[AttendanceEvent::TYPE_CLOCK_IN] instanceof AttendanceEvent;
                $hasOut = $events[AttendanceEvent::TYPE_CLOCK_OUT] instanceof AttendanceEvent;

                if ($eventType === AttendanceEvent::TYPE_CLOCK_IN && $hasIn) {
                    throw new DuplicateClockException('Clock in untuk tanggal kerja ini sudah tercatat.');
                }

                if ($eventType === AttendanceEvent::TYPE_CLOCK_OUT) {
                    if (! $hasIn) {
                        throw new InvalidClockSequenceException;
                    }

                    if ($hasOut) {
                        throw new DuplicateClockException('Clock out untuk tanggal kerja ini sudah tercatat.');
                    }
                }

                $event = new AttendanceEvent;
                $event->forceFill([
                    'tenant_id' => $tenantId,
                    'employee_id' => $employee->id,
                    'client_event_id' => $clientEventId,
                    'external_id' => $externalId,
                    'event_type' => $eventType,
                    'occurred_at' => $occurrence,
                    'received_at' => now('UTC'),
                    'work_date' => $workDate,
                    'source' => $source,
                    'source_ip' => $ipAddress,
                    'source_user_agent' => $userAgent,
                    'corrects_event_id' => null,
                    'status' => AttendanceEvent::STATUS_RECORDED,
                    'created_at' => now('UTC'),
                ])->save();

                $this->audit->recordSuccess(new AuditContext(
                    action: 'attendance.clock',
                    tenantId: $tenantId,
                    actorMembershipId: $actor->id,
                    entityType: 'attendance_event',
                    entityId: $event->id,
                    changedFields: [
                        'event_type' => $eventType,
                        'work_date' => $workDate,
                        'source' => $source,
                    ],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                ));

                $this->outbox->enqueue(
                    tenantId: $tenantId,
                    eventType: 'attendance.clocked',
                    payload: [
                        'attendance_event_id' => $event->id,
                        'employee_id' => $employee->id,
                        'event_type' => $eventType,
                        'work_date' => $workDate,
                        'source' => $source,
                    ],
                );

                return $event;
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $existing = AttendanceEvent::query()
                ->forTenant($tenantId)
                ->where('client_event_id', $clientEventId)
                ->first();

            if ($existing instanceof AttendanceEvent
                && $this->samePayload($existing, $employee, $eventType, $source, $externalId)) {
                return $existing;
            }

            throw new DuplicateClockException('Event absensi duplikat terdeteksi. Tidak ada event baru dibuat.');
        }
    }

    private function samePayload(
        AttendanceEvent $existing,
        Employee $employee,
        string $eventType,
        string $source,
        ?string $externalId,
    ): bool {
        return $existing->employee_id === $employee->id
            && $existing->event_type === $eventType
            && $existing->source === $source
            && ($externalId === null || $existing->external_id === $externalId);
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');

        return in_array($sqlState, ['23000', '23505'], true)
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }

    private function assertTenant(Employee $employee, ?string $tenantId): void
    {
        if ($tenantId === null || $employee->tenant_id !== $tenantId) {
            throw new DuplicateClockException('Karyawan tidak berada pada tenant aktif.');
        }
    }
}
