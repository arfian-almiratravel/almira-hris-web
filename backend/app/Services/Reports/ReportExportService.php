<?php

namespace App\Services\Reports;

use App\Models\AuditEvent;
use App\Models\FileObject;
use App\Models\Membership;
use App\Models\ReportExport;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Files\FileService;
use App\Services\Outbox\IdempotencyService;
use App\Services\Outbox\OutboxService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fixed CSV export lifecycle (T15 contract §0/§2.5/§3, AC-T15-1/2/4).
 *
 * - `request()` writes the export + outbox event inside one transaction; the
 *   publish job then dispatches the generator, so no job exists before commit.
 * - `generate()` re-checks the active membership/permission and re-derives the
 *   report scope before writing the file.
 * - Retry is Admin-only (Policy) and idempotent; queued/running cannot be
 *   retried, and a replay returns the existing export without a new job/file.
 * - Downloads are re-authorized by the controller and FileService on every hit.
 */
final class ReportExportService
{
    public const IDEMPOTENCY_RETRY = 'reports.export.retry';

    public const EVENT_REQUESTED = 'reports.export.requested';

    public const EVENT_READY = 'reports.export.ready';

    public const EVENT_FAILED = 'reports.export.failed';

    public function __construct(
        private readonly ReportQueryService $reports,
        private readonly ReportScopeResolver $scopes,
        private readonly ReportCsvBuilder $csv,
        private readonly FileService $files,
        private readonly AuditService $audit,
        private readonly OutboxService $outbox,
        private readonly IdempotencyService $idempotency,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{export: ReportExport, replayed: bool}
     */
    public function request(
        Membership $actor,
        string $reportType,
        array $filters,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        if (! in_array($reportType, ReportExport::TYPES, true)) {
            throw new ExportStateException('Jenis laporan tidak didukung.');
        }

        $tenantId = (string) TenantContext::tenantId();
        $normalized = ReportFilters::normalize($reportType, $filters);
        $hash = ReportFilters::hash($reportType, $normalized);
        $scopeSnapshot = $this->scopes->snapshot($actor);

        return DB::transaction(function () use (
            $actor, $reportType, $normalized, $hash, $scopeSnapshot, $tenantId, $correlationId, $ipAddress, $userAgent,
        ): array {
            $existing = ReportExport::query()
                ->where('requested_by_membership_id', $actor->id)
                ->where('report_type', $reportType)
                ->where('filters_hash', $hash)
                ->whereIn('status', [ReportExport::STATUS_QUEUED, ReportExport::STATUS_RUNNING])
                ->lockForUpdate()
                ->first();

            if ($existing instanceof ReportExport) {
                return ['export' => $existing, 'replayed' => true];
            }

            $export = new ReportExport;
            $export->forceFill([
                'tenant_id' => $tenantId,
                'requested_by_membership_id' => $actor->id,
                'report_type' => $reportType,
                'format' => ReportExport::FORMAT_CSV,
                'filters' => $normalized,
                'filters_hash' => $hash,
                'requested_scope' => $scopeSnapshot['scope'],
                'requested_scope_hash' => $scopeSnapshot['hash'],
                'status' => ReportExport::STATUS_QUEUED,
                'attempts' => 0,
                'correlation_id' => $correlationId,
                'started_at' => null,
                'finished_at' => null,
                'expires_at' => null,
                'file_id' => null,
                'error_message' => null,
            ])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'reports.export.request',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'report_export',
                entityId: $export->id,
                correlationId: $correlationId,
                changedFields: ['report_type', 'format', 'filters'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            $this->outbox->enqueue(
                tenantId: $tenantId,
                eventType: self::EVENT_REQUESTED,
                payload: [
                    'export_id' => $export->id,
                    'report_type' => $reportType,
                ],
                correlationId: $correlationId,
            );

            return ['export' => $export, 'replayed' => false];
        });
    }

    /**
     * @return array{export: ReportExport, replayed: bool}
     */
    public function retry(
        Membership $actor,
        ReportExport $export,
        ?string $idempotencyKey = null,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $tenantId = (string) TenantContext::tenantId();
        $key = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? trim($idempotencyKey)
            : 'retry:'.$export->id.':'.$export->attempts;

        $outcome = $this->idempotency->execute(
            tenantId: $tenantId,
            actorMembershipId: $actor->id,
            operation: self::IDEMPOTENCY_RETRY,
            idempotencyKey: $key,
            payload: ['export_id' => $export->id, 'attempts' => $export->attempts],
            callback: function () use ($actor, $export, $tenantId, $correlationId, $ipAddress, $userAgent): ReportExport {
                $locked = ReportExport::query()
                    ->whereKey($export->id)
                    ->lockForUpdate()
                    ->first();

                if (! $locked instanceof ReportExport) {
                    throw new ExportStateException('Export tidak ditemukan.');
                }

                if (! $locked->isFailed()) {
                    throw new ExportStateException('Hanya export gagal yang dapat dijadwalkan ulang.');
                }

                $locked->forceFill([
                    'status' => ReportExport::STATUS_QUEUED,
                    'correlation_id' => $correlationId ?? $locked->correlation_id,
                    'finished_at' => null,
                    'expires_at' => null,
                    'file_id' => null,
                    'error_message' => null,
                ])->save();

                $this->audit->recordSuccess(new AuditContext(
                    action: 'reports.export.retry',
                    tenantId: $tenantId,
                    actorMembershipId: $actor->id,
                    entityType: 'report_export',
                    entityId: $locked->id,
                    correlationId: $correlationId,
                    changedFields: ['status'],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                ));

                $this->outbox->enqueue(
                    tenantId: $tenantId,
                    eventType: self::EVENT_REQUESTED,
                    payload: [
                        'export_id' => $locked->id,
                        'report_type' => $locked->report_type,
                    ],
                    correlationId: $correlationId,
                );

                return $locked;
            },
        );

        if ($outcome['replayed']) {
            $fresh = ReportExport::query()->whereKey($export->id)->first();

            return ['export' => $fresh instanceof ReportExport ? $fresh : $export, 'replayed' => true];
        }

        /** @var ReportExport $result */
        $result = $outcome['result'];

        return ['export' => $result, 'replayed' => false];
    }

    /**
     * Execute one queued export. Called by the queued job inside a trusted
     * tenant context. Never throws to the queue: a failure marks the export
     * failed with a safe message and leaves manual retry to Admin.
     */
    public function generate(string $exportId, string $tenantId, ?string $correlationId = null): void
    {
        $export = ReportExport::query()->forTenant($tenantId)->whereKey($exportId)->first();

        if (! $export instanceof ReportExport || ! $export->isQueued()) {
            return;
        }

        $started = DB::transaction(function () use ($exportId): ?ReportExport {
            $locked = ReportExport::query()->whereKey($exportId)->lockForUpdate()->first();

            if (! $locked instanceof ReportExport || ! $locked->isQueued()) {
                return null;
            }

            $locked->forceFill([
                'status' => ReportExport::STATUS_RUNNING,
                'attempts' => $locked->attempts + 1,
                'started_at' => now(),
                'finished_at' => null,
                'error_message' => null,
            ])->save();

            return $locked;
        });

        if (! $started instanceof ReportExport) {
            return;
        }

        $file = null;

        try {
            $membership = Membership::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($started->requested_by_membership_id)
                ->first();

            if (! $membership instanceof Membership || ! $membership->isActive()) {
                throw new ExportStateException('Izin export dicabut.');
            }

            if (! TenantContext::can($membership, 'report.view')
                || ! TenantContext::can($membership, 'report.export')) {
                throw new ExportStateException('Izin export dicabut.');
            }

            if (! $this->scopeAllowsCurrent($started, $membership)) {
                throw new ExportStateException('Cakupan data export sudah berubah.');
            }

            $content = $this->render($started, $membership);
            $file = $this->storeFile($started, $content);
            $expiresAt = $file->expires_at;

            DB::transaction(function () use ($started, $file, $expiresAt, $correlationId): void {
                $locked = ReportExport::query()->whereKey($started->id)->lockForUpdate()->first();

                if (! $locked instanceof ReportExport || ! $locked->isRunning()) {
                    return;
                }

                $locked->forceFill([
                    'status' => ReportExport::STATUS_SUCCEEDED,
                    'finished_at' => now(),
                    'expires_at' => $expiresAt,
                    'file_id' => $file->id,
                    'error_message' => null,
                ])->save();

                $this->audit->recordSuccess(new AuditContext(
                    action: 'reports.export.succeeded',
                    tenantId: $locked->tenant_id,
                    actorMembershipId: $locked->requested_by_membership_id,
                    entityType: 'report_export',
                    entityId: $locked->id,
                    correlationId: $correlationId,
                    changedFields: ['status', 'file_id'],
                ));

                $this->outbox->enqueue(
                    tenantId: $locked->tenant_id,
                    eventType: self::EVENT_READY,
                    payload: [
                        'export_id' => $locked->id,
                        'membership_id' => $locked->requested_by_membership_id,
                        'report_type' => $locked->report_type,
                    ],
                    correlationId: $correlationId,
                );
            });
        } catch (Throwable $exception) {
            $this->cleanupFile($file);
            $this->markFailed($exportId, $tenantId, $this->safeMessage($exception), $correlationId);
        }
    }

    /**
     * Re-derive the actor's current scope and deny when it is narrower than the
     * snapshot captured at request time (e.g. HR tenant-wide demoted to
     * Employee self). A broader current scope is allowed.
     */
    public function scopeAllowsCurrent(ReportExport $export, Membership $membership): bool
    {
        $requested = $export->requested_scope;

        if ($requested === null || $requested === '') {
            // Legacy rows created before the snapshot existed: permission and
            // ownership checks still apply.
            return true;
        }

        $current = $this->scopes->snapshot($membership);

        return match ($requested) {
            ReportScopeResolver::SCOPE_ALL => $current['scope'] === ReportScopeResolver::SCOPE_ALL,
            ReportScopeResolver::SCOPE_TEAM => $current['scope'] === ReportScopeResolver::SCOPE_ALL
                || ($current['scope'] === ReportScopeResolver::SCOPE_TEAM
                    && hash_equals((string) $export->requested_scope_hash, $current['hash'])),
            ReportScopeResolver::SCOPE_SELF => in_array(
                $current['scope'],
                [ReportScopeResolver::SCOPE_ALL, ReportScopeResolver::SCOPE_TEAM],
                true,
            ) || ($current['scope'] === ReportScopeResolver::SCOPE_SELF
                && hash_equals((string) $export->requested_scope_hash, $current['hash'])),
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(
        ReportExport $export,
        bool $canDownload,
        bool $canRetry,
        bool $metadataOnly = false,
    ): array {
        $file = $export->file;
        $expired = $export->isExpired();
        $downloadable = $export->isSucceeded()
            && ! $expired
            && $file instanceof FileObject
            && $file->isDownloadable();

        $canDownload = $canDownload && $downloadable && ! $metadataOnly;

        $state = match (true) {
            $metadataOnly => 'metadata-only',
            $expired => 'expired',
            $export->isFailed() => 'failed',
            $export->isQueued(), $export->isRunning() => 'preparing',
            $canDownload => 'ready',
            $export->isSucceeded() => 'revoked',
            default => 'preparing',
        };

        return [
            'id' => $export->id,
            'report_type' => $export->report_type,
            'format' => $export->format,
            'status' => $export->status,
            'correlation_id' => $export->correlation_id,
            'attempts' => $export->attempts,
            'created_at' => $this->dateTime($export->created_at),
            'started_at' => $this->dateTime($export->started_at),
            'finished_at' => $this->dateTime($export->finished_at),
            'expires_at' => $this->dateTime($export->expires_at),
            'file_name' => $file instanceof FileObject ? $file->original_name : null,
            'file_size' => $file instanceof FileObject ? $this->fileSize($file->size_bytes) : null,
            'download_url' => $canDownload ? route('reports.exports.download', $export) : null,
            'error_message' => $export->isFailed() ? $export->error_message : null,
            'can_retry' => $canRetry && $export->isFailed(),
            'can_download' => $canDownload,
            'download_state' => $state,
            'expired' => $expired,
            'revoked' => $export->isSucceeded() && ! $expired && ! $canDownload && ! $metadataOnly,
            'retry_url' => route('reports.jobs.retry', $export),
            'report_label' => $export->reportLabel(),
        ];
    }

    private function markFailed(
        string $exportId,
        string $tenantId,
        string $message,
        ?string $correlationId,
    ): void {
        DB::transaction(function () use ($exportId, $tenantId, $message, $correlationId): void {
            $export = ReportExport::query()
                ->forTenant($tenantId)
                ->whereKey($exportId)
                ->lockForUpdate()
                ->first();

            if (! $export instanceof ReportExport
                || (! $export->isQueued() && ! $export->isRunning())) {
                return;
            }

            $export->forceFill([
                'status' => ReportExport::STATUS_FAILED,
                'finished_at' => now(),
                'expires_at' => null,
                'file_id' => null,
                'error_message' => Str::limit($message, 250, ''),
            ])->save();

            $this->audit->record(new AuditContext(
                action: 'reports.export.failed',
                tenantId: $tenantId,
                actorMembershipId: $export->requested_by_membership_id,
                entityType: 'report_export',
                entityId: $export->id,
                correlationId: $correlationId,
                changedFields: ['status'],
                outcome: AuditEvent::OUTCOME_FAILED,
            ));

            $this->outbox->enqueue(
                tenantId: $tenantId,
                eventType: self::EVENT_FAILED,
                payload: [
                    'export_id' => $export->id,
                    'membership_id' => $export->requested_by_membership_id,
                    'report_type' => $export->report_type,
                ],
                correlationId: $correlationId,
            );
        });
    }

    private function render(ReportExport $export, Membership $membership): string
    {
        $filters = $export->filters;

        $data = match ($export->report_type) {
            ReportExport::TYPE_ATTENDANCE => $this->reports->attendanceCsv($export->report_type, $filters, $membership),
            ReportExport::TYPE_LEAVE => $this->reports->leaveCsv($filters, $membership),
            default => throw new ExportStateException('Jenis laporan tidak didukung.'),
        };

        return $this->csv->build($data['header'], $data['rows']);
    }

    private function storeFile(ReportExport $export, string $content): FileObject
    {
        $name = sprintf(
            'laporan-%s-%s.csv',
            $export->report_type,
            now(TenantContext::timezone())->format('Ymd-His'),
        );

        $path = tempnam(sys_get_temp_dir(), 'almira-t15-csv-');

        if ($path === false) {
            throw new ExportStateException('File export tidak dapat dibuat.');
        }

        try {
            file_put_contents($path, $content);

            $upload = new UploadedFile($path, $name, 'text/csv', null, true);

            $file = $this->files->store(
                file: $upload,
                tenantId: $export->tenant_id,
                ownerType: 'report_export',
                ownerId: $export->id,
                expiresAt: now()->addMinutes(ReportExport::FILE_TTL_MINUTES),
            );

            return $this->files->scan($file);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function cleanupFile(?FileObject $file): void
    {
        if (! $file instanceof FileObject) {
            return;
        }

        try {
            Storage::disk($file->storage_disk)->delete($file->storage_key);
            $file->delete();
        } catch (Throwable) {
            // Cleanup is best effort; the failed export never exposes a file id.
        }
    }

    private function safeMessage(Throwable $exception): string
    {
        if ($exception instanceof ExportStateException) {
            return $exception->getMessage();
        }

        return 'File export gagal dibuat. Coba lagi atau hubungi Admin.';
    }

    private function fileSize(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1, ',', '.').' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1, ',', '.').' KB';
        }

        return $bytes.' B';
    }

    private function dateTime(?object $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)
                ->setTimezone(TenantContext::timezone())
                ->format('d-m-Y H:i');
        }

        return null;
    }
}
