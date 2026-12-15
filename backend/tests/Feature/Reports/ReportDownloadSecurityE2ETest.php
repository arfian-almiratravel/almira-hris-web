<?php

namespace Tests\Feature\Reports;

use App\Models\AuditEvent;
use App\Models\FileObject;
use App\Models\ReportExport;
use App\Models\TenantContext;

/**
 * T15 integration: download rechecks permission/expiry/scan state and audits
 * every denial on the production download route.
 */
class ReportDownloadSecurityE2ETest extends ReportsTestCase
{
    public function test_download_denials_for_pending_rejected_expired_and_revoked_are_audited(): void
    {
        $tenant = $this->makeTenant('Tenant Download Security');
        $ownerEmployee = $this->makeEmployee($tenant, 'EMP-DL-1', 'Owner Download');
        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee', $ownerEmployee);

        $pendingExport = $this->makeReportExport($tenant, $ownerMembership);
        $pendingFile = $this->attachCsvFile(
            $tenant,
            $pendingExport,
            "employee_number,employee_name\nEMP-001,Pending\n",
            expiresAt: now()->addHour()->toDateTimeString(),
        );
        TenantContext::runWithoutTenant(static function () use ($pendingFile): void {
            $pendingFile->forceFill(['scan_status' => FileObject::SCAN_PENDING])->save();
        });

        $rejectedExport = $this->makeReportExport($tenant, $ownerMembership);
        $rejectedFile = $this->attachCsvFile(
            $tenant,
            $rejectedExport,
            "employee_number,employee_name\nEMP-001,Rejected\n",
            expiresAt: now()->addHour()->toDateTimeString(),
        );
        TenantContext::runWithoutTenant(static function () use ($rejectedFile): void {
            $rejectedFile->forceFill(['scan_status' => FileObject::SCAN_REJECTED])->save();
        });

        $expiredExport = $this->makeReportExport($tenant, $ownerMembership);
        $this->attachCsvFile(
            $tenant,
            $expiredExport,
            "employee_number,employee_name\nEMP-001,Expired\n",
            expiresAt: now()->subMinute()->toDateTimeString(),
        );

        $readyExport = $this->makeReportExport($tenant, $ownerMembership);
        $this->attachCsvFile(
            $tenant,
            $readyExport,
            "employee_number,employee_name\nEMP-001,Ready\n",
            expiresAt: now()->addHour()->toDateTimeString(),
        );

        $this->loginAs($ownerUser, $ownerMembership, $tenant);

        // Pending scan is never served.
        $this->get(route('reports.exports.download', $pendingExport))
            ->assertForbidden()
            ->assertDontSee('employee_number', false);

        $this->get(route('reports.exports.show', $pendingExport))
            ->assertOk()
            ->assertSee('data-t15-download-state="unavailable"', false)
            ->assertDontSee('data-t15-download-link', false);

        $this->assertAudit('reports.export.download', AuditEvent::OUTCOME_DENIED, $pendingExport->id, 1);

        // Rejected scan is never served.
        $this->get(route('reports.exports.download', $rejectedExport))
            ->assertForbidden()
            ->assertDontSee('employee_number', false);

        $this->assertAudit('reports.export.download', AuditEvent::OUTCOME_DENIED, $rejectedExport->id, 1);

        // Expired link returns 410 and never streams bytes.
        $this->get(route('reports.exports.download', $expiredExport))
            ->assertStatus(410)
            ->assertDontSee('employee_number', false);

        $this->get(route('reports.exports.show', $expiredExport))
            ->assertOk()
            ->assertSee('data-t15-download-expired', false)
            ->assertDontSee('data-t15-download-link', false);

        $this->assertAudit('reports.export.download.expired', AuditEvent::OUTCOME_DENIED, $expiredExport->id, 1);

        // Clean, unexpired file streams and is audited as success.
        $ready = $this->get(route('reports.exports.download', $readyExport))->assertOk();
        $this->assertStringContainsString('EMP-001,Ready', $ready->streamedContent());
        $this->assertAudit('reports.export.download', AuditEvent::OUTCOME_SUCCESS, $readyExport->id, 1);

        // Permission revoked before download: denied + audited on both routes.
        $ownerMembership->syncRoles(['Auditor']);

        $this->get(route('reports.exports.download', $readyExport))
            ->assertForbidden()
            ->assertDontSee('employee_number', false);

        $this->get(route('reports.exports.show', $readyExport))->assertForbidden();

        $this->assertAudit('reports.export.download', AuditEvent::OUTCOME_DENIED, $readyExport->id, 1);
        $this->assertAudit('reports.export.view', AuditEvent::OUTCOME_DENIED, $readyExport->id, 1);
    }

    public function test_queued_running_and_failed_exports_return_conflict_without_download(): void
    {
        $tenant = $this->makeTenant('Tenant Download State');
        $ownerEmployee = $this->makeEmployee($tenant, 'EMP-DL-2', 'Owner State');
        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee', $ownerEmployee);
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $queued = $this->makeReportExport($tenant, $ownerMembership);
        $running = $this->makeReportExport($tenant, $ownerMembership, [
            'status' => ReportExport::STATUS_RUNNING,
            'attempts' => 1,
            'started_at' => now(),
        ]);
        $failed = $this->makeReportExport($tenant, $ownerMembership, [
            'status' => ReportExport::STATUS_FAILED,
            'attempts' => 1,
            'finished_at' => now(),
            'error_message' => 'File export gagal dibuat.',
        ]);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);

        foreach ([$queued, $running, $failed] as $export) {
            $this->get(route('reports.exports.download', $export))->assertStatus(409);
        }

        $this->get(route('reports.exports.show', $queued))
            ->assertOk()
            ->assertSee('data-t15-download-state="preparing"', false)
            ->assertDontSee('data-t15-download-link', false);

        $this->get(route('reports.exports.show', $running))
            ->assertOk()
            ->assertSee('data-t15-download-state="preparing"', false)
            ->assertDontSee('data-t15-download-link', false);

        $this->get(route('reports.exports.show', $failed))
            ->assertOk()
            ->assertSee('data-t15-download-state="failed"', false)
            ->assertSee('data-t15-download-failed', false)
            ->assertDontSee('data-t15-export-retry-form', false)
            ->assertDontSee('data-t15-download-link', false)
            ->assertSee('Hanya Admin yang dapat menjadwalkan ulang');

        // HR in the same tenant may view export metadata but not retry.
        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->get(route('reports.exports.show', $failed))
            ->assertOk()
            ->assertSee('data-t15-download-failed', false)
            ->assertDontSee('data-t15-export-retry-form', false);

        $this->post(route('reports.jobs.retry', $failed))->assertForbidden();
    }

    private function assertAudit(string $action, string $outcome, string $entityId, int $expected): void
    {
        $count = TenantContext::runWithoutTenant(fn (): int => AuditEvent::query()
            ->withoutGlobalScopes()
            ->where('action', $action)
            ->where('outcome', $outcome)
            ->where('entity_type', 'report_export')
            ->where('entity_id', $entityId)
            ->count());

        $this->assertSame($expected, $count, sprintf(
            'Expected %d audit row(s) for %s/%s on export %s.',
            $expected,
            $action,
            $outcome,
            $entityId,
        ));
    }
}
