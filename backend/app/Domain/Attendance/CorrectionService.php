<?php

namespace App\Domain\Attendance;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\Exceptions\ApprovalException;
use App\Domain\Attendance\Exceptions\CorrectionApproverException;
use App\Domain\Attendance\Exceptions\CorrectionConflictException;
use App\Domain\Attendance\Exceptions\StaleCorrectionException;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\IdempotencyRecord;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\IdempotencyService;
use App\Services\Outbox\OutboxService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Attendance correction lifecycle (A06, T13 contract §3.2).
 *
 * Create/submit is atomic: the correction and the T12 approval instance commit
 * together, or neither exists. Draft edits/submits use optimistic versioning.
 * Period lock is checked server-side before any write.
 */
final class CorrectionService
{
    public const IDEMPOTENCY_OPERATION = 'attendance.correction.submit';

    public function __construct(
        private readonly ApprovalEngine $engine,
        private readonly IdempotencyService $idempotency,
        private readonly PeriodLockService $locks,
        private readonly AuditService $audit,
        private readonly OutboxService $outbox,
        private readonly AttendanceEventResolver $events,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAndSubmit(
        array $data,
        Employee $employee,
        Membership $actor,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AttendanceCorrection {
        $this->assertTargetTenant($employee);

        $reason = $this->reason($data);
        $clientEventId = (string) ($data['client_event_id'] ?? '');

        if ($clientEventId === '') {
            $this->invalid('client_event_id', 'client_event_id wajib diisi.');
        }

        $tenantId = (string) TenantContext::tenantId();
        $hash = $this->idempotency->requestHash([
            'employee_id' => $employee->id,
            'attendance_event_id' => $data['attendance_event_id'] ?? null,
            'correction_type' => $data['correction_type'] ?? null,
            'work_date' => $data['work_date'] ?? null,
            'new_clock_in_at' => $data['new_clock_in_at'] ?? null,
            'new_clock_out_at' => $data['new_clock_out_at'] ?? null,
            'reason' => $reason,
        ]);

        return DB::transaction(function () use (
            $tenantId,
            $employee,
            $actor,
            $data,
            $reason,
            $clientEventId,
            $hash,
            $correlationId,
            $ipAddress,
            $userAgent,
        ): AttendanceCorrection {
            $begun = $this->idempotency->begin(
                $tenantId,
                $actor->id,
                self::IDEMPOTENCY_OPERATION,
                $clientEventId,
                $hash,
            );

            if ($begun['replayed']) {
                return $this->replayedCorrection($begun['record']);
            }

            $workDate = (string) ($data['work_date'] ?? '');
            $snapshot = $this->snapshot($employee, $data, null);
            $this->locks->assertWorkDateUnlocked($workDate);

            $correction = new AttendanceCorrection;
            $correction->forceFill([
                'tenant_id' => $tenantId,
                'employee_id' => $employee->id,
                'attendance_event_id' => $snapshot['attendance_event_id'],
                'correction_type' => $snapshot['correction_type'],
                'work_date' => $workDate,
                'old_values' => $snapshot['old_values'],
                'new_values' => $snapshot['new_values'],
                'reason' => $reason,
                'status' => AttendanceCorrection::STATUS_DRAFT,
                'requested_by_membership_id' => $actor->id,
                'approved_by_membership_id' => null,
                'version' => 1,
            ])->save();

            $this->submitToEngine($correction, $actor, $correlationId, $ipAddress, $userAgent);

            $this->idempotency->complete($begun['record'], 'attendance_correction', $correction->id);

            $this->outbox->enqueue(
                tenantId: $tenantId,
                eventType: 'attendance.correction.submitted',
                payload: [
                    'attendance_correction_id' => $correction->id,
                    'employee_id' => $employee->id,
                    'work_date' => $workDate,
                ],
                correlationId: $correlationId,
            );

            return $correction;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(
        AttendanceCorrection $correction,
        array $data,
        Membership $actor,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AttendanceCorrection {
        $tenantId = (string) TenantContext::tenantId();
        $expectedVersion = (int) ($data['expected_version'] ?? 0);
        $reason = $this->reason($data);

        return DB::transaction(function () use (
            $tenantId,
            $correction,
            $data,
            $actor,
            $expectedVersion,
            $reason,
            $correlationId,
            $ipAddress,
            $userAgent,
        ): AttendanceCorrection {
            $row = $this->lockCorrection($tenantId, $correction->id);

            if ($row->status !== AttendanceCorrection::STATUS_DRAFT) {
                throw new CorrectionConflictException('Hanya koreksi draft yang dapat diubah.');
            }

            if ((int) $row->version !== $expectedVersion) {
                throw new StaleCorrectionException((int) $row->version);
            }

            $workDate = (string) ($data['work_date'] ?? $row->startDate());
            $this->locks->assertWorkDateUnlocked($workDate);

            $employee = Employee::query()->whereKey($row->employee_id)->first();

            if (! $employee instanceof Employee) {
                throw new CorrectionConflictException('Karyawan koreksi tidak ditemukan.');
            }

            $snapshot = $this->snapshot($employee, $data, $row);

            $row->forceFill([
                'attendance_event_id' => $snapshot['attendance_event_id'],
                'correction_type' => $snapshot['correction_type'],
                'work_date' => $workDate,
                'old_values' => $snapshot['old_values'],
                'new_values' => $snapshot['new_values'],
                'reason' => $reason,
                'version' => ((int) $row->version) + 1,
            ])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'attendance.correction.update',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'attendance_correction',
                entityId: $row->id,
                correlationId: $correlationId,
                changedFields: ['correction_type', 'work_date', 'reason', 'version'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitExisting(
        AttendanceCorrection $correction,
        array $data,
        Membership $actor,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AttendanceCorrection {
        $tenantId = (string) TenantContext::tenantId();
        $expectedVersion = (int) ($data['expected_version'] ?? 0);
        $clientEventId = (string) ($data['client_event_id'] ?? '');

        if ($clientEventId === '') {
            $this->invalid('client_event_id', 'client_event_id wajib diisi.');
        }

        $hash = $this->idempotency->requestHash([
            'attendance_correction_id' => $correction->id,
            'expected_version' => $expectedVersion,
        ]);

        return DB::transaction(function () use (
            $tenantId,
            $correction,
            $actor,
            $expectedVersion,
            $clientEventId,
            $hash,
            $correlationId,
            $ipAddress,
            $userAgent,
        ): AttendanceCorrection {
            $begun = $this->idempotency->begin(
                $tenantId,
                $actor->id,
                self::IDEMPOTENCY_OPERATION,
                $clientEventId,
                $hash,
            );

            if ($begun['replayed']) {
                return $this->replayedCorrection($begun['record']);
            }

            $row = $this->lockCorrection($tenantId, $correction->id);

            if ($row->status !== AttendanceCorrection::STATUS_DRAFT) {
                throw new CorrectionConflictException('Hanya koreksi draft yang dapat diajukan.');
            }

            if ((int) $row->version !== $expectedVersion) {
                throw new StaleCorrectionException((int) $row->version);
            }

            $this->locks->assertWorkDateUnlocked((string) $row->startDate());
            $this->submitToEngine($row, $actor, $correlationId, $ipAddress, $userAgent);
            $row->forceFill(['version' => ((int) $row->version) + 1])->save();

            $this->idempotency->complete($begun['record'], 'attendance_correction', $row->id);

            $this->outbox->enqueue(
                tenantId: $tenantId,
                eventType: 'attendance.correction.submitted',
                payload: [
                    'attendance_correction_id' => $row->id,
                    'employee_id' => $row->employee_id,
                    'work_date' => $row->startDate(),
                ],
                correlationId: $correlationId,
            );

            return $row;
        });
    }

    private function submitToEngine(
        AttendanceCorrection $correction,
        Membership $actor,
        ?string $correlationId,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        $employeeId = (string) $correction->employee_id;
        $tenantId = (string) $correction->tenant_id;

        $requester = Membership::query()
            ->forTenant($tenantId)
            ->where('employee_id', $employeeId)
            ->where('status', 'active')
            ->first();

        if (! $requester instanceof Membership && $actor->employee_id === $employeeId) {
            $requester = $actor;
        }

        if (! $requester instanceof Membership) {
            throw new CorrectionApproverException(
                'Karyawan belum memiliki membership aktif sehingga approver tidak dapat ditentukan. Koreksi tidak dibuat.',
            );
        }

        try {
            $this->engine->start(
                subject: $correction,
                requester: $requester,
                date: $correction->startDate(),
            );
        } catch (ApprovalException $exception) {
            throw new CorrectionApproverException($exception->getMessage());
        }

        $correction->forceFill(['status' => AttendanceCorrection::STATUS_SUBMITTED])->save();

        $this->audit->recordSuccess(new AuditContext(
            action: 'attendance.correction.submit',
            tenantId: $tenantId,
            actorMembershipId: $actor->id,
            entityType: 'attendance_correction',
            entityId: $correction->id,
            correlationId: $correlationId,
            changedFields: ['status'],
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{attendance_event_id:?string,correction_type:string,old_values:array<string,mixed>|null,new_values:array<string,mixed>}
     */
    private function snapshot(Employee $employee, array $data, ?AttendanceCorrection $existing): array
    {
        $type = (string) ($data['correction_type'] ?? '');

        if (! in_array($type, AttendanceCorrection::TYPES, true)) {
            $this->invalid('correction_type', 'Jenis koreksi tidak valid.');
        }

        if (trim((string) ($data['work_date'] ?? '')) === '') {
            $this->invalid('work_date', 'Tanggal kerja wajib diisi.');
        }

        $eventId = $data['attendance_event_id'] ?? null;
        $eventId = is_string($eventId) && $eventId !== '' ? $eventId : null;
        $event = $eventId !== null
            ? AttendanceEvent::query()
                ->forTenant((string) $employee->tenant_id)
                ->where('employee_id', $employee->id)
                ->whereKey($eventId)
                ->first()
            : null;

        if ($eventId !== null && ! $event instanceof AttendanceEvent) {
            $this->invalid('attendance_event_id', 'Event asal tidak ditemukan untuk karyawan ini.');
        }

        if (in_array($type, [AttendanceCorrection::TYPE_EDIT, AttendanceCorrection::TYPE_VOID], true)
            && ! $event instanceof AttendanceEvent) {
            $this->invalid('attendance_event_id', 'Event asal wajib dipilih untuk koreksi edit/void.');
        }

        if ($event instanceof AttendanceEvent) {
            if ($event->source === AttendanceEvent::SOURCE_CORRECTION) {
                $this->invalid('attendance_event_id', 'Event hasil koreksi tidak dapat dikoreksi ulang.');
            }

            if ($this->events->isVoided($event->id)) {
                $this->invalid('attendance_event_id', 'Event ini sudah dibatalkan oleh koreksi void yang diterapkan.');
            }
        }

        $oldValues = $this->daySnapshot($employee, (string) $data['work_date']);

        if ($type === AttendanceCorrection::TYPE_VOID) {
            return [
                'attendance_event_id' => $event->id,
                'correction_type' => $type,
                'old_values' => $oldValues,
                'new_values' => ['voided' => true],
            ];
        }

        $clockIn = $this->utcOrNull($data['new_clock_in_at'] ?? null);
        $clockOut = $this->utcOrNull($data['new_clock_out_at'] ?? null);

        if ($type === AttendanceCorrection::TYPE_ADD && $clockIn === null && $clockOut === null) {
            $this->invalid('new_clock_in_at', 'Koreksi tambahan memerlukan minimal satu jam clock in atau clock out.');
        }

        if ($type === AttendanceCorrection::TYPE_EDIT && $clockIn === null && $clockOut === null) {
            $this->invalid('new_clock_in_at', 'Koreksi edit memerlukan minimal satu jam baru.');
        }

        if ($clockIn !== null && $clockOut !== null && $clockOut->lessThanOrEqualTo($clockIn)) {
            $clockOut = $clockOut->addDay();
        } elseif ($clockIn === null && $clockOut !== null && $oldValues !== null) {
            $existingIn = isset($oldValues['clock_in']) && is_string($oldValues['clock_in'])
                ? CarbonImmutable::parse($oldValues['clock_in'], 'UTC')
                : null;

            if ($existingIn instanceof CarbonImmutable && $clockOut->lessThanOrEqualTo($existingIn)) {
                $clockOut = $clockOut->addDay();
            }
        }

        $newValues = [];

        if ($clockIn !== null) {
            $newValues['clock_in'] = $clockIn->format('Y-m-d\TH:i:s\Z');
        }

        if ($clockOut !== null) {
            $newValues['clock_out'] = $clockOut->format('Y-m-d\TH:i:s\Z');
        }

        return [
            'attendance_event_id' => $event?->id,
            'correction_type' => $type,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function daySnapshot(Employee $employee, string $workDate): ?array
    {
        $events = $this->events->effectiveEvents($employee->id, $workDate);
        $latest = AttendanceCalendar::latestEvents($events);

        if ($latest['clock_in'] === null && $latest['clock_out'] === null) {
            return null;
        }

        return [
            'clock_in' => $latest['clock_in'] instanceof AttendanceEvent
                ? $latest['clock_in']->occurred_at->format('Y-m-d\TH:i:s\Z')
                : null,
            'clock_out' => $latest['clock_out'] instanceof AttendanceEvent
                ? $latest['clock_out']->occurred_at->format('Y-m-d\TH:i:s\Z')
                : null,
            'status' => 'recorded',
        ];
    }

    private function lockCorrection(string $tenantId, string $id): AttendanceCorrection
    {
        $row = AttendanceCorrection::query()
            ->forTenant($tenantId)
            ->whereKey($id)
            ->lockForUpdate()
            ->first();

        if (! $row instanceof AttendanceCorrection) {
            throw new CorrectionConflictException('Koreksi tidak ditemukan pada tenant aktif.');
        }

        return $row;
    }

    private function replayedCorrection(IdempotencyRecord $record): AttendanceCorrection
    {
        $correction = $record->result_id !== null
            ? AttendanceCorrection::query()->forTenant((string) $record->tenant_id)->whereKey($record->result_id)->first()
            : null;

        if (! $correction instanceof AttendanceCorrection) {
            throw new CorrectionConflictException('Retry koreksi diterima tetapi hasil sebelumnya tidak ditemukan. Muat ulang halaman.');
        }

        return $correction;
    }

    private function utcOrNull(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return AttendanceCalendar::toUtc($value);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function reason(array $data): string
    {
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '' || mb_strlen($reason) > 200) {
            $this->invalid('reason', 'Alasan koreksi wajib diisi (1–200 karakter).');
        }

        return $reason;
    }

    private function assertTargetTenant(Employee $employee): void
    {
        if (! TenantContext::hasTenant() || $employee->tenant_id !== TenantContext::tenantId()) {
            $this->invalid('employee_id', 'Karyawan tidak berada pada tenant aktif.');
        }
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
