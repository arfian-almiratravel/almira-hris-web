<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportAttendanceRequest;
use App\Http\Requests\Reports\ReportExportRequest;
use App\Http\Requests\Reports\ReportLeaveRequest;
use App\Http\Requests\Reports\ReportRetryRequest;
use App\Models\AuditEvent;
use App\Models\FileObject;
use App\Models\Membership;
use App\Models\ReportExport;
use App\Models\TenantContext;
use App\Policies\ReportJobPolicy;
use App\Policies\ReportPolicy;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use App\Services\Files\FileDownloadDeniedException;
use App\Services\Files\FileService;
use App\Services\Outbox\IdempotencyConflictException;
use App\Services\Reports\ExportStateException;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * T15 fixed reports, export jobs and authorized CSV download (contract §1–§4).
 *
 * Thin controller: Form Requests validate, Policies authorize, the report
 * services own tenant scope/field masking and the export lifecycle. Blade views
 * are FE-owned and receive only contract-shaped arrays.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportQueryService $reports,
        private readonly ReportExportService $exports,
        private readonly FileService $files,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): View|SymfonyResponse
    {
        $membership = $this->membership();

        if (! $this->reportPolicy()->viewAny($request->user())
            && ! $this->jobPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Laporan tidak tersedia untuk peran ini.', 'reports.index.denied');
        }

        return view('reports.index', array_merge(
            $this->reports->shell($request, $membership, 'Laporan', 'reports', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Laporan', 'href' => null],
            ]),
            $this->reports->hub($membership),
        ));
    }

    public function attendance(ReportAttendanceRequest $request): View|SymfonyResponse
    {
        if (! $this->reportPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Anda tidak memiliki izin untuk melihat laporan absensi.', 'reports.attendance.denied');
        }

        $membership = $this->membership();

        return view('reports.attendance', array_merge(
            $this->reports->shell($request, $membership, 'Laporan absensi', 'reports-attendance', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Laporan', 'href' => route('reports.index')],
                ['label' => 'Absensi', 'href' => null],
            ]),
            $this->reports->attendance($request->validated(), $membership),
        ));
    }

    public function leave(ReportLeaveRequest $request): View|SymfonyResponse
    {
        if (! $this->reportPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Anda tidak memiliki izin untuk melihat laporan cuti.', 'reports.leave.denied');
        }

        $membership = $this->membership();

        return view('reports.leave', array_merge(
            $this->reports->shell($request, $membership, 'Laporan cuti', 'reports-leave', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Laporan', 'href' => route('reports.index')],
                ['label' => 'Cuti', 'href' => null],
            ]),
            $this->reports->leave($request->validated(), $membership),
        ));
    }

    public function requestExport(ReportExportRequest $request, string $report): RedirectResponse|SymfonyResponse
    {
        $membership = $this->membership();
        $validated = $request->validated();

        if (! in_array($report, ReportExport::TYPES, true)
            || (string) $validated['report'] !== $report) {
            return $this->invalid($request, 'Jenis laporan export tidak valid.', route('reports.index'));
        }

        if (! $this->reportPolicy()->requestExport($request->user(), $report)) {
            return $this->forbidden($request, 'Export tidak tersedia untuk peran atau izin ini.', 'reports.export.denied');
        }

        try {
            $outcome = $this->exports->request(
                actor: $membership,
                reportType: $report,
                filters: $this->filtersFromRequest($request, $report),
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                idempotencyKey: is_string($validated['idempotency_key'] ?? null)
                    ? $validated['idempotency_key']
                    : null,
            );
        } catch (IdempotencyConflictException) {
            return $this->conflict($request, 'Kunci idempotensi sudah dipakai untuk permintaan export lain.', route('reports.index'));
        } catch (ExportStateException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('reports.index'));
        }

        session()->flash('status', 'Export sedang diproses.');

        return redirect()->route('reports.exports.show', $outcome['export']);
    }

    public function showExport(Request $request, string $export): View|SymfonyResponse
    {
        $export = $this->findExport($export);

        if (! $this->reportPolicy()->viewExport($request->user(), $export)) {
            return $this->forbidden($request, 'Anda tidak memiliki izin membuka export ini.', 'reports.export.view', $export->id);
        }

        $membership = $this->membership();
        $detail = $this->exports->detail(
            export: $export,
            canDownload: $this->reportPolicy()->downloadExport($request->user(), $export)
                && $this->exports->scopeAllowsCurrent($export, $membership),
            canRetry: $this->jobPolicy()->retry($request->user(), $export),
        );

        return view('reports.exports.show', array_merge(
            $this->reports->shell($request, $membership, 'Status export', 'jobs', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Laporan', 'href' => route('reports.index')],
                ['label' => 'Job & export', 'href' => route('reports.jobs')],
                ['label' => 'Status export', 'href' => null],
            ]),
            ['export' => $detail],
        ));
    }

    public function downloadExport(Request $request, string $export): SymfonyResponse
    {
        $export = $this->findExport($export);
        $membership = $this->membership();

        if (! $this->reportPolicy()->downloadExport($request->user(), $export)
            || ! $this->exports->scopeAllowsCurrent($export, $membership)) {
            return $this->forbidden($request, 'Izin unduh export dicabut atau cakupan data berubah.', 'reports.export.download', $export->id);
        }

        if ($export->isQueued() || $export->isRunning()) {
            return $this->conflict($request, 'File sedang disiapkan. Coba lagi setelah export berhasil.', route('reports.exports.show', $export));
        }

        if (! $export->isSucceeded()) {
            return $this->conflict($request, 'Export gagal; tidak ada file yang dapat diunduh.', route('reports.exports.show', $export));
        }

        if ($export->isExpired()) {
            return $this->expired($request, $export);
        }

        $file = $export->file;

        if (! $file instanceof FileObject
            || $file->owner_type !== 'report_export'
            || $file->owner_id !== $export->id) {
            return $this->forbidden($request, 'File export tidak tersedia.', 'reports.export.download', $export->id);
        }

        try {
            $content = $this->files->downloadContent(
                $file,
                fn (FileObject $candidate): bool => $candidate->owner_type === 'report_export'
                    && $candidate->owner_id === $export->id
                    && $this->reportPolicy()->downloadExport($request->user(), $export),
            );
        } catch (FileDownloadDeniedException $exception) {
            if ($exception->reason === 'expired') {
                return $this->expired($request, $export);
            }

            return $this->forbidden($request, 'File export belum dapat diunduh.', 'reports.export.download', $export->id);
        }

        $this->audit->recordSuccess(new AuditContext(
            action: 'reports.export.download',
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: 'report_export',
            entityId: $export->id,
            correlationId: $this->correlation($request),
            changedFields: [],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        ));

        return response()->streamDownload(static function () use ($content): void {
            echo $content;
        }, $file->original_name, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
        ]);
    }

    public function jobs(Request $request): View|SymfonyResponse
    {
        if (! $this->jobPolicy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Akses job dan export hanya untuk Admin; Auditor hanya metadata.', 'reports.jobs.denied');
        }

        $membership = $this->membership();
        $data = $this->reports->jobs($membership);
        $data['permissionRevoked'] = false;
        $data['exportExpired'] = false;

        $latest = ReportExport::query()->orderByDesc('created_at')->orderByDesc('id')->first();

        if ($latest instanceof ReportExport) {
            $data['export'] = $this->exports->detail(
                export: $latest,
                canDownload: $this->reportPolicy()->downloadExport($request->user(), $latest)
                    && $this->exports->scopeAllowsCurrent($latest, $membership),
                canRetry: $this->jobPolicy()->retry($request->user(), $latest),
                metadataOnly: ! $this->reportPolicy()->viewExport($request->user(), $latest),
            );
            // Single source: the export service decides revoked vs unavailable.
            $data['permissionRevoked'] = (bool) ($data['export']['revoked'] ?? false);
            $data['exportExpired'] = (bool) ($data['export']['expired'] ?? false);
        }

        return view('reports.jobs', array_merge(
            $this->reports->shell($request, $membership, 'Job & export', 'jobs', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Laporan', 'href' => route('reports.index')],
                ['label' => 'Job & export', 'href' => null],
            ]),
            $data,
        ));
    }

    public function retryJob(ReportRetryRequest $request, string $job): RedirectResponse|SymfonyResponse
    {
        $job = $this->findExport($job);

        if (! $this->jobPolicy()->retry($request->user(), $job)) {
            return $this->forbidden($request, 'Hanya Admin yang dapat menjadwalkan ulang export gagal.', 'reports.export.retry', $job->id);
        }

        $key = $request->validated()['idempotency_key'] ?? null;
        $membership = $this->membership();

        try {
            $outcome = $this->exports->retry(
                actor: $membership,
                export: $job,
                idempotencyKey: is_string($key) ? $key : null,
                correlationId: $this->correlation($request),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (IdempotencyConflictException) {
            return $this->conflict($request, 'Kunci idempotensi sudah dipakai untuk permintaan lain.', route('reports.exports.show', $job));
        } catch (ExportStateException $exception) {
            return $this->conflict($request, $exception->getMessage(), route('reports.exports.show', $job));
        }

        session()->flash('status', 'Job dijadwalkan ulang.');

        return redirect()->route('reports.exports.show', $outcome['export']);
    }

    /**
     * @return array<string, mixed>
     */
    private function filtersFromRequest(Request $request, string $report): array
    {
        if ($report === ReportExport::TYPE_LEAVE) {
            return [
                'year' => (string) $request->input('year', ''),
                'policy_id' => $request->input('policy_id'),
                'status' => $request->input('status'),
                'org_unit_id' => $request->input('org_unit_id'),
                'sort' => $request->input('sort', 'start_date'),
                'direction' => $request->input('direction', 'desc'),
                'per_page' => $request->input('per_page', 25),
            ];
        }

        return [
            'date_from' => (string) $request->input('date_from', ''),
            'date_to' => (string) $request->input('date_to', ''),
            'org_unit_id' => $request->input('org_unit_id'),
            'status' => $request->input('status'),
            'sort' => $request->input('sort', 'work_date'),
            'direction' => $request->input('direction', 'desc'),
            'per_page' => $request->input('per_page', 25),
        ];
    }

    private function membership(): Membership
    {
        $membership = TenantContext::membership();

        if (! $membership instanceof Membership) {
            abort(404);
        }

        return $membership;
    }

    private function findExport(string $id): ReportExport
    {
        $export = ReportExport::query()->whereKey($id)->first();

        if (! $export instanceof ReportExport) {
            abort(404);
        }

        return $export;
    }

    private function reportPolicy(): ReportPolicy
    {
        return app(ReportPolicy::class);
    }

    private function jobPolicy(): ReportJobPolicy
    {
        return app(ReportJobPolicy::class);
    }

    private function expired(Request $request, ReportExport $export): Response
    {
        $this->recordDenied($request, 'reports.export.download.expired', $export->id);

        return response()->view('errors.t11-403', [
            'pageError' => [
                'message' => 'Tautan unduhan sudah kedaluwarsa. Buat export baru untuk mendapatkan file terbaru.',
                'correlation' => $this->correlation($request),
                'retryHref' => route('reports.exports.show', $export),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 410);
    }

    private function correlation(Request $request): ?string
    {
        $correlation = $request->attributes->get('correlation_id');

        return is_string($correlation) && $correlation !== '' ? $correlation : null;
    }

    private function recordDenied(Request $request, string $action, ?string $entityId = null): void
    {
        if (! TenantContext::hasTenant()) {
            return;
        }

        $context = new AuditContext(
            action: $action,
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: $entityId !== null ? 'report_export' : null,
            entityId: $entityId,
            correlationId: $this->correlation($request),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        try {
            $this->audit->recordDenied($context);
        } catch (AuditTransactionSafetyException) {
            if (app()->environment('testing')) {
                $this->audit->record($context->withOutcome(AuditEvent::OUTCOME_DENIED));
            }
        }
    }

    private function forbidden(Request $request, string $message, string $action, ?string $entityId = null): Response
    {
        $this->recordDenied($request, $action, $entityId);

        return response()->view('errors.t11-403', [
            'pageError' => [
                'message' => $message,
                'correlation' => $this->correlation($request),
                'retryHref' => route('reports.index'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 403);
    }

    private function conflict(Request $request, string $message, string $retryHref): Response
    {
        return response()->view('errors.t11-409', [
            'pageError' => [
                'message' => $message,
                'correlation' => $this->correlation($request),
                'retryHref' => $retryHref,
            ],
            'stale' => null,
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 409);
    }

    private function invalid(Request $request, string $message, string $retryHref): Response
    {
        return response()->view('errors.t11-422', [
            'pageError' => [
                'message' => $message,
                'correlation' => $this->correlation($request),
                'retryHref' => $retryHref,
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 422);
    }
}
