<?php

namespace Tests\Feature\Reports;

use App\Models\OutboxEvent;
use App\Models\ReportExport;
use App\Models\TenantContext;
use App\Services\Reports\ReportExportService;
use Illuminate\Support\Facades\Queue;

/**
 * T15 integration: job/export state rendering (queued/running/succeeded/failed)
 * and Admin-only retry with idempotency/409 guards.
 */
class ReportJobStateE2ETest extends ReportsTestCase
{
    public function test_job_states_render_and_retry_is_admin_only_and_conflict_safe(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Job States');
        [$adminUser, $adminMembership] = $this->makeMember($tenant, 'Admin');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        [$auditorUser, $auditorMembership] = $this->makeMember($tenant, 'Auditor');

        $queued = $this->makeReportExport($tenant, $hrMembership, [
            'correlation_id' => '01JOBQUEUED000000000000000',
        ]);
        $running = $this->makeReportExport($tenant, $hrMembership, [
            'status' => ReportExport::STATUS_RUNNING,
            'attempts' => 1,
            'started_at' => now(),
            'correlation_id' => '01JOBRUNNING00000000000000',
        ]);
        $succeeded = $this->makeReportExport($tenant, $hrMembership, [
            'correlation_id' => '01JOBSUCCEEDED00000000000',
        ]);
        $this->attachCsvFile(
            $tenant,
            $succeeded,
            "employee_number,employee_name\nEMP-001,Ready\n",
            expiresAt: now()->addHour()->toDateTimeString(),
        );
        $failed = $this->makeReportExport($tenant, $hrMembership, [
            'status' => ReportExport::STATUS_FAILED,
            'attempts' => 2,
            'finished_at' => now(),
            'error_message' => 'File export gagal dibuat.',
            'correlation_id' => '01JOBFAILED000000000000000',
        ]);

        $this->loginAs($adminUser, $adminMembership, $tenant);

        $jobs = $this->get(route('reports.jobs'))
            ->assertOk()
            ->assertSee('01JOBQUEUED000000000000000')
            ->assertSee('01JOBRUNNING00000000000000')
            ->assertSee('01JOBSUCCEEDED00000000000')
            ->assertSee('01JOBFAILED000000000000000')
            ->assertSee('data-job-status="queued"', false)
            ->assertSee('data-job-status="running"', false)
            ->assertSee('data-job-status="succeeded"', false)
            ->assertSee('data-job-status="failed"', false)
            ->assertSee('Antre')
            ->assertSee('Berjalan')
            ->assertSee('Berhasil')
            ->assertSee('Gagal')
            ->assertSee('Tidak dapat diulang')
            ->assertSee(route('reports.jobs.retry', $failed), false)
            ->assertDontSee(route('reports.jobs.retry', $queued), false)
            ->assertDontSee(route('reports.jobs.retry', $running), false)
            ->assertDontSee(route('reports.jobs.retry', $succeeded), false);

        $this->assertSame(4, $jobs->viewData('table')['pagination']['total']);

        $this->get(route('reports.exports.show', $queued))
            ->assertOk()
            ->assertSee('data-t15-download-state="preparing"', false)
            ->assertDontSee('data-t15-download-link', false);

        $this->get(route('reports.exports.show', $running))
            ->assertOk()
            ->assertSee('data-t15-download-state="preparing"', false)
            ->assertDontSee('data-t15-download-link', false);

        $this->get(route('reports.exports.show', $succeeded))
            ->assertOk()
            ->assertSee('data-t15-download-state="ready"', false)
            ->assertSee('data-t15-download-link', false)
            ->assertSee(route('reports.exports.download', $succeeded), false);

        $this->get(route('reports.exports.show', $failed))
            ->assertOk()
            ->assertSee('data-t15-download-state="failed"', false)
            ->assertSee('data-t15-download-failed', false)
            ->assertSee('data-t15-export-retry-form', false);

        // Non-failed exports cannot be retried: 409 without changing state.
        $this->post(route('reports.jobs.retry', $queued))->assertStatus(409);
        $this->post(route('reports.jobs.retry', $running))->assertStatus(409);

        $queued = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($queued->id));
        $running = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($running->id));
        $this->assertSame(ReportExport::STATUS_QUEUED, $queued->status);
        $this->assertSame(ReportExport::STATUS_RUNNING, $running->status);

        // Failed export retry is idempotent: replay returns 302 with one job.
        $this->post(route('reports.jobs.retry', $failed), ['idempotency_key' => 'retry-once'])->assertRedirect(route('reports.exports.show', $failed));
        $this->post(route('reports.jobs.retry', $failed), ['idempotency_key' => 'retry-once'])->assertRedirect(route('reports.exports.show', $failed));

        $failed = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($failed->id));
        $this->assertSame(ReportExport::STATUS_QUEUED, $failed->status);
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => OutboxEvent::query()
            ->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_REQUESTED)
            ->count()));

        // Same idempotency key replayed against a different export payload is
        // an IdempotencyService conflict (not the export state guard): the
        // second export is already `failed`, yet the key rejects the request.
        $anotherFailed = $this->makeReportExport($tenant, $hrMembership, [
            'status' => ReportExport::STATUS_FAILED,
            'attempts' => 1,
            'finished_at' => now(),
            'error_message' => 'File export gagal dibuat.',
            'correlation_id' => '01JOBFAILED200000000000000',
        ]);

        $this->post(route('reports.jobs.retry', $anotherFailed), ['idempotency_key' => 'retry-once'])
            ->assertStatus(409)
            ->assertSee('Kunci idempotensi sudah dipakai untuk permintaan lain.');

        $anotherFailed = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($anotherFailed->id));
        $this->assertSame(ReportExport::STATUS_FAILED, $anotherFailed->status);
        $this->assertSame(1, $anotherFailed->attempts);
        $this->assertSame('01JOBFAILED200000000000000', $anotherFailed->correlation_id);
        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => OutboxEvent::query()
            ->withoutGlobalScopes()
            ->where('event_type', ReportExportService::EVENT_REQUESTED)
            ->count()));

        // HR and Auditor are denied retry.
        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->post(route('reports.jobs.retry', $failed))->assertForbidden();

        $this->loginAs($auditorUser, $auditorMembership, $tenant);
        $this->post(route('reports.jobs.retry', $failed))->assertForbidden();
    }
}
