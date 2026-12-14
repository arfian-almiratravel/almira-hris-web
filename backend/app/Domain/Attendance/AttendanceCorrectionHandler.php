<?php

namespace App\Domain\Attendance;

use App\Domain\Approval\SubjectHandler;
use App\Domain\Attendance\Exceptions\CorrectionLockedAtApprovalException;
use App\Domain\Attendance\Exceptions\PeriodLockedException;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\Delegation;
use App\Models\Employee;
use App\Models\Membership;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\OutboxService;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * T12 subject handler for attendance corrections (T13 contract §3.2).
 *
 * `apply()` runs inside the approval engine transaction. Approved corrections
 * create new immutable events; the original event is never updated. Rejected
 * corrections leave events untouched, and a T12 cancel maps the correction
 * back to `draft` so it can be fixed and resubmitted.
 */
final class AttendanceCorrectionHandler implements SubjectHandler
{
    public function approvableType(): string
    {
        return 'attendance_correction';
    }

    public function feature(): string
    {
        return 'attendance_correction';
    }

    public function lock(string $tenantId, string $subjectId): object
    {
        $correction = AttendanceCorrection::query()
            ->forTenant($tenantId)
            ->whereKey($subjectId)
            ->lockForUpdate()
            ->first();

        if (! $correction instanceof AttendanceCorrection) {
            throw new LogicException('Koreksi absensi tidak ditemukan.');
        }

        return $correction;
    }

    public function requesterMembershipId(string $tenantId, string $subjectId): ?string
    {
        return $this->find($tenantId, $subjectId)?->requested_by_membership_id;
    }

    public function employeeId(string $tenantId, string $subjectId): ?string
    {
        return $this->find($tenantId, $subjectId)?->employee_id;
    }

    public function startDate(string $tenantId, string $subjectId): ?string
    {
        return $this->find($tenantId, $subjectId)?->startDate();
    }

    public function status(string $tenantId, string $subjectId): string
    {
        return $this->find($tenantId, $subjectId)?->status() ?? AttendanceCorrection::STATUS_DRAFT;
    }

