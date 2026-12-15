<?php

namespace Tests\Feature\Reports;

use App\Jobs\GenerateReportExportJob;
use App\Models\AuditEvent;
use App\Models\FileObject;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\OutboxEvent;
use App\Models\ReportExport;
use App\Models\TenantContext;
use App\Services\Outbox\OutboxService;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class ReportExportTest extends ReportsTestCase
{
    public function test_export_request_commits_outbox_then_generates_file_and_notification_after_publish(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($user, $membership, $tenant);

        $this->post(route('reports.exports.store', array_merge(
            ['report' => ReportExport::TYPE_ATTENDANCE],
            $this->monthQuery(),
        )), [
            'report' => ReportExport::TYPE_ATTENDANCE,
            'format' => 'csv',
        ])->assertRedirect();

        [$export, $requested] = TenantContext::runWithoutTenant(fn (): array => [
            ReportExport::query()->withoutGlobalScopes()->firstOrFail(),
            OutboxEvent::query()->withoutGlobalScopes()->where('event_type', ReportExportService::EVENT_REQUESTED)->firstOrFail(),
        ]);

        $this->assertSame(ReportExport::STATUS_QUEUED, $export->status);
        $this->assertSame(OutboxEvent::STATUS_PENDING, $requested->status);
        $this->assertSame(0, TenantContext::runWithoutTenant(fn (): int => Notification::query()->withoutGlobalScopes()->count()));

        (new GenerateReportExportJob($export->id, $tenant->id))->handle(app(ReportExportService::class));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $this->assertSame(ReportExport::STATUS_SUCCEEDED, $export->status);
        $this->assertNotNull($export->file_id);

        $file = TenantContext::runWithoutTenant(fn (): FileObject => FileObject::query()->withoutGlobalScopes()->findOrFail($export->file_id));
        $this->assertSame(FileObject::SCAN_CLEAN, $file->scan_status);
        $this->assertTrue(Storage::disk($file->storage_disk)->exists($file->storage_key));

        $ready = TenantContext::runWithoutTenant(fn (): OutboxEvent => OutboxEvent::query()->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_READY)->firstOrFail());

        $this->assertTrue(app(OutboxService::class)->publish($ready->id, $tenant->id));
        $this->assertFalse(app(OutboxService::class)->publish($ready->id, $tenant->id));

        $notifications = TenantContext::runWithoutTenant(fn (): Collection => Notification::query()->withoutGlobalScopes()->get());
        $this->assertCount(1, $notifications);
        $this->assertSame('reports.export.ready', $notifications->first()->type);
        $this->assertSame($membership->id, $notifications->first()->notifiable_id);
        $this->assertSame('report_export', $notifications->first()->data['subject_type'] ?? null);
    }

    public function test_csv_export_has_fixed_columns_escapes_injection_and_downloads_for_owner(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $employee = $this->makeEmployee($tenant, 'EMP-001', '=HYPERLINK("http://evil.invalid")');
        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, $this->reportDate());

        $this->loginAs($user, $membership, $tenant);
        $this->post(route('reports.exports.store', array_merge(
            ['report' => ReportExport::TYPE_ATTENDANCE],
            $this->monthQuery(),
        )), [
            'report' => ReportExport::TYPE_ATTENDANCE,
            'format' => 'csv',
        ])->assertRedirect();

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->firstOrFail());
        (new GenerateReportExportJob($export->id, $tenant->id))->handle(app(ReportExportService::class));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $file = TenantContext::runWithoutTenant(fn (): FileObject => FileObject::query()->withoutGlobalScopes()->findOrFail($export->file_id));

        $content = Storage::disk($file->storage_disk)->get($file->storage_key);
        $this->assertIsString($content);
        $this->assertStringContainsString('employee_number,employee_name,work_date,shift,scheduled_in,scheduled_out,actual_in,actual_out,status,source', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringNotContainsString('NIK', $content);
        $this->assertStringNotContainsString('NPWP', $content);
        $this->assertStringNotContainsString('reason', $content);

        $response = $this->get(route('reports.exports.download', $export))->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('employee_number,employee_name', $response->streamedContent());
    }

    public function test_download_rechecks_expiry_and_revoked_permission(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $employee = $this->makeEmployee($tenant, 'EMP-001', 'Synthetic Employee');
        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee', $employee);

        $export = $this->makeReportExport($tenant, $ownerMembership);
        $this->attachCsvFile($tenant, $export, expiresAt: now()->addHour()->toDateTimeString());

        $this->loginAs($ownerUser, $ownerMembership, $tenant);
        $this->get(route('reports.exports.download', $export))->assertOk();

        $ownerMembership->syncRoles(['Auditor']);
        $this->get(route('reports.exports.download', $export))->assertForbidden();

        $ownerMembership->syncRoles(['Employee']);
        $export->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get(route('reports.exports.download', $export))->assertStatus(410);
    }

    public function test_queued_export_cannot_be_downloaded(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $export = $this->makeReportExport($tenant, $membership);

        $this->loginAs($user, $membership, $tenant);
        $this->get(route('reports.exports.download', $export))->assertStatus(409);
    }

    public function test_retry_is_failed_only_admin_only_and_idempotent(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee');
        [$adminUser, $adminMembership] = $this->makeMember($tenant, 'Admin');

        $export = $this->makeReportExport($tenant, $ownerMembership, [
            'status' => ReportExport::STATUS_FAILED,
            'attempts' => 2,
            'error_message' => 'File export gagal dibuat.',
        ]);

        $this->loginAs($adminUser, $adminMembership, $tenant);
        $this->post(route('reports.jobs.retry', $export))->assertRedirect(route('reports.exports.show', $export));
        $this->post(route('reports.jobs.retry', $export))->assertRedirect(route('reports.exports.show', $export));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $this->assertSame(ReportExport::STATUS_QUEUED, $export->status);
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => OutboxEvent::query()->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_REQUESTED)->count()));

        $this->post(route('reports.jobs.retry', $export), ['idempotency_key' => 'different-key'])->assertStatus(409);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);
        $this->post(route('reports.jobs.retry', $export))->assertForbidden();
    }

    public function test_retry_of_succeeded_export_is_conflict_and_cross_tenant_is_not_found(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');

        [$adminUser, $adminMembership] = $this->makeMember($alpha, 'Admin');
        [, $betaOwner] = $this->makeMember($beta, 'HR');

        $succeeded = $this->makeReportExport($alpha, $adminMembership);
        $this->attachCsvFile($alpha, $succeeded, expiresAt: now()->addHour()->toDateTimeString());
        $foreign = $this->makeReportExport($beta, $betaOwner, ['status' => ReportExport::STATUS_FAILED]);

        $this->loginAs($adminUser, $adminMembership, $alpha);

        $this->post(route('reports.jobs.retry', $succeeded))->assertStatus(409);
        $this->post(route('reports.jobs.retry', $foreign))->assertNotFound();
        $this->get(route('reports.exports.show', $foreign))->assertNotFound();
    }

    public function test_generation_rechecks_permission_and_fails_safely_when_revoked(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $export = $this->makeReportExport($tenant, $membership);
        $membership->syncRoles(['Auditor']);

        (new GenerateReportExportJob($export->id, $tenant->id))->handle(app(ReportExportService::class));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $this->assertSame(ReportExport::STATUS_FAILED, $export->status);
        $this->assertSame('Izin export dicabut.', $export->error_message);
        $this->assertNull($export->file_id);
        $this->assertSame(0, TenantContext::runWithoutTenant(fn (): int => FileObject::query()->withoutGlobalScopes()
            ->where('owner_type', 'report_export')->where('owner_id', $export->id)->count()));
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => OutboxEvent::query()->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_FAILED)->count()));
    }

    public function test_jobs_list_is_tenant_scoped(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');

        [$adminUser, $adminMembership] = $this->makeMember($alpha, 'Admin');
        [, $alphaOwner] = $this->makeMember($alpha, 'HR');
        [, $betaOwner] = $this->makeMember($beta, 'HR');

        $this->makeReportExport($alpha, $alphaOwner, ['correlation_id' => '01AAAAAAAAAAAAAAAAAAAAAAAA']);
        $this->makeReportExport($beta, $betaOwner, ['correlation_id' => '01BBBBBBBBBBBBBBBBBBBBBBBB']);

        $this->loginAs($adminUser, $adminMembership, $alpha);
        $this->get(route('reports.jobs'))
            ->assertOk()
            ->assertSee('01AAAAAAAAAAAAAAAAAAAAAAAA')
            ->assertDontSee('01BBBBBBBBBBBBBBBBBBBBBBBB');
    }

    public function test_download_and_generation_deny_when_hr_scope_is_narrowed_to_employee(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        $employee = $this->makeEmployee($tenant, 'EMP-001', 'Synthetic Employee');
        [$user, $membership] = $this->makeMember($tenant, 'HR', $employee);

        $succeeded = $this->makeReportExport($tenant, $membership);
        $this->attachCsvFile($tenant, $succeeded, expiresAt: now()->addHour()->toDateTimeString());
        $queued = $this->makeReportExport($tenant, $membership);

        $this->assertSame('all', $succeeded->requested_scope);

        // HR (tenant-wide) demoted to Employee (self) keeps report.export but
        // loses the tenant-wide scope that the export was requested with.
        $membership->syncRoles(['Employee']);

        $this->loginAs($user, $membership, $tenant);
        $this->get(route('reports.exports.download', $succeeded))->assertForbidden();

        (new GenerateReportExportJob($queued->id, $tenant->id))->handle(app(ReportExportService::class));

        $queued = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($queued->id));
        $this->assertSame(ReportExport::STATUS_FAILED, $queued->status);
        $this->assertSame('Cakupan data export sudah berubah.', $queued->error_message);
        $this->assertNull($queued->file_id);
    }

    public function test_leave_csv_contains_all_rows_beyond_the_page_size(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $employee = $this->makeEmployee($tenant, 'EMP-001', 'Synthetic Employee');
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);

        for ($i = 0; $i < 30; $i++) {
            $start = CarbonImmutable::parse('2026-01-01')->addDays($i)->toDateString();

            $this->makeRequest(
                $tenant,
                $employee,
                $policy,
                $account,
                $membership,
                $membership,
                [
                    'start_date' => $start,
                    'end_date' => $start,
                    'quantity' => '1.00',
                    'status' => LeaveRequest::STATUS_APPROVED,
                ],
            );
        }

        $export = $this->makeReportExport($tenant, $membership, [
            'report_type' => ReportExport::TYPE_LEAVE,
            'filters' => [
                'year' => '2026',
                'policy_id' => null,
                'status' => null,
                'org_unit_id' => null,
                'sort' => 'start_date',
                'direction' => 'desc',
                'per_page' => 25,
            ],
        ]);

        (new GenerateReportExportJob($export->id, $tenant->id))->handle(app(ReportExportService::class));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $file = TenantContext::runWithoutTenant(fn (): FileObject => FileObject::query()->withoutGlobalScopes()->findOrFail($export->file_id));
        $content = Storage::disk($file->storage_disk)->get($file->storage_key);

        $this->assertIsString($content);
        $lines = array_values(array_filter(explode("\n", trim($content))));
        $this->assertCount(31, $lines); // header + 30 requests
    }

    public function test_job_uses_tenant_timezone_for_late_calculation(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha'); // Asia/Jakarta
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $employee = $this->makeEmployee($tenant, 'EMP-001', 'Synthetic Employee');
        $shift = $this->makeShift($tenant);
        $workDate = '2026-12-10';
        $this->assignSchedule($tenant, $employee, $shift, $workDate);

        // 02:00 UTC is 09:00 WIB, one hour after the 08:00 shift start.
        $this->makeEvent($tenant, $employee, 'clock_in', '2026-12-10 02:00:00', $workDate);
        $this->makeEvent($tenant, $employee, 'clock_out', '2026-12-10 10:00:00', $workDate);

        $export = $this->makeReportExport($tenant, $membership, [
            'filters' => [
                'date_from' => $workDate,
                'date_to' => $workDate,
                'org_unit_id' => null,
                'status' => null,
                'sort' => 'work_date',
                'direction' => 'desc',
                'per_page' => 25,
            ],
        ]);

        (new GenerateReportExportJob($export->id, $tenant->id))->handle(app(ReportExportService::class));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $file = TenantContext::runWithoutTenant(fn (): FileObject => FileObject::query()->withoutGlobalScopes()->findOrFail($export->file_id));
        $content = Storage::disk($file->storage_disk)->get($file->storage_key);

        $this->assertIsString($content);
        $this->assertStringContainsString('09:00', $content);
        $this->assertStringContainsString('17:00', $content);
        $this->assertStringContainsString('Terlambat', $content);
    }

    public function test_retry_idempotency_conflict_is_409_and_key_is_bounded(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$adminUser, $adminMembership] = $this->makeMember($tenant, 'Admin');
        [, $owner] = $this->makeMember($tenant, 'Employee');

        $first = $this->makeReportExport($tenant, $owner, ['status' => ReportExport::STATUS_FAILED, 'attempts' => 1]);
        $second = $this->makeReportExport($tenant, $owner, ['status' => ReportExport::STATUS_FAILED, 'attempts' => 1]);

        $this->loginAs($adminUser, $adminMembership, $tenant);
        $this->post(route('reports.jobs.retry', $first), ['idempotency_key' => 'duplicate-key'])->assertRedirect();
        $this->post(route('reports.jobs.retry', $second), ['idempotency_key' => 'duplicate-key'])->assertStatus(409);

        $this->post(route('reports.jobs.retry', $second), [
            'idempotency_key' => str_repeat('a', 101),
        ])->assertStatus(422);
    }

    public function test_filters_hash_normalises_per_page_and_replays_duplicate_export(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [, $membership] = $this->makeMember($tenant, 'HR');
        $filters = [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'org_unit_id' => null,
            'status' => null,
            'sort' => 'work_date',
            'direction' => 'desc',
            'per_page' => 25,
        ];

        $outcome = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(ReportExportService::class)->request($membership, ReportExport::TYPE_ATTENDANCE, $filters),
            $membership,
            'Asia/Jakarta',
        );
        $stringPerPage = array_merge($filters, ['per_page' => '25']);
        $replay = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(ReportExportService::class)->request($membership, ReportExport::TYPE_ATTENDANCE, $stringPerPage),
            $membership,
            'Asia/Jakarta',
        );

        $this->assertFalse($outcome['replayed']);
        $this->assertTrue($replay['replayed']);
        $this->assertSame($outcome['export']->id, $replay['export']->id);
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => ReportExport::query()->withoutGlobalScopes()->count()));
    }

    public function test_retry_updates_correlation_and_audits_the_retry(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$adminUser, $adminMembership] = $this->makeMember($tenant, 'Admin');
        [, $owner] = $this->makeMember($tenant, 'Employee');
        $oldCorrelation = '01AAAAAAAAAAAAAAAAAAAAAAAA';
        $export = $this->makeReportExport($tenant, $owner, [
            'status' => ReportExport::STATUS_FAILED,
            'attempts' => 1,
            'correlation_id' => $oldCorrelation,
        ]);

        $this->loginAs($adminUser, $adminMembership, $tenant);
        $this->post(route('reports.jobs.retry', $export))->assertRedirect(route('reports.exports.show', $export));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $this->assertNotSame($oldCorrelation, $export->correlation_id);
        $this->assertNotNull($export->correlation_id);

        $audit = TenantContext::runWithoutTenant(fn (): AuditEvent => AuditEvent::query()->withoutGlobalScopes()
            ->where('action', 'reports.export.retry')->latest('created_at')->firstOrFail());
        $this->assertSame($export->correlation_id, $audit->correlation_id);
        $this->assertSame('report_export', $audit->entity_type);
        $this->assertSame($export->id, $audit->entity_id);
    }

    public function test_duplicate_export_requests_without_a_key_collapse_to_one_active_export(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($user, $membership, $tenant);

        $route = route('reports.exports.store', array_merge(
            ['report' => ReportExport::TYPE_ATTENDANCE],
            $this->monthQuery(),
        ));
        $payload = ['report' => ReportExport::TYPE_ATTENDANCE, 'format' => 'csv'];

        $this->post($route, $payload)->assertRedirect();
        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->firstOrFail());

        $this->post($route, $payload)->assertRedirect(route('reports.exports.show', $export));

        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => ReportExport::query()->withoutGlobalScopes()->count()));
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => OutboxEvent::query()->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_REQUESTED)->count()));
        $this->assertNotNull($export->active_key);
    }

    public function test_export_idempotency_key_replays_and_rejects_a_different_payload(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($user, $membership, $tenant);

        $query = $this->monthQuery();
        $route = route('reports.exports.store', array_merge(['report' => ReportExport::TYPE_ATTENDANCE], $query));
        $payload = [
            'report' => ReportExport::TYPE_ATTENDANCE,
            'format' => 'csv',
            'idempotency_key' => 'export-replay-key',
        ];

        $this->post($route, $payload)->assertRedirect();
        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->firstOrFail());

        $this->post($route, $payload)->assertRedirect(route('reports.exports.show', $export));
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => ReportExport::query()->withoutGlobalScopes()->count()));

        $changed = $this->monthQuery();
        $changed['date_from'] = CarbonImmutable::parse($changed['date_from'])->subMonthNoOverflow()->toDateString();
        $changed['date_to'] = CarbonImmutable::parse($changed['date_to'])->subMonthNoOverflow()->toDateString();

        $this->post(
            route('reports.exports.store', array_merge(['report' => ReportExport::TYPE_ATTENDANCE], $changed)),
            $payload,
        )->assertStatus(409);

        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => ReportExport::query()->withoutGlobalScopes()->count()));
    }

    public function test_active_key_is_cleared_after_generation_so_a_new_export_is_allowed(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($user, $membership, $tenant);

        $route = route('reports.exports.store', array_merge(
            ['report' => ReportExport::TYPE_ATTENDANCE],
            $this->monthQuery(),
        ));
        $payload = ['report' => ReportExport::TYPE_ATTENDANCE, 'format' => 'csv'];

        $this->post($route, $payload)->assertRedirect();
        $first = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->firstOrFail());

        (new GenerateReportExportJob($first->id, $tenant->id))->handle(app(ReportExportService::class));

        $first = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($first->id));
        $this->assertSame(ReportExport::STATUS_SUCCEEDED, $first->status);
        $this->assertNull($first->active_key);

        $this->post($route, $payload)->assertRedirect();
        $this->assertSame(2, TenantContext::runWithoutTenant(fn (): int => ReportExport::query()->withoutGlobalScopes()->count()));
    }

    public function test_stale_queued_export_is_reclaimed_so_a_new_request_can_proceed(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $filters = [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'org_unit_id' => null,
            'status' => null,
            'sort' => 'work_date',
            'direction' => 'desc',
            'per_page' => 25,
        ];
        $activeKey = ReportExportService::activeKey(
            $tenant->id,
            $membership->id,
            ReportExport::TYPE_ATTENDANCE,
            ReportFilters::hash(ReportExport::TYPE_ATTENDANCE, $filters),
        );

        $stale = $this->makeReportExport($tenant, $membership, [
            'filters' => $filters,
            'active_key' => $activeKey,
            'created_at' => now()->subHours(2)->toDateTimeString(),
            'updated_at' => now()->subHours(2)->toDateTimeString(),
        ]);

        $outcome = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(ReportExportService::class)->request($membership, ReportExport::TYPE_ATTENDANCE, $filters),
            $membership,
            'Asia/Jakarta',
        );

        $this->assertFalse($outcome['replayed']);
        $this->assertNotSame($stale->id, $outcome['export']->id);

        $stale = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($stale->id));
        $this->assertSame(ReportExport::STATUS_FAILED, $stale->status);
        $this->assertNull($stale->active_key);
        $this->assertSame(2, TenantContext::runWithoutTenant(fn (): int => ReportExport::query()->withoutGlobalScopes()->count()));
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => AuditEvent::query()
            ->withoutGlobalScopes()->where('action', 'reports.export.stale_reclaimed')->count()));
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => OutboxEvent::query()
            ->withoutGlobalScopes()->where('event_type', ReportExportService::EVENT_FAILED)->count()));
    }

    public function test_retry_reclaims_a_stale_queued_export_instead_of_conflicting(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$adminUser, $adminMembership] = $this->makeMember($tenant, 'Admin');
        [, $owner] = $this->makeMember($tenant, 'Employee');

        $export = $this->makeReportExport($tenant, $owner, [
            'created_at' => now()->subHours(2)->toDateTimeString(),
            'updated_at' => now()->subHours(2)->toDateTimeString(),
        ]);

        $this->loginAs($adminUser, $adminMembership, $tenant);
        $this->post(route('reports.jobs.retry', $export))->assertRedirect(route('reports.exports.show', $export));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $this->assertSame(ReportExport::STATUS_QUEUED, $export->status);
        $this->assertNotNull($export->active_key);
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => OutboxEvent::query()->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_REQUESTED)->count()));
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => AuditEvent::query()
            ->withoutGlobalScopes()->where('action', 'reports.export.stale_reclaimed')->count()));
    }

    public function test_legacy_adoption_collapses_only_queued_duplicates_and_audits_them(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $filters = [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'org_unit_id' => null,
            'status' => null,
            'sort' => 'work_date',
            'direction' => 'desc',
            'per_page' => 25,
        ];

        $first = $this->makeReportExport($tenant, $membership, ['filters' => $filters]);
        $second = $this->makeReportExport($tenant, $membership, ['filters' => $filters]);
        $running = $this->makeReportExport($tenant, $membership, [
            'filters' => $filters,
            'status' => ReportExport::STATUS_RUNNING,
        ]);

        $outcome = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(ReportExportService::class)->request($membership, ReportExport::TYPE_ATTENDANCE, $filters),
            $membership,
            'Asia/Jakarta',
        );

        $this->assertTrue($outcome['replayed']);
        $this->assertContains($outcome['export']->id, [$first->id, $second->id]);

        $first = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($first->id));
        $second = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($second->id));
        $running = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($running->id));

        $this->assertSame(ReportExport::STATUS_RUNNING, $running->status);
        $this->assertNull($running->active_key);
        $this->assertSame(1, collect([$first, $second])->where('status', ReportExport::STATUS_FAILED)->count());
        $this->assertSame(1, collect([$first, $second])->whereNotNull('active_key')->count());
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => AuditEvent::query()
            ->withoutGlobalScopes()->where('action', 'reports.export.duplicate_collapsed')->count()));
    }

    public function test_attendance_csv_streams_all_rows_across_employee_chunks(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $shift = $this->makeShift($tenant);
        $date = '2026-12-10';
        $names = [];

        // First chunk: 100 "Zulu" employees. Second chunk: 5 "Alpha" employees.
        // Global employee_name sort must interleave chunks (Alpha first), and
        // non-padded names prove a lexical order, not an id/chunk order.
        for ($i = 0; $i < 100; $i++) {
            $name = 'Zulu '.$i;
            $names[] = $name;
            $employee = $this->makeEmployee($tenant, sprintf('EMP-CSV-Z%03d', $i), $name);
            $this->assignSchedule($tenant, $employee, $shift, $date);
        }

        for ($i = 0; $i < 5; $i++) {
            $name = 'Alpha '.$i;
            $names[] = $name;
            $employee = $this->makeEmployee($tenant, sprintf('EMP-CSV-A%03d', $i), $name);
            $this->assignSchedule($tenant, $employee, $shift, $date);
        }

        $export = $this->makeReportExport($tenant, $membership, [
            'filters' => [
                'date_from' => $date,
                'date_to' => $date,
                'org_unit_id' => null,
                'status' => null,
                'sort' => 'employee_name',
                'direction' => 'asc',
                'per_page' => 25,
            ],
        ]);

        (new GenerateReportExportJob($export->id, $tenant->id))->handle(app(ReportExportService::class));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $file = TenantContext::runWithoutTenant(fn (): FileObject => FileObject::query()->withoutGlobalScopes()->findOrFail($export->file_id));
        $content = Storage::disk($file->storage_disk)->get($file->storage_key);

        $this->assertIsString($content);
        $lines = array_values(array_filter(explode("\n", trim($content))));
        $this->assertCount(106, $lines); // header + 105 employees across two chunks

        $rows = array_map(static fn (string $line): array => str_getcsv($line), $lines);
        $header = array_shift($rows);
        $this->assertSame('employee_name', $header[1]);

        $expected = $names;
        usort($expected, static fn (string $left, string $right): int => strcasecmp($left, $right));
        $this->assertSame($expected, array_map(static fn (array $row): string => (string) $row[1], $rows));
        $this->assertSame('Alpha 0', $rows[0][1]);
    }
}
