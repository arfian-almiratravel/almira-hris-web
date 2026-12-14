<?php

namespace App\Notifications;

use App\Jobs\GenerateReportExportJob;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\OutboxEvent;
use App\Models\ReportExport;
use App\Services\Outbox\OutboxHandlerRegistry;
use App\Services\Reports\NotificationService;
use App\Services\Reports\ReportExportService;
use Carbon\CarbonImmutable;

/**
 * Outbox consumers that turn committed domain events into in-app
 * notifications (T15 contract §0/§2.6, AC-T15-2/3, AC-P18-3).
 *
 * Handlers run inside the outbox publication transaction, after the domain
 * transaction committed. Each notification uses the outbox event id as an
 * idempotency seed, so an at-least-once outbox replay cannot duplicate it.
 */
final class NotificationOutboxHandlers
{
    public function __construct(private readonly NotificationService $notifications) {}

    public static function register(): void
    {
        OutboxHandlerRegistry::register(
            ReportExportService::EVENT_REQUESTED,
            static function (OutboxEvent $event): void {
                $exportId = $event->payload['export_id'] ?? null;
                $tenantId = $event->tenant_id;

                if (! is_string($exportId) || $exportId === '' || $tenantId === '') {
                    return;
                }

                $correlation = $event->payload['correlation_id'] ?? null;

                GenerateReportExportJob::dispatch(
                    $exportId,
                    $tenantId,
                    is_string($correlation) ? $correlation : null,
                );
            },
        );

        $events = [
            ReportExportService::EVENT_READY,
            ReportExportService::EVENT_FAILED,
            'leave.request.submitted',
            'leave.request.approved',
            'leave.request.rejected',
            'leave.request.cancelled',
            'leave.request.reversed',
            'attendance.correction.submitted',
        ];

        foreach ($events as $eventType) {
            OutboxHandlerRegistry::register(
                $eventType,
                static function (OutboxEvent $event) use ($eventType): void {
                    app(self::class)->handle($eventType, $event);
                },
            );
        }
    }

    public function handle(string $eventType, OutboxEvent $event): void
    {
        match ($eventType) {
            ReportExportService::EVENT_READY => $this->export($event, true),
            ReportExportService::EVENT_FAILED => $this->export($event, false),
            'leave.request.submitted' => $this->leaveSubmitted($event),
            'leave.request.approved',
            'leave.request.rejected',
            'leave.request.cancelled',
            'leave.request.reversed' => $this->leaveDecided($event, $eventType),
            'attendance.correction.submitted' => $this->attendanceSubmitted($event),
            default => null,
        };
    }

    private function export(OutboxEvent $event, bool $succeeded): void
    {
        $exportId = $this->payloadString($event, 'export_id');
        $membershipId = $this->payloadString($event, 'membership_id');

        if ($exportId === null || $membershipId === null) {
            return;
        }

        $export = ReportExport::query()->whereKey($exportId)->first();
        $label = $export instanceof ReportExport ? $export->reportLabel() : 'Laporan';
        $seed = $event->id.':'.$membershipId;

        $this->notifications->createForMembership(
            tenantId: $event->tenant_id,
            membershipId: $membershipId,
            type: $succeeded ? 'reports.export.ready' : 'reports.export.failed',
            title: $succeeded ? 'Export laporan siap' : 'Export laporan gagal',
            message: $succeeded
                ? 'File CSV laporan '.$label.' sudah siap diunduh.'
                : 'File CSV laporan '.$label.' gagal dibuat. Admin dapat menjadwalkan ulang dari halaman job.',
            dataMinimal: ['Laporan' => $label],
            subjectType: 'report_export',
            subjectId: $exportId,
            idempotencySeed: $seed,
        );
    }

