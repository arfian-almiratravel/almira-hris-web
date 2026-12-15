<?php

namespace Tests\Feature\Ui;

use App\Models\AuditEvent;
use App\Models\FileObject;
use App\Models\ReportExport;
use App\Models\TenantContext;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Reports\ReportsTestCase;

/**
 * Production-route UI smoke tests for the T15 reports/notifications screens.
 * These replace the removed preview-based UI tests.
 */
class ReportUiTest extends ReportsTestCase
{
    public function test_reports_hub_and_notifications_render_without_preview_markers(): void
    {
        $tenant = $this->makeTenant('Tenant UI Reports');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($user, $membership, $tenant);

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Laporan')
            ->assertDontSee('data-preview', false);

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Notifikasi')
            ->assertDontSee('data-preview', false);
    }

    public function test_attendance_report_renders_a_real_employee_row(): void
    {
        $tenant = $this->makeTenant('Tenant UI Attendance Report');
        $employee = $this->makeEmployee($tenant, 'EMP-UI-1', 'Karyawan UI Report');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $shift = $this->makeShift($tenant);
        $date = $this->reportDate();
        $this->assignSchedule($tenant, $employee, $shift, $date);
        $this->makeEvent($tenant, $employee, 'clock_in', $date.' 00:55:00', $date);
        $this->makeEvent($tenant, $employee, 'clock_out', $date.' 09:00:00', $date);

        $this->loginAs($user, $membership, $tenant);

        $this->get(route('reports.attendance', $this->monthQuery()))
            ->assertOk()
            ->assertSee('Karyawan UI Report')
            ->assertDontSee('data-preview', false);
    }

    public function test_preview_urls_are_not_registered(): void
    {
        $this->get('/preview/t15/hub')->assertNotFound();
    }

    public function test_attendance_and_leave_reset_links_return_200(): void
    {
        $tenant = $this->makeTenant('Tenant UI Reset');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($user, $membership, $tenant);

        $attendance = $this->get(route('reports.attendance', $this->monthQuery()))->assertOk();
        $attendanceReset = $this->resetHref($attendance->getContent());
        $this->assertNotNull($attendanceReset, 'Attendance reset link is missing.');
        $this->get($attendanceReset)->assertOk();

        $leave = $this->get(route('reports.leave', ['year' => '2026']))->assertOk();
        $leaveReset = $this->resetHref($leave->getContent());
        $this->assertNotNull($leaveReset, 'Leave reset link is missing.');
        $this->get($leaveReset)->assertOk();
    }

    public function test_notification_open_link_uses_open_route_and_rechecks_permission(): void
    {
        $tenant = $this->makeTenant('Tenant UI Notifications');
        $ownerEmployee = $this->makeEmployee($tenant, 'EMP-OPEN-1', 'Owner Employee');
        $otherEmployee = $this->makeEmployee($tenant, 'EMP-OPEN-2', 'Other Employee');

        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee', $ownerEmployee);
        [, $otherMembership] = $this->makeMember($tenant, 'Employee', $otherEmployee);

        $policy = $this->makePolicy($tenant);
        $ownAccount = $this->makeAccount($tenant, $ownerEmployee, $policy);
        $ownRequest = $this->makeRequest($tenant, $ownerEmployee, $policy, $ownAccount, $ownerMembership, $ownerMembership);

        $otherAccount = $this->makeAccount($tenant, $otherEmployee, $policy);
        $otherRequest = $this->makeRequest($tenant, $otherEmployee, $policy, $otherAccount, $otherMembership, $otherMembership);

        $allowed = $this->makeNotification($tenant, $ownerMembership, [
            'subject_type' => 'leave_request',
            'subject_id' => $ownRequest->id,
        ]);
        $revoked = $this->makeNotification($tenant, $ownerMembership, [
            'subject_type' => 'leave_request',
            'subject_id' => $otherRequest->id,
        ]);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);

        $openUrl = route('notifications.open', ['notification' => $allowed->id]);
        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee($openUrl, false)
            // The list must not link straight to the subject, bypassing audit.
            ->assertDontSee(route('leave.show', $ownRequest), false)
            ->assertDontSee(route('notifications.open', ['notification' => $revoked->id]), false);

