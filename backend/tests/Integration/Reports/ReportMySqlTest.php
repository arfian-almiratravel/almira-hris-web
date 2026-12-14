<?php

namespace Tests\Integration\Reports;

use App\Jobs\GenerateReportExportJob;
use App\Models\FileObject;
use App\Models\Notification;
use App\Models\OutboxEvent;
use App\Models\ReportExport;
use App\Models\TenantContext;
use App\Services\Outbox\OutboxService;
use App\Services\Reports\ReportExportService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class ReportMySqlTest extends ReportMySqlTestCase
{
    public function test_retry_is_idempotent_and_tenant_scoped_with_real_transactions(): void
    {
        Queue::fake();

        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');

        $admin = $this->makeMember($alpha, 'Admin');
        $alphaOwner = $this->makeMember($alpha, 'Employee');
        $betaOwner = $this->makeMember($beta, 'Employee');

        $export = $this->makeReportExport($alpha, $alphaOwner, overrides: [
            'status' => ReportExport::STATUS_FAILED,
            'attempts' => 1,
        ]);
        $foreign = $this->makeReportExport($beta, $betaOwner, overrides: [
            'status' => ReportExport::STATUS_FAILED,
            'attempts' => 1,
        ]);

        $this->loginAs($admin, $alpha);

        $this->post(route('reports.jobs.retry', $export))->assertRedirect(route('reports.exports.show', $export));
        $this->post(route('reports.jobs.retry', $export))->assertRedirect(route('reports.exports.show', $export));
        $this->post(route('reports.jobs.retry', $foreign))->assertNotFound();

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $this->assertSame(ReportExport::STATUS_QUEUED, $export->status);
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => OutboxEvent::query()->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_REQUESTED)->count()));
    }

    public function test_download_rechecks_expiry_permission_and_file_scan(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $employee = $this->makeEmployee($tenant, 'EMP-001', 'Synthetic Employee');
        $owner = $this->makeMember($tenant, 'Employee', $employee);
        $export = $this->makeReportExport($tenant, $owner);
        $this->attachCsvFile($tenant, $export, expiresAt: now()->addHour()->toDateTimeString());

        $this->loginAs($owner, $tenant);
        $this->get(route('reports.exports.download', $export))->assertOk();

        $owner->syncRoles(['Auditor']);
        $this->get(route('reports.exports.download', $export))->assertForbidden();

        $owner->syncRoles(['Employee']);
        $export->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get(route('reports.exports.download', $export))->assertStatus(410);

        $export->forceFill(['expires_at' => now()->addHour()])->save();
        $file = TenantContext::runWithoutTenant(fn (): FileObject => FileObject::query()->withoutGlobalScopes()->findOrFail($export->file_id));
        $file->forceFill(['scan_status' => FileObject::SCAN_REJECTED])->save();
        $this->get(route('reports.exports.download', $export))->assertForbidden();
    }

    public function test_notification_read_idempotent_and_cross_tenant_not_found(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');

        $owner = $this->makeMember($alpha, 'Employee');
        $betaOwner = $this->makeMember($beta, 'Employee');

        $own = $this->makeNotification($alpha, $owner);
        $foreign = $this->makeNotification($beta, $betaOwner);

        $this->loginAs($owner, $alpha);

        $this->post(route('notifications.read', $own))->assertRedirect();
        $first = TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($own->id)->read_at?->toDateTimeString());
        $this->post(route('notifications.read', $own))->assertRedirect();
        $second = TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($own->id)->read_at?->toDateTimeString());

        $this->assertNotNull($first);
        $this->assertSame($first, $second);
        $this->post(route('notifications.read', $foreign))->assertNotFound();
    }

    public function test_generation_writes_private_file_and_notifies_after_outbox_publish(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        $owner = $this->makeMember($tenant, 'HR');
        $export = $this->makeReportExport($tenant, $owner);
        $tenantId = $tenant->id;

        (new GenerateReportExportJob($export->id, $tenantId))->handle(app(ReportExportService::class));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $this->assertSame(ReportExport::STATUS_SUCCEEDED, $export->status);

        $file = TenantContext::runWithoutTenant(fn (): FileObject => FileObject::query()->withoutGlobalScopes()->findOrFail($export->file_id));
        $this->assertTrue(Storage::disk($file->storage_disk)->exists($file->storage_key));

        $ready = TenantContext::runWithoutTenant(fn (): OutboxEvent => OutboxEvent::query()->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_READY)->firstOrFail());

        $this->assertTrue(app(OutboxService::class)->publish($ready->id, $tenantId));
        $this->assertFalse(app(OutboxService::class)->publish($ready->id, $tenantId));

        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => Notification::query()->withoutGlobalScopes()->count()));
    }

    public function test_download_denied_after_hr_scope_is_narrowed_to_employee(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $employee = $this->makeEmployee($tenant, 'EMP-001', 'Synthetic Employee');
        $owner = $this->makeMember($tenant, 'HR', $employee);
        $export = $this->makeReportExport($tenant, $owner);
        $this->attachCsvFile($tenant, $export, expiresAt: now()->addHour()->toDateTimeString());

        $this->assertSame('all', $export->requested_scope);

        $owner->syncRoles(['Employee']);

        $this->loginAs($owner, $tenant);
        $this->get(route('reports.exports.download', $export))->assertForbidden();
    }
}
