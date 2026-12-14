<?php

namespace Tests\Feature\Authorization;

use App\Models\Employee;
use App\Models\Tenant;
use App\Policies\LeaveRequestPolicy;
use Tests\Feature\Authorization\Support\AttachmentSubjectStub;
use Tests\Feature\Authorization\Support\RequestSubjectStub;

class LeaveRequestPolicyTest extends AuthorizationTestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    private Employee $managerEmployee;

    private Employee $directReportEmployee;

    private Employee $otherEmployee;

    private LeaveRequestPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new LeaveRequestPolicy;
        $this->alpha = $this->makeTenant('Tenant Alpha');
        $this->beta = $this->makeTenant('Tenant Beta');

        $this->managerEmployee = $this->makeEmployee($this->alpha, 'EMP-100', 'Manager One');
        $this->directReportEmployee = $this->makeEmployee($this->alpha, 'EMP-101', 'Direct Report');
        $this->otherEmployee = $this->makeEmployee($this->alpha, 'EMP-102', 'Other Employee');

        $this->makeAssignment($this->alpha, $this->managerEmployee);
        $this->makeAssignment($this->alpha, $this->directReportEmployee, $this->managerEmployee);
        $this->makeAssignment($this->alpha, $this->otherEmployee);
    }

    public function test_requester_can_view_draft_actions_and_cancel_before_start_only(): void
    {
        [$employeeUser, $employeeMembership] = $this->makeMember(
            $this->alpha,
            'Employee',
            $this->directReportEmployee,
        );

        $draft = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: $employeeMembership->id,
            status: 'draft',
            startDate: $this->tomorrow(),
        );

        $started = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: $employeeMembership->id,
            status: 'approved',
            startDate: $this->yesterday(),
        );

        $this->activate($employeeUser, $employeeMembership);

        $this->assertTrue($this->policy->viewAny($employeeUser));
        $this->assertTrue($this->policy->view($employeeUser, $draft));
        $this->assertTrue($this->policy->update($employeeUser, $draft));
        $this->assertTrue($this->policy->submit($employeeUser, $draft));
        $this->assertTrue($this->policy->cancel($employeeUser, $draft));
        $this->assertFalse($this->policy->cancel($employeeUser, $started));
        $this->assertFalse($this->policy->update($employeeUser, $started));
    }

    public function test_hr_admin_can_act_on_behalf_and_cancel_after_start(): void
    {
        [$hr, $hrMembership] = $this->makeMember($this->alpha, 'HR');
        $request = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->otherEmployee->id,
            requesterMembershipId: 'someone-else',
            status: 'draft',
            startDate: $this->yesterday(),
        );

        $this->activate($hr, $hrMembership);

        $this->assertTrue($this->policy->view($hr, $request));
        $this->assertTrue($this->policy->createFor($hr, $this->otherEmployee));
        $this->assertTrue($this->policy->update($hr, $request));
        $this->assertTrue($this->policy->submit($hr, $request));
        $this->assertTrue($this->policy->cancel($hr, $request));
    }

    public function test_manager_reads_direct_report_but_cannot_create_or_edit_for_them(): void
    {
        [$manager, $managerMembership] = $this->makeMember(
            $this->alpha,
            'Manager',
            $this->managerEmployee,
        );

        $request = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: 'direct-report-membership',
            status: 'draft',
            startDate: $this->tomorrow(),
        );

        $this->activate($manager, $managerMembership);

        $this->assertTrue($this->policy->view($manager, $request));
        $this->assertFalse($this->policy->update($manager, $request));
        $this->assertFalse($this->policy->submit($manager, $request));
        $this->assertFalse($this->policy->createFor($manager, $this->directReportEmployee));
        $this->assertTrue($this->policy->createFor($manager, $this->managerEmployee));
    }

    public function test_employee_cannot_view_another_employee_or_cross_tenant_request(): void
    {
        [$employee, $employeeMembership] = $this->makeMember(
            $this->alpha,
            'Employee',
            $this->directReportEmployee,
        );

        $other = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->otherEmployee->id,
            requesterMembershipId: 'other-membership',
            status: 'awaiting_approval',
        );

        $crossTenant = new RequestSubjectStub(
            tenantId: $this->beta->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: $employeeMembership->id,
            status: 'awaiting_approval',
        );

        $this->activate($employee, $employeeMembership);

        $this->assertFalse($this->policy->view($employee, $other));
        $this->assertFalse($this->policy->view($employee, $crossTenant));
        $this->assertFalse($this->policy->cancel($employee, $other));
        $this->assertFalse($this->policy->createFor($employee, $this->otherEmployee));
    }

    public function test_approver_and_delegate_can_view_request(): void
    {
        [$manager, $managerMembership] = $this->makeMember(
            $this->alpha,
            'Manager',
            $this->managerEmployee,
        );

        $request = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: 'requester',
            status: 'awaiting_approval',
            resolvedApproverMembershipId: $managerMembership->id,
        );

        $this->activate($manager, $managerMembership);

        $this->assertTrue($this->policy->view($manager, $request));

        $delegated = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: 'requester',
            status: 'awaiting_approval',
            resolvedApproverMembershipId: 'other-approver',
            activeDelegationMembershipId: $managerMembership->id,
        );

        $this->assertTrue($this->policy->view($manager, $delegated));
    }

    public function test_attachment_download_requires_clean_scan_and_authorised_scope(): void
    {
        [$employee, $employeeMembership] = $this->makeMember(
            $this->alpha,
            'Employee',
            $this->directReportEmployee,
        );
        [$manager, $managerMembership] = $this->makeMember(
            $this->alpha,
            'Manager',
            $this->managerEmployee,
        );
        [$hr, $hrMembership] = $this->makeMember($this->alpha, 'HR');

        $cleanOwn = new AttachmentSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: $employeeMembership->id,
        );

        $pending = new AttachmentSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: $employeeMembership->id,
            scanStatus: 'pending',
        );

        $this->activate($employee, $employeeMembership);
        $this->assertTrue($this->policy->downloadAttachment($employee, $cleanOwn));
        $this->assertFalse($this->policy->downloadAttachment($employee, $pending));

        $this->activate($manager, $managerMembership);
        $this->assertTrue($this->policy->downloadAttachment($manager, $cleanOwn));

        $this->activate($hr, $hrMembership);
        $this->assertTrue($this->policy->downloadAttachment($hr, $cleanOwn));
    }

    public function test_auditor_has_no_leave_access(): void
    {
        [$auditor, $auditorMembership] = $this->makeMember($this->alpha, 'Auditor');
        $request = new RequestSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $this->directReportEmployee->id,
            requesterMembershipId: 'requester',
            status: 'awaiting_approval',
        );

        $this->activate($auditor, $auditorMembership);

        $this->assertFalse($this->policy->viewAny($auditor));
        $this->assertFalse($this->policy->view($auditor, $request));
    }
}