    private function leaveSubmitted(OutboxEvent $event): void
    {
        $request = $this->leaveRequest($event);
        $approverId = $request instanceof LeaveRequest
            ? $this->resolvedApprover('leave_request', $request->id)
            : null;

        if (! $request instanceof LeaveRequest || $approverId === null) {
            return;
        }

        $this->notifications->createForMembership(
            tenantId: $event->tenant_id,
            membershipId: $approverId,
            type: 'leave.submitted',
            title: 'Pengajuan cuti menunggu persetujuan',
            message: 'Pengajuan cuti '.$this->leavePeriod($request).' menunggu keputusan Anda.',
            dataMinimal: ['Periode' => $this->leavePeriod($request)],
            subjectType: 'leave_request',
            subjectId: $request->id,
            idempotencySeed: $event->id.':'.$approverId,
        );
    }

    private function leaveDecided(OutboxEvent $event, string $eventType): void
    {
        $request = $this->leaveRequest($event);

        if (! $request instanceof LeaveRequest) {
            return;
        }

        $decision = match ($eventType) {
            'leave.request.approved' => ['Pengajuan cuti disetujui', 'telah disetujui'],
            'leave.request.rejected' => ['Pengajuan cuti ditolak', 'ditolak'],
            'leave.request.reversed' => ['Pengajuan cuti dibalik', 'dibalik'],
            default => ['Pengajuan cuti dibatalkan', 'dibatalkan'],
        };

        $this->notifications->createForMembership(
            tenantId: $event->tenant_id,
            membershipId: (string) $request->requester_membership_id,
            type: $eventType,
            title: $decision[0],
            message: 'Pengajuan cuti '.$this->leavePeriod($request).' '.$decision[1].'.',
            dataMinimal: ['Periode' => $this->leavePeriod($request)],
            subjectType: 'leave_request',
            subjectId: $request->id,
            idempotencySeed: $event->id.':'.$request->requester_membership_id,
        );
    }

    private function attendanceSubmitted(OutboxEvent $event): void
    {
        $correctionId = $this->payloadString($event, 'attendance_correction_id');

        if ($correctionId === null) {
            return;
        }

        $correction = AttendanceCorrection::query()->whereKey($correctionId)->first();
        $approverId = $this->resolvedApprover('attendance_correction', $correctionId);

        if (! $correction instanceof AttendanceCorrection || $approverId === null) {
            return;
        }

        $date = CarbonImmutable::parse($correction->work_date->toDateString())->format('d-m-Y');

        $this->notifications->createForMembership(
            tenantId: $event->tenant_id,
            membershipId: $approverId,
            type: 'attendance.correction.submitted',
            title: 'Koreksi absensi menunggu persetujuan',
            message: 'Koreksi absensi '.$date.' menunggu keputusan Anda.',
            dataMinimal: ['Tanggal' => $date],
            subjectType: 'attendance_correction',
            subjectId: $correction->id,
            idempotencySeed: $event->id.':'.$approverId,
        );
    }

    private function leaveRequest(OutboxEvent $event): ?LeaveRequest
    {
        $id = $this->payloadString($event, 'leave_request_id');

        if ($id === null) {
            return null;
        }

        $request = LeaveRequest::query()->whereKey($id)->first();

        return $request instanceof LeaveRequest ? $request : null;
    }

    private function resolvedApprover(string $approvableType, string $approvableId): ?string
    {
        $instance = ApprovalInstance::query()
            ->where('approvable_type', $approvableType)
            ->where('approvable_id', $approvableId)
            ->where('status', ApprovalInstance::STATUS_PENDING)
            ->orderByDesc('step_sequence')
            ->first();

        if (! $instance instanceof ApprovalInstance || ! is_string($instance->resolved_approver_membership_id)) {
            return null;
        }

        return $instance->resolved_approver_membership_id;
    }

    private function leavePeriod(LeaveRequest $request): string
    {
        $start = $request->start_date->format('d-m-Y');
        $end = $request->end_date->format('d-m-Y');

        return $start === $end ? $start : $start.'–'.$end;
    }

    private function payloadString(OutboxEvent $event, string $key): ?string
    {
        $value = $event->payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
