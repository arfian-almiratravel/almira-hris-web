<?php

namespace Tests\Feature\Ui;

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
}