        $this->get($openUrl)->assertRedirect(route('leave.show', $ownRequest));

        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => AuditEvent::query()
            ->withoutGlobalScopes()->where('action', 'notifications.open')->count()));

        $this->get(route('notifications.open', ['notification' => $revoked->id]))->assertForbidden();

        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => AuditEvent::query()
            ->withoutGlobalScopes()->where('action', 'notifications.open.denied')->count()));
    }

    public function test_notification_and_jobs_pagination_links_preserve_query(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant UI Pagination');
        [$user, $membership] = $this->makeMember($tenant, 'Admin');

        for ($i = 0; $i < 30; $i++) {
            $this->makeNotification($tenant, $membership, ['title' => 'Notifikasi '.$i]);
            $this->makeReportExport($tenant, $membership, ['correlation_id' => sprintf('01%024d', $i)]);
        }

        $this->loginAs($user, $membership, $tenant);

        $this->get(route('notifications.index', ['foo' => 'bar']))
            ->assertOk()
            ->assertSee('page=2', false)
            ->assertSee('foo=bar', false);

        $this->get(route('notifications.index', ['page' => 2, 'foo' => 'bar']))
            ->assertOk()
            ->assertSee('page=1', false)
            ->assertSee('foo=bar', false);

        $this->get(route('reports.jobs', ['foo' => 'bar']))
            ->assertOk()
            ->assertSee('page=2', false)
            ->assertSee('foo=bar', false);

        $this->get(route('reports.jobs', ['page' => 2, 'foo' => 'bar']))
            ->assertOk()
            ->assertSee('page=1', false)
            ->assertSee('foo=bar', false);
    }

    public function test_duplicate_export_request_from_report_form_is_replayed(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant UI Duplicate Export');
        $employee = $this->makeEmployee($tenant, 'EMP-DUP-1', 'Karyawan Duplikat');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, $this->reportDate());

        $this->loginAs($user, $membership, $tenant);

        $this->get(route('reports.attendance', $this->monthQuery()))
            ->assertOk()
            ->assertSee('name="idempotency_key"', false);

        $route = route('reports.exports.store', array_merge([
            'report' => ReportExport::TYPE_ATTENDANCE,
        ], $this->monthQuery()));
        $payload = ['report' => ReportExport::TYPE_ATTENDANCE, 'format' => 'csv'];

        $this->post($route, $payload)->assertRedirect();
        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->firstOrFail());

        $this->post($route, $payload)->assertRedirect(route('reports.exports.show', $export));

        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => ReportExport::query()->withoutGlobalScopes()->count()));
    }

    public function test_export_detail_distinguishes_unavailable_file_from_revoked_permission(): void
    {
        $tenant = $this->makeTenant('Tenant UI Export States');
        [$adminUser, $adminMembership] = $this->makeMember($tenant, 'Admin');
        $ownerEmployee = $this->makeEmployee($tenant, 'EMP-STATE-1', 'Owner State');
        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'HR', $ownerEmployee);

        // Succeeded export whose file failed the scan: not a permission revoke.
        $unavailable = $this->makeReportExport($tenant, $ownerMembership);
        $file = $this->attachCsvFile($tenant, $unavailable, expiresAt: now()->addHour()->toDateTimeString());

        TenantContext::runWithoutTenant(function () use ($file): void {
            $file->forceFill(['scan_status' => FileObject::SCAN_REJECTED])->save();
        });

        $this->loginAs($adminUser, $adminMembership, $tenant);
        $this->get(route('reports.jobs'))
            ->assertOk()
            ->assertDontSee('data-t15-permission-revoked', false);

        $this->get(route('reports.exports.show', $unavailable))
            ->assertOk()
            ->assertSee('data-t15-download-state="unavailable"', false)
            ->assertDontSee('data-t15-download-revoked', false);

        // Revoked: tenant-wide export whose owner was later narrowed to self.
        $revoked = $this->makeReportExport($tenant, $ownerMembership);
        $this->attachCsvFile($tenant, $revoked, expiresAt: now()->addHour()->toDateTimeString());
        $ownerMembership->syncRoles(['Employee']);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);
        $this->get(route('reports.exports.show', $revoked))
            ->assertOk()
            ->assertSee('data-t15-download-revoked', false)
            ->assertDontSee('data-t15-download-state="unavailable"', false);
    }

    private function resetHref(string $html): ?string
    {
        if (preg_match('/href="([^"]+)"[^>]*data-filter-reset/', $html, $matches) !== 1) {
            return null;
        }

        $href = html_entity_decode($matches[1]);
        $path = parse_url($href, PHP_URL_PATH);
        $query = parse_url($href, PHP_URL_QUERY);

        if (! is_string($path)) {
            return null;
        }

        return is_string($query) && $query !== '' ? $path.'?'.$query : $path;
    }
}
