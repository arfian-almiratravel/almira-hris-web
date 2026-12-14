<?php

namespace Tests\Feature\Authorization;

use App\Models\Employee;
use App\Models\Tenant;
use App\Policies\AttendanceCorrectionPolicy;
use App\Policies\AttendanceEventPolicy;
use Tests\Feature\Authorization\Support\RequestSubjectStub;

class AttendancePolicyTest extends AuthorizationTestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    private Employee $managerEmployee;

    private Employee $directReportEmployee;

    private Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->makeTenant('Tenant Alpha');
        $this->beta = $this->makeTenant('Tenant Beta');

        $this->managerEmployee = $this->makeEmployee($this->alpha, 'EMP-100', 'Manager One');
        $this->directReportEmployee = $this->makeEmployee($this->alpha, 'EMP-101', 'Direct Report');
        $this->otherEmployee = $this->makeEmployee($this->alpha, 'EMP-102', 'Other Employee');

        $this->makeAssignment($this->alpha, $this->managerEmployee);
        $this->makeAssignment($this->alpha, $this->directReportEmployee, $this->managerEmployee);
        $this->makeAssignment($this->alpha, $this->otherEmployee);
    }

    public function test_employee_can_clock_and_view_self_only(): void
    {
        [$employee, $membership] = $this->makeMember(
            $this->alpha,
            'Employee',
            $this->directReportEmployee,
        );
        $eventPolicy = new AttendanceEventPolicy;

        $this->activate($employee, $membership);

        $this->assertTrue($eventPolicy->viewAny($employee));
        $this->assertTrue($eventPolicy->clock($employee));
        $this->assertTrue($eventPolicy->clockFor($employee, $this->directReportEmployee));
        $this->assertTrue($eventPolicy->view($employee, $this->directReportEmployee));
        $this->assertFalse($eventPolicy->clockFor($employee, $this->otherEmployee));
        $this->assertFalse($eventPolicy->view($employee, $this->otherEmployee));
    }

    public function test_manager_reads_direct_report_and_self_but_not_others(): void
    {
        [$manager, $membership] = $this->makeMember(
            $this->alpha,
            'Manager',
            $this->managerEmployee,
        );
        $eventPolicy = new AttendanceEventPolicy;
        $correctionPolicy = new AttendanceCorrectionPolicy;

        $this->activate($manager, $membership);

        $this->assertTrue($eventPolicy->view($manager, $this->directReportEmployee));
        $this->assertTrue($eventPolicy->view($manager, $this->managerEmployee));
        $this->assertFalse($eventPolicy->view($manager, $this->otherEmployee));

        $this->assertTrue($correctionPolicy->view($manager, new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: 'requester',
            status: 'submitted',
        )));

        $this->assertFalse($correctionPolicy->createFor($manager, $this->directReportEmployee));
        $this->assertTrue($correctionPolicy->createFor($manager, $this->managerEmployee));
    }

    public function test_hr_can_act_on_behalf_and_view_tenant_attendance(): void
    {
        [$hr, $membership] = $this->makeMember($this->alpha, 'HR');
        $eventPolicy = new AttendanceEventPolicy;
        $correctionPolicy = new AttendanceCorrectionPolicy;

        $this->activate($hr, $membership);

        $this->assertTrue($eventPolicy->view($hr, $this->otherEmployee));
        $this->assertTrue($eventPolicy->clockFor($hr, $this->otherEmployee));
        $this->assertTrue($correctionPolicy->createFor($hr, $this->otherEmployee));

        $correction = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->otherEmployee->id,
            requesterMembershipId: 'requester',
            status: 'draft',
        );

        $this->assertTrue($correctionPolicy->update($hr, $correction));
        $this->assertTrue($correctionPolicy->submit($hr, $correction));
    }

    public function test_draft_correction_is_only_editable_by_requester_or_hr(): void
    {
        [$employee, $employeeMembership] = $this->makeMember(
            $this->alpha,
            'Employee',
            $this->directReportEmployee,
        );
        [$other, $otherMembership] = $this->makeMember(
            $this->alpha,
            'Employee',
            $this->otherEmployee,
        );

        $correction = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: $employeeMembership->id,
            status: 'draft',
        );

        $policy = new AttendanceCorrectionPolicy;

        $this->activate($employee, $employeeMembership);
        $this->assertTrue($policy->update($employee, $correction));
        $this->assertTrue($policy->submit($employee, $correction));

        $this->activate($other, $otherMembership);
        $this->assertFalse($policy->update($other, $correction));
        $this->assertFalse($policy->submit($other, $correction));
    }

    public function test_cross_tenant_and_auditor_are_denied(): void
    {
        [$admin, $adminMembership] = $this->makeMember($this->alpha, 'Admin');
        $crossTenant = new RequestSubjectStub(
            tenantId: $this->beta->id,
            employeeId: 'beta-employee',
            requesterMembershipId: 'beta-requester',
            status: 'draft',
        );

        $policy = new AttendanceCorrectionPolicy;
        $this->activate($admin, $adminMembership);

        $this->assertFalse($policy->view($admin, $crossTenant));
        $this->assertFalse($policy->update($admin, $crossTenant));

        [$auditor, $auditorMembership] = $this->makeMember($this->alpha, 'Auditor');
        $this->activate($auditor, $auditorMembership);

        $this->assertFalse($policy->viewAny($auditor));
        $this->assertFalse($policy->create($auditor));
        $this->assertFalse((new AttendanceEventPolicy)->viewAny($auditor));
    }
}
