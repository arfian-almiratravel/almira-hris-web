<?php

namespace Tests\Integration\Reports;

use App\Models\FileObject;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\ReportExport;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use App\Notifications\NotificationOutboxHandlers;
use App\Services\Files\FileOwnerRegistry;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportScopeResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Integration\Leave\LeaveMySqlTestCase;

/**
 * Shared MySQL fixtures for T15 report/notification integration tests.
 *
 * Real transactions/locks on `almira_test` only. Synthetic tenants/employees.
 */
abstract class ReportMySqlTestCase extends LeaveMySqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        FileOwnerRegistry::register('report_export', ReportExport::class);
        NotificationOutboxHandlers::register();
        TenantContext::clear();
    }

    protected function loginAs(Membership $membership, Tenant $tenant): User
    {
        $user = $membership->user;

        $this->actingAs($user);
        $this->withSession([
            'auth.tenant_id' => $membership->tenant_id,
            'auth.membership_id' => $membership->id,
            'auth.membership_role' => (string) ($membership->getRoleNames()->first() ?? 'Employee'),
            'auth.tenant_name' => $tenant->name,
            'auth.authenticated_at' => now()->timestamp,
            'auth.absolute_expires_at' => now()->addHours(12)->timestamp,
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $overrides
     */
    protected function makeReportExport(Tenant $tenant, Membership $owner, array $filters = [], array $overrides = []): ReportExport
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $owner, $filters, $overrides): ReportExport {
            $reportType = (string) ($overrides['report_type'] ?? ReportExport::TYPE_ATTENDANCE);
            $snapshot = TenantContext::runForTenant(
                $tenant->id,
                fn (): array => app(ReportScopeResolver::class)->snapshot($owner),
                $owner,
                'Asia/Jakarta',
            );
            $filters = $filters !== [] ? $filters : [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'org_unit_id' => null,
                'status' => null,
                'sort' => 'work_date',
                'direction' => 'desc',
                'per_page' => 25,
            ];

            $export = new ReportExport;
            $export->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'requested_by_membership_id' => $owner->id,
                'report_type' => $reportType,
                'format' => ReportExport::FORMAT_CSV,
                'filters' => ReportFilters::normalize($reportType, $filters),
                'filters_hash' => ReportFilters::hash($reportType, $filters),
                'requested_scope' => $snapshot['scope'],
                'requested_scope_hash' => $snapshot['hash'],
                'status' => ReportExport::STATUS_QUEUED,
                'attempts' => 0,
                'correlation_id' => null,
                'started_at' => null,
                'finished_at' => null,
                'expires_at' => null,
                'file_id' => null,
                'error_message' => null,
            ], $overrides))->save();

            return $export;
        });
    }

    protected function attachCsvFile(Tenant $tenant, ReportExport $export, ?string $expiresAt = null): FileObject
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $export, $expiresAt): FileObject {
            $content = "employee_number,employee_name\nEMP-001,Synthetic Employee\n";
            $key = 'files/t15/'.$export->id.'/'.$export->id.'.csv';
            Storage::disk('local')->put($key, $content);

            $file = new FileObject;
            $file->forceFill([
                'tenant_id' => $tenant->id,
                'owner_type' => 'report_export',
                'owner_id' => $export->id,
                'storage_disk' => 'local',
                'storage_key' => $key,
                'original_name' => 'laporan-'.$export->report_type.'.csv',
                'mime_type' => 'text/csv',
                'size_bytes' => strlen($content),
                'checksum_sha256' => hash('sha256', $content),
                'scan_status' => FileObject::SCAN_CLEAN,
                'visibility' => FileObject::VISIBILITY_PRIVATE,
                'expires_at' => $expiresAt,
            ])->save();

            $export->forceFill([
                'status' => ReportExport::STATUS_SUCCEEDED,
                'attempts' => 1,
                'started_at' => now(),
                'finished_at' => now(),
                'expires_at' => $expiresAt,
                'file_id' => $file->id,
            ])->save();

            return $file;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function makeNotification(Tenant $tenant, Membership $owner, array $data = []): Notification
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $owner, $data): Notification {
            $notification = new Notification;
            $notification->forceFill([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'type' => 'test.notification',
                'notifiable_type' => (new Membership)->getMorphClass(),
                'notifiable_id' => $owner->id,
                'data' => array_merge([
                    'title' => 'Notifikasi MySQL',
                    'message' => 'Pesan sintetis.',
                    'data_minimal' => [],
                ], $data),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ])->save();

            return $notification;
        });
    }

    /**
     * @return array{date_from:string,date_to:string}
     */
    protected function monthQuery(): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta');

        return [
            'date_from' => $today->startOfMonth()->toDateString(),
            'date_to' => $today->endOfMonth()->toDateString(),
        ];
    }

    protected function makeEmployeeMember(Tenant $tenant, string $role, string $number, string $name): array
    {
        $employee = $this->makeEmployee($tenant, $number, $name);
        $membership = $this->makeMember($tenant, $role, $employee);

        return [$employee, $membership];
    }
}
