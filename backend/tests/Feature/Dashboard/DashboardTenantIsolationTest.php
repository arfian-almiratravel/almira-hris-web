<?php

namespace Tests\Feature\Dashboard;

use App\Models\AttendanceEvent;
use App\Models\LeaveRequest;

class DashboardTenantIsolationTest extends DashboardTestCase
{
    public function test_tenant_b_dashboard_never_shows_tenant_a_data(): void
    {
        $tenantA = $this->makeTenant('Tenant Alpha');
        $tenantB = $this->makeTenant('Tenant Beta');

        $alphaEmployee = $this->makeEmployee($tenantA, 'EMP-A01', 'Alpha Karyawan');
        [, $alphaMembership] = $this->makeMember($tenantA, 'Employee', $alphaEmployee);

        $shiftA = $this->makeShift($tenantA);
        $this->assignSchedule($tenantA, $alphaEmployee, $shiftA, $this->todayDate());
        $this->makeEvent($tenantA, $alphaEmployee, AttendanceEvent::TYPE_CLOCK_IN, $this->todayDate().' 08:10:00');

        $policyA = $this->makePolicy($tenantA);
        $accountA = $this->makeAccount($tenantA, $alphaEmployee, $policyA);
        $this->makeRequest($tenantA, $alphaEmployee, $policyA, $accountA, $alphaMembership, $alphaMembership, [
            'start_date' => $this->dateOffset(1),
            'end_date' => $this->dateOffset(2),
            'status' => LeaveRequest::STATUS_APPROVED,
        ]);

        $betaEmployee = $this->makeEmployee($tenantB, 'EMP-B01', 'Beta Karyawan');
        [$betaUser, $betaMembership] = $this->makeMember($tenantB, 'HR');
        $this->makeNotification($tenantB, $betaMembership, ['title' => 'Notifikasi Beta']);

        $this->loginAs($betaUser, $betaMembership, $tenantB);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('Tenant Beta')
            ->assertDontSee('data-dashboard-onboarding', false)
            ->assertSee('data-dashboard-scope="tenant"', false)
            ->assertSee('data-kpi="active-employees"', false)
            ->assertSee('Notifikasi Beta')
            ->assertDontSee('Alpha Karyawan')
            ->assertDontSee('EMP-A01');

        $this->assertNotNull($betaEmployee);
    }

    public function test_manager_scope_excludes_employees_outside_direct_reports(): void
    {
        $tenant = $this->makeTenant('Tenant Scope');
        $manager = $this->makeEmployee($tenant, 'EMP-M01', 'Manajer Scope');
        $direct = $this->makeEmployee($tenant, 'EMP-D01', 'Langsung Scope');
        $peer = $this->makeEmployee($tenant, 'EMP-P01', 'Sebaya Scope');

        $this->assignManager($tenant, $direct, $manager);

        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager', $manager);
        $this->makeMember($tenant, 'Employee', $peer);

        $shift = $this->makeShift($tenant);
        foreach ([$direct, $peer] as $employee) {
            $this->assignSchedule($tenant, $employee, $shift, $this->todayDate());
            $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, $this->todayDate().' 08:00:00');
        }

        $this->loginAs($managerUser, $managerMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="team"', false)
            ->assertSee('Langsung Scope')
            ->assertDontSee('Sebaya Scope');
    }

    public function test_employee_upcoming_leave_is_limited_to_self(): void
    {
        $tenant = $this->makeTenant('Tenant Self Leave');
        $self = $this->makeEmployee($tenant, 'EMP-S01', 'Diri Sendiri');
        $colleague = $this->makeEmployee($tenant, 'EMP-S02', 'Kolega Lain');

        [$selfUser, $selfMembership] = $this->makeMember($tenant, 'Employee', $self);
        [, $colleagueMembership] = $this->makeMember($tenant, 'Employee', $colleague);

        $policy = $this->makePolicy($tenant);
        $selfAccount = $this->makeAccount($tenant, $self, $policy);
        $colleagueAccount = $this->makeAccount($tenant, $colleague, $policy);

        $this->makeRequest($tenant, $self, $policy, $selfAccount, $selfMembership, $selfMembership, [
            'start_date' => $this->dateOffset(1),
            'end_date' => $this->dateOffset(1),
            'status' => LeaveRequest::STATUS_APPROVED,
        ]);
        $this->makeRequest($tenant, $colleague, $policy, $colleagueAccount, $colleagueMembership, $colleagueMembership, [
            'start_date' => $this->dateOffset(2),
            'end_date' => $this->dateOffset(2),
            'status' => LeaveRequest::STATUS_APPROVED,
        ]);

        $this->loginAs($selfUser, $selfMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="self"', false)
            ->assertSee('Diri Sendiri')
            ->assertDontSee('Kolega Lain');
    }
}
