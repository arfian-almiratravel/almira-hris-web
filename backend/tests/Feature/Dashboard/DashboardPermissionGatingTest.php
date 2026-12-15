<?php

namespace Tests\Feature\Dashboard;

use App\Models\Role;

class DashboardPermissionGatingTest extends DashboardTestCase
{
    public function test_attendance_only_membership_hides_notification_widget(): void
    {
        $tenant = $this->makeTenant('Tenant Gating');
        $employee = $this->makeEmployee($tenant, 'EMP-G01', 'Karyawan Gating');

        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);

        $role = Role::findOrCreate('DashboardAttendanceOnly', 'web');
        $role->syncPermissions(['attendance.view']);
        $membership->syncRoles([$role->name]);

        $this->loginAs($user, $membership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="self"', false)
            ->assertSee('data-kpi="self-status-today"', false)
            ->assertDontSee('data-kpi="notifications"', false)
            ->assertDontSee('data-kpi="leave-balance"', false)
            ->assertDontSee('data-dashboard-activity', false)
            ->assertDontSee('data-dashboard-upcoming-leave', false);
    }

    public function test_notification_widget_is_owner_scoped_and_requires_permission(): void
    {
        $tenant = $this->makeTenant('Tenant Notif Gating');

        [$user, $membership] = $this->makeMember($tenant, 'Employee');

        $role = Role::findOrCreate('DashboardNotificationOnly', 'web');
        $role->syncPermissions(['notification.view']);
        $membership->syncRoles([$role->name]);

        $this->makeNotification($tenant, $membership, ['title' => 'Milik Saya Sendiri']);

        [, $otherMembership] = $this->makeMember($tenant, 'Employee');
        $this->makeNotification($tenant, $otherMembership, ['title' => 'Milik Orang Lain']);

        $this->loginAs($user, $membership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-activity-mode="notifications"', false)
            ->assertSee('Milik Saya Sendiri')
            ->assertDontSee('Milik Orang Lain')
            ->assertDontSee('data-kpi="active-employees"', false)
            ->assertDontSee('data-kpi="self-status-today"', false);
    }
}
