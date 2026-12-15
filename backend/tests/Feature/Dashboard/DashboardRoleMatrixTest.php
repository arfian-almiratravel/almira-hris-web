<?php

namespace Tests\Feature\Dashboard;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\LeaveRequest;

class DashboardRoleMatrixTest extends DashboardTestCase
{
    public function test_admin_sees_tenant_wide_widgets_and_audit_activity(): void
    {
        $tenant = $this->makeTenant('Tenant Admin');

        $present = $this->makeEmployee($tenant, 'EMP-001', 'Ayu Hadir');
        $onLeave = $this->makeEmployee($tenant, 'EMP-002', 'Budi Cuti');

        $this->makeMember($tenant, 'Employee', $present);
        [, $leaveMembership] = $this->makeMember($tenant, 'Employee', $onLeave);
        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $present, $shift, $this->todayDate());
        $this->makeEvent($tenant, $present, AttendanceEvent::TYPE_CLOCK_IN, $this->todayDate().' 08:45:00');
        $this->makeEvent($tenant, $present, AttendanceEvent::TYPE_CLOCK_OUT, $this->todayDate().' 17:05:00');

        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $onLeave, $policy);
        $this->makeRequest($tenant, $onLeave, $policy, $account, $leaveMembership, $leaveMembership, [
            'start_date' => $this->todayDate(),
            'end_date' => $this->todayDate(),
            'status' => LeaveRequest::STATUS_APPROVED,
        ]);

        [$adminUser, $adminMembership] = $this->makeMember($tenant, 'Admin');
        $this->makePendingApproval($tenant, $adminMembership);

        $this->loginAs($adminUser, $adminMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="tenant"', false)
            ->assertSee('Seluruh tenant')
            ->assertSee('data-kpi="active-employees"', false)
            ->assertSee('data-kpi="present-today"', false)
            ->assertSee('data-kpi="on-leave-today"', false)
            ->assertSee('data-kpi="pending-actions"', false)
            ->assertSee('data-kpi="audit-activity"', false)
            ->assertSee('data-dashboard-actions', false)
            ->assertSee('Approval menunggu keputusan')
            ->assertSee('data-dashboard-today', false)
            ->assertSee('Ayu Hadir')
            ->assertSee('Terlambat')
            ->assertSee('data-dashboard-upcoming-leave', false)
            ->assertSee('Budi Cuti')
            ->assertSee('data-dashboard-activity-mode="audit"', false)
            ->assertSee('Tambah karyawan')
            ->assertSee('Laporan');
    }

    public function test_hr_sees_tenant_widgets_but_not_audit_activity(): void
    {
        $tenant = $this->makeTenant('Tenant HR');
        $employee = $this->makeEmployee($tenant, 'EMP-010', 'Citra Karyawan');

        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, $this->todayDate());

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $this->makeNotification($tenant, $hrMembership, ['title' => 'Notifikasi HR sintetis']);

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="tenant"', false)
            ->assertSee('data-kpi="active-employees"', false)
            ->assertSee('data-kpi="present-today"', false)
            ->assertSee('data-kpi="on-leave-today"', false)
            ->assertDontSee('data-kpi="audit-activity"', false)
            ->assertSee('data-dashboard-activity-mode="notifications"', false)
            ->assertSee('Notifikasi HR sintetis')
            ->assertSee('Tambah karyawan');

        $this->assertNotNull($employee);
    }

    public function test_manager_sees_only_direct_reports_and_assigned_approvals(): void
    {
        $tenant = $this->makeTenant('Tenant Manager');

        $managerEmployee = $this->makeEmployee($tenant, 'EMP-100', 'Manajer Satu');
        $directEmployee = $this->makeEmployee($tenant, 'EMP-101', 'Anggota Langsung');
        $otherManagerEmployee = $this->makeEmployee($tenant, 'EMP-102', 'Manajer Lain');
        $otherEmployee = $this->makeEmployee($tenant, 'EMP-103', 'Orang Lain');

        $this->assignManager($tenant, $directEmployee, $managerEmployee);
        $this->assignManager($tenant, $otherEmployee, $otherManagerEmployee);

        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager', $managerEmployee);
        [, $directMembership] = $this->makeMember($tenant, 'Employee', $directEmployee);
        $this->makeMember($tenant, 'Employee', $otherEmployee);

        $shift = $this->makeShift($tenant);
        foreach ([$managerEmployee, $directEmployee, $otherEmployee] as $employee) {
            $this->assignSchedule($tenant, $employee, $shift, $this->todayDate());
        }
        $this->makeEvent($tenant, $directEmployee, AttendanceEvent::TYPE_CLOCK_IN, $this->todayDate().' 08:00:00');
        $this->makeEvent($tenant, $otherEmployee, AttendanceEvent::TYPE_CLOCK_IN, $this->todayDate().' 08:00:00');

        $this->makePendingApproval($tenant, $managerMembership);

        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $directEmployee, $policy);
        $this->makeRequest($tenant, $directEmployee, $policy, $account, $directMembership, $directMembership, [
            'start_date' => $this->dateOffset(2),
            'end_date' => $this->dateOffset(3),
            'status' => LeaveRequest::STATUS_APPROVED,
        ]);

        $this->loginAs($managerUser, $managerMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="team"', false)
            ->assertSee('Tim langsung Anda')
            ->assertSee('data-kpi="team-active"', false)
            ->assertSee('data-kpi="team-present-today"', false)
            ->assertSee('data-kpi="my-pending-approvals"', false)
            ->assertSee('data-kpi="team-on-leave-today"', false)
            ->assertSee('data-dashboard-actions', false)
            ->assertSee('menunggu keputusan Anda')
            ->assertSee('Anggota Langsung')
            ->assertDontSee('Orang Lain')
            ->assertDontSee('Manajer Satu')
            ->assertSee('data-dashboard-activity-mode="notifications"', false)
            ->assertSee('Approval')
            ->assertSee('Absensi tim');
    }

    public function test_employee_sees_only_own_data(): void
    {
        $tenant = $this->makeTenant('Tenant Employee');

        $employee = $this->makeEmployee($tenant, 'EMP-200', 'Karyawan Saya');
        $colleague = $this->makeEmployee($tenant, 'EMP-201', 'Rekan Lain');

        [$employeeUser, $employeeMembership] = $this->makeMember($tenant, 'Employee', $employee);
        $this->makeMember($tenant, 'Employee', $colleague);

        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, $this->todayDate());
        $this->assignSchedule($tenant, $colleague, $shift, $this->todayDate());
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, $this->todayDate().' 08:00:00');

        $policy = $this->makePolicy($tenant, ['code' => 'ANNUAL', 'name' => 'Cuti Tahunan']);
        $this->makeAccount($tenant, $employee, $policy, ['opening_balance' => '10.00', 'balance_cache' => '10.00']);
        $this->makeRequest($tenant, $employee, $policy, $this->accountFor($tenant, $employee, $policy), $employeeMembership, $employeeMembership, [
            'status' => LeaveRequest::STATUS_DRAFT,
        ]);

        $this->makeNotification($tenant, $employeeMembership, ['title' => 'Notifikasi saya sintetis']);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="self"', false)
            ->assertSee('Data Anda sendiri')
            ->assertSee('data-kpi="self-status-today"', false)
            ->assertSee('data-kpi="leave-balance"', false)
            ->assertSee('data-kpi="my-requests"', false)
            ->assertSee('data-kpi="notifications"', false)
            ->assertSee('Cuti Tahunan')
            ->assertSee('data-dashboard-today', false)
            ->assertDontSee('Rekan Lain')
            ->assertSee('data-dashboard-activity-mode="notifications"', false)
            ->assertSee('Notifikasi saya sintetis')
            ->assertSee('Clock in/out')
            ->assertSee('Ajukan cuti');
    }

    public function test_self_widgets_exclude_other_employees_requests_and_corrections(): void
    {
        $tenant = $this->makeTenant('Tenant Self Isolation');

        $self = $this->makeEmployee($tenant, 'EMP-N01', 'Karyawan Sendiri');
        $colleague = $this->makeEmployee($tenant, 'EMP-N02', 'Kolega Lain');

        [$selfUser, $selfMembership] = $this->makeMember($tenant, 'Employee', $self);
        [, $colleagueMembership] = $this->makeMember($tenant, 'Employee', $colleague);

        $policy = $this->makePolicy($tenant);
        $selfAccount = $this->makeAccount($tenant, $self, $policy);
        $colleagueAccount = $this->makeAccount($tenant, $colleague, $policy);

        // Self has exactly one draft request.
        $this->makeRequest($tenant, $self, $policy, $selfAccount, $selfMembership, $selfMembership, [
            'start_date' => $this->dateOffset(1),
            'end_date' => $this->dateOffset(1),
            'status' => LeaveRequest::STATUS_DRAFT,
        ]);

        // A colleague has a draft, a rejected request and a draft correction.
        $this->makeRequest($tenant, $colleague, $policy, $colleagueAccount, $colleagueMembership, $colleagueMembership, [
            'start_date' => $this->dateOffset(10),
            'end_date' => $this->dateOffset(10),
            'status' => LeaveRequest::STATUS_DRAFT,
        ]);
        $this->makeRequest($tenant, $colleague, $policy, $colleagueAccount, $colleagueMembership, $colleagueMembership, [
            'start_date' => $this->dateOffset(11),
            'end_date' => $this->dateOffset(11),
            'status' => LeaveRequest::STATUS_REJECTED,
        ]);
        $this->makeCorrection($tenant, $colleague, $colleagueMembership, AttendanceCorrection::STATUS_DRAFT, [
            'work_date' => $this->dateOffset(12),
        ]);

        $this->loginAs($selfUser, $selfMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-kpi="my-requests"', false)
            ->assertSee('Draf pengajuan cuti')
            ->assertDontSee('Pengajuan cuti ditolak')
            ->assertDontSee('Koreksi absensi perlu dilengkapi')
            ->assertDontSee('Kolega Lain');

        $content = $response->getContent();
        $this->assertIsString($content);
        $this->assertSame(1, substr_count($content, 'Draf pengajuan cuti'));

        preg_match('/data-kpi="my-requests".*?data-kpi-value[^>]*>(.*?)</s', $content, $matches);
        $this->assertArrayHasKey(1, $matches);
        $this->assertSame('1', trim(strip_tags($matches[1])));
    }

    public function test_manager_without_direct_reports_but_assigned_approval_keeps_approval_widget(): void
    {
        $tenant = $this->makeTenant('Tenant Approver Soliter');

        // No direct reports are assigned to this manager.
        $managerEmployee = $this->makeEmployee($tenant, 'EMP-AP1', 'Manajer Approver');
        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager', $managerEmployee);

        $this->makePendingApproval($tenant, $managerMembership);

        $this->loginAs($managerUser, $managerMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="team"', false)
            ->assertSee('data-kpi="my-pending-approvals"', false)
            ->assertSee('data-dashboard-actions', false)
            ->assertSee('menunggu keputusan Anda')
            ->assertDontSee('data-kpi="self-status-today"', false)
            ->assertDontSee('data-kpi="leave-balance"', false)
            ->assertDontSee('data-kpi="my-requests"', false);
    }

    public function test_cross_feature_delegation_does_not_expose_leave_approval(): void
    {
        $tenant = $this->makeTenant('Tenant Delegasi Fitur');

        $delegateEmployee = $this->makeEmployee($tenant, 'EMP-DG1', 'Manajer Delegasi');
        [$delegateUser, $delegateMembership] = $this->makeMember($tenant, 'Manager', $delegateEmployee);
        [, $delegatorMembership] = $this->makeMember($tenant, 'HR');

        // The delegator has a pending leave approval that is delegated to the
        // manager. The manager currently has no direct reports.
        $this->makePendingApproval($tenant, $delegatorMembership, 'leave_request');

        // Only an attendance-correction delegation exists: it must not expose
        // the leave approval nor promote the scope to team.
        $this->makeDelegation($tenant, $delegatorMembership, $delegateMembership, 'attendance_correction');

        $this->loginAs($delegateUser, $delegateMembership, $tenant);
        $first = $this->get('/app');

        $first->assertOk()
            ->assertSee('data-dashboard-scope="self"', false)
            ->assertDontSee('data-kpi="my-pending-approvals"', false)
            ->assertDontSee('menunggu keputusan Anda')
            ->assertSee('Tidak ada tindakan mendesak.');

        // Adding the matching leave delegation makes the approval visible.
        $this->makeDelegation($tenant, $delegatorMembership, $delegateMembership, 'leave');

        $second = $this->get('/app');

        $second->assertOk()
            ->assertSee('data-dashboard-scope="team"', false)
            ->assertSee('data-kpi="my-pending-approvals"', false)
            ->assertSee('menunggu keputusan Anda');
    }

    public function test_auditor_sees_read_only_audit_without_domain_detail(): void
    {
        $tenant = $this->makeTenant('Tenant Auditor');
        $employee = $this->makeEmployee($tenant, 'EMP-300', 'Data Karyawan Auditor');
        [, $employeeMembership] = $this->makeMember($tenant, 'Employee', $employee);
        $this->makeNotification($tenant, $employeeMembership, ['title' => 'Notifikasi karyawan']);

        [$auditorUser, $auditorMembership] = $this->makeMember($tenant, 'Auditor');

        $this->loginAs($auditorUser, $auditorMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="none"', false)
            ->assertSee('data-kpi="audit-activity"', false)
            ->assertDontSee('data-kpi="active-employees"', false)
            ->assertDontSee('data-kpi="present-today"', false)
            ->assertDontSee('data-kpi="leave-balance"', false)
            ->assertDontSee('data-dashboard-upcoming-leave', false)
            ->assertSee('data-dashboard-activity-mode="audit"', false)
            ->assertDontSee('Data Karyawan Auditor')
            ->assertDontSee('Notifikasi karyawan');
    }
}