    public function apply(
        string $decision,
        object $subject,
        ApprovalInstance $instance,
        Membership $actor,
        ?Membership $actedFor,
        ?Delegation $delegation,
        ?string $correlationId,
    ): void {
        if (! $subject instanceof AttendanceCorrection) {
            throw new LogicException('Unexpected attendance correction subject.');
        }

        if ($subject->status === AttendanceCorrection::STATUS_APPLIED) {
            return;
        }

        $tenantId = $instance->tenant_id;
        $audit = app(AuditService::class);
        $outbox = app(OutboxService::class);

        if ($decision === 'approved') {
            try {
                app(PeriodLockService::class)->assertWorkDateUnlocked((string) $subject->startDate());
            } catch (PeriodLockedException $exception) {
                throw new CorrectionLockedAtApprovalException($exception->getMessage());
            }

            $created = $this->applyApproved($subject, $instance);

            $subject->forceFill([
                'status' => AttendanceCorrection::STATUS_APPLIED,
                'approved_by_membership_id' => $actor->id,
                'version' => ((int) $subject->version) + 1,
            ])->save();

            $audit->recordSuccess(new AuditContext(
                action: 'attendance.correction.applied',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'attendance_correction',
                entityId: $subject->id,
                correlationId: $correlationId,
                changedFields: ['status', 'approved_by_membership_id', 'attendance_event_ids'],
            ));

            $outbox->enqueue(
                tenantId: $tenantId,
                eventType: 'attendance.correction.applied',
                payload: [
                    'attendance_correction_id' => $subject->id,
                    'employee_id' => $subject->employee_id,
                    'work_date' => $subject->startDate(),
                    'created_event_ids' => $created,
                ],
                correlationId: $correlationId,
            );

            return;
        }

        if ($decision === 'rejected') {
            $subject->forceFill([
                'status' => AttendanceCorrection::STATUS_REJECTED,
                'version' => ((int) $subject->version) + 1,
            ])->save();

            $audit->recordSuccess(new AuditContext(
                action: 'attendance.correction.rejected',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'attendance_correction',
                entityId: $subject->id,
                correlationId: $correlationId,
                changedFields: ['status'],
            ));

            return;
        }

        if ($decision === 'cancelled') {
            $subject->forceFill([
                'status' => AttendanceCorrection::STATUS_DRAFT,
                'approved_by_membership_id' => null,
                'version' => ((int) $subject->version) + 1,
            ])->save();

            $audit->recordSuccess(new AuditContext(
                action: 'attendance.correction.cancelled',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'attendance_correction',
                entityId: $subject->id,
                correlationId: $correlationId,
                changedFields: ['status'],
            ));

            return;
        }

        throw new LogicException('Unsupported correction decision.');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function present(string $tenantId, string $subjectId, ApprovalInstance $instance): ?array
    {
        $correction = $this->find($tenantId, $subjectId);

        if (! $correction instanceof AttendanceCorrection) {
            return null;
        }

        $employee = Employee::query()->whereKey($correction->employee_id)->first();
        $workDate = $correction->startDate();

        return [
            'type' => 'attendance_correction',
            'id' => $correction->id,
            'label' => 'Koreksi absensi',
            'employee' => [
                'id' => $correction->employee_id,
                'name' => $employee instanceof Employee ? $employee->full_name : '—',
                'employee_number' => $employee instanceof Employee ? $employee->employee_number : null,
            ],
            'period' => [
                'start_date' => $workDate,
                'end_date' => $workDate,
            ],
            'detail_url' => route('attendance.corrections.show', $correction),
            'summary' => sprintf(
                'Koreksi %s untuk tanggal kerja %s.',
                $correction->correction_type,
                $workDate,
            ),
            'status' => $this->displayStatus($correction->status),
            'quantity' => null,
            'unit' => null,
        ];
    }

    /**
     * @return list<string>
     */
    private function applyApproved(AttendanceCorrection $correction, ApprovalInstance $instance): array
    {
        if ($correction->correction_type === AttendanceCorrection::TYPE_VOID) {
            return [];
        }

        $values = $correction->new_values;
        $created = [];
        $tenantId = $instance->tenant_id;

        foreach ([AttendanceEvent::TYPE_CLOCK_IN => 'clock_in', AttendanceEvent::TYPE_CLOCK_OUT => 'clock_out'] as $type => $key) {
            $value = $values[$key] ?? null;

            if (! is_string($value) || $value === '') {
                continue;
            }

            $clientEventId = 'corr:'.$correction->id.':'.$type;

            $existing = AttendanceEvent::query()
                ->forTenant($tenantId)
                ->where('client_event_id', $clientEventId)
                ->first();

            if ($existing instanceof AttendanceEvent) {
                $created[] = $existing->id;

                continue;
            }

            $occurredAt = CarbonImmutable::parse($value, 'UTC');

            $event = new AttendanceEvent;
            $event->forceFill([
                'tenant_id' => $tenantId,
                'employee_id' => $correction->employee_id,
                'client_event_id' => $clientEventId,
                'external_id' => null,
                'event_type' => $type,
                'occurred_at' => $occurredAt,
                'received_at' => now('UTC'),
                'work_date' => $correction->startDate(),
                'source' => AttendanceEvent::SOURCE_CORRECTION,
                'source_ip' => null,
                'source_user_agent' => null,
                'corrects_event_id' => $correction->attendance_event_id,
                'status' => AttendanceEvent::STATUS_RECORDED,
                'created_at' => now('UTC'),
            ])->save();

            $created[] = $event->id;
        }

        return $created;
    }

    private function find(string $tenantId, string $subjectId): ?AttendanceCorrection
    {
        return AttendanceCorrection::query()
            ->forTenant($tenantId)
            ->whereKey($subjectId)
            ->first();
    }

    private function displayStatus(string $status): string
    {
        return match ($status) {
            AttendanceCorrection::STATUS_SUBMITTED => 'pending',
            AttendanceCorrection::STATUS_APPLIED => 'approved',
            default => $status,
        };
    }
}
