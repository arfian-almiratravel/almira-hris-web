<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Models\TenantContext;
use App\Services\Reports\ReportExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/**
 * Generate one fixed CSV export (T15 contract §0/§2.5, AC-T15-1/2/4).
 *
 * The job carries a trusted tenant id and runs only inside
 * `TenantContext::runForTenant()`. Failures are recorded on the export row
 * (safe message) and are retried manually by Admin, never by silently creating
 * duplicate files.
 */
class GenerateReportExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public string $exportId,
        public string $tenantId,
        public ?string $correlationId = null,
    ) {}

    public function handle(ReportExportService $exports): void
    {
        if ($this->tenantId === '' || $this->exportId === '') {
            throw new RuntimeException('Report export job requires a trusted tenant and export id.');
        }

        // The queue worker has no HTTP middleware: load the tenant timezone
        // explicitly so work_date/late calculations are tenant-local, not UTC.
        $timezone = Tenant::query()->whereKey($this->tenantId)->value('timezone');

        TenantContext::runForTenant(
            $this->tenantId,
            function () use ($exports): void {
                $exports->generate($this->exportId, $this->tenantId, $this->correlationId);
            },
            timezone: is_string($timezone) && $timezone !== '' ? $timezone : null,
        );
    }
}
