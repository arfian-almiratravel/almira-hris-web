<?php

namespace Tests\Feature\Authorization;

use App\Models\Employee;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use App\Policies\EmployeePolicy;

class EmployeePolicyTest extends AuthorizationTestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    private Employee $managerEmployee;

    private Employee $directReport;

    private Employee $otherEmployee;

    private Employee $selfEmployee;

    private Membership $adminMembership;

    private Membership $hrMembership;

    private Membership $managerMembership;

    private Membership $employeeMembership;

    private Membership $auditorMembership;

    private User $adminUser;

    private User $hrUser;

    private User $managerUser;

    private User $employeeUser;

    private User $auditorUser;

    private EmployeePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new EmployeePolicy;
        $this->alpha = $this->makeTenant('Tenant Alpha');
        $this->beta = $this->makeTenant('Tenant Beta');

        $this->managerEmployee = $this->makeEmployee($this->alpha, 'EMP-100', 'Manager One');
        $this->directReport = $this->makeEmployee($this->alpha, 'EMP-101', 'Direct Report');
        $this->otherEmployee = $this->makeEmployee($this->alpha, 'EMP-102', 'Other Employee');
        $this->selfEmployee = $this->makeEmployee($this->alpha, 'EMP-103', 'Self Employee');
        $betaEmployee = $this->makeEmployee($this->beta, 'EMP-001', 'Beta Employee');

        $this->makeAssignment($this->alpha, $this->managerEmployee);
        $this->makeAssignment($this->alpha, $this->directReport, $this->managerEmployee);
        $this->makeAssignment($this->alpha, $this->otherEmployee);
        $this->makeAssignment($this->alpha, $this->selfEmployee);
        $this->makeAssignment($this->beta, $betaEmployee);

        [$this->adminUser, $this->adminMembership] = $this->makeMember($this->alpha, 'Admin');
        [$this->hrUser, $this->hrMembership] = $this->makeMember($this->alpha, 'HR');
        [$this->managerUser, $this->managerMembership] = $this->makeMember($this->alpha, 'Manager', $this->managerEmployee);
        [$this->employeeUser, $this->employeeMembership] = $this->makeMember($this->alpha, 'Employee', $this->selfEmployee);
        [$this->auditorUser, $this->auditorMembership] = $this->makeMember($this->alpha, 'Auditor');
    }

    public function test_admin_and_hr_have_tenant_wide_employee_actions(): void
    {
        foreach ([$this->adminUser, $this->hrUser] as $user) {
            $membership = $user->is($this->adminUser) ? $this->adminMembership : $this->hrMembership;
            $this->activate($user, $membership);

            $this->assertTrue($this->policy->viewAny($user));
            $this->assertTrue($this->policy->view($user, $this->otherEmployee));
            $this->assertTrue($this->policy->create($user));
            $this->assertTrue($this->policy->update($user, $this->otherEmployee));
            $this->assertTrue($this->policy->archive($user, $this->otherEmployee));
            $this->assertTrue($this->policy->invite($user, $this->otherEmployee));
            $this->assertTrue($this->policy->assign($user, $this->otherEmployee));
            $this->assertTrue($this->policy->viewPrivate($user, $this->otherEmployee));
            $this->assertTrue($this->policy->viewAssignmentHistory($user, $this->otherEmployee));
        }
    }

    public function test_manager_reads_direct_reports_and_self_but_not_unrelated_employees(): void
    {
        $this->activate($this->managerUser, $this->managerMembership);

        $this->assertTrue($this->policy->viewAny($this->managerUser));
        $this->assertTrue($this->policy->view($this->managerUser, $this->directReport));
        $this->assertTrue($this->policy->view($this->managerUser, $this->managerEmployee));
        $this->assertTrue($this->policy->viewAssignmentHistory($this->managerUser, $this->directReport));
        $this->assertFalse($this->policy->view($this->managerUser, $this->otherEmployee));
        $this->assertFalse($this->policy->viewAssignmentHistory($this->managerUser, $this->otherEmployee));
        $this->assertFalse($this->policy->viewPrivate($this->managerUser, $this->directReport));
        $this->assertFalse($this->policy->create($this->managerUser));
        $this->assertFalse($this->policy->update($this->managerUser, $this->directReport));
        $this->assertFalse($this->policy->archive($this->managerUser, $this->directReport));
        $this->assertFalse($this->policy->invite($this->managerUser, $this->directReport));
    }

    public function test_employee_reads_only_self_and_gets_masked_private_subset(): void
    {
        $this->activate($this->employeeUser, $this->employeeMembership);

        $this->assertTrue($this->policy->viewAny($this->employeeUser));
        $this->assertTrue($this->policy->view($this->employeeUser, $this->selfEmployee));
        $this->assertTrue($this->policy->viewPrivate($this->employeeUser, $this->selfEmployee));
        $this->assertTrue($this->policy->viewAssignmentHistory($this->employeeUser, $this->selfEmployee));
        $this->assertFalse($this->policy->view($this->employeeUser, $this->directReport));
        $this->assertFalse($this->policy->viewPrivate($this->employeeUser, $this->directReport));
        $this->assertFalse($this->policy->viewAssignmentHistory($this->employeeUser, $this->directReport));
        $this->assertFalse($this->policy->create($this->employeeUser));
        $this->assertFalse($this->policy->update($this->employeeUser, $this->selfEmployee));
        $this->assertFalse($this->policy->archive($this->employeeUser, $this->selfEmployee));
    }

    public function test_auditor_has_no_employee_access(): void
    {
        $this->activate($this->auditorUser, $this->auditorMembership);

        $this->assertFalse($this->policy->viewAny($this->auditorUser));
        $this->assertFalse($this->policy->view($this->auditorUser, $this->otherEmployee));
        $this->assertFalse($this->policy->viewPrivate($this->auditorUser, $this->otherEmployee));
        $this->assertFalse($this->policy->viewAssignmentHistory($this->auditorUser, $this->otherEmployee));
    }

    public function test_cross_tenant_employee_is_denied_even_for_admin(): void
    {
        $betaEmployee = TenantContext::runWithoutTenant(
            fn (): Employee => Employee::query()->where('tenant_id', $this->beta->id)->firstOrFail(),
        );

        $this->activate($this->adminUser, $this->adminMembership);

        $this->assertFalse($this->policy->view($this->adminUser, $betaEmployee));
        $this->assertFalse($this->policy->update($this->adminUser, $betaEmployee));
        $this->assertFalse($this->policy->archive($this->adminUser, $betaEmployee));
        $this->assertFalse($this->policy->viewPrivate($this->adminUser, $betaEmployee));
    }

    public function test_self_archive_is_always_denied(): void
    {
        $this->activate($this->hrUser, $this->hrMembership);

        // HR member without an employee link cannot archive "self", so give the
        // admin an employee link and prove the self rule with that membership.
        $this->adminMembership->forceFill(['employee_id' => $this->otherEmployee->id])->save();
        $this->activate($this->adminUser, $this->adminMembership->refresh());

        $this->assertFalse($this->policy->archive($this->adminUser, $this->otherEmployee));
    }

    public function test_terminated_employee_cannot_be_updated_archived_assigned_or_invited(): void
    {
        $terminated = $this->makeEmployee($this->alpha, 'EMP-900', 'Terminated', 'terminated');

        $this->activate($this->adminUser, $this->adminMembership);

        $this->assertFalse($this->policy->update($this->adminUser, $terminated));
        $this->assertFalse($this->policy->archive($this->adminUser, $terminated));
        $this->assertFalse($this->policy->assign($this->adminUser, $terminated));
        $this->assertFalse($this->policy->invite($this->adminUser, $terminated));
    }

    public function test_inactive_user_or_membership_is_denied(): void
    {
        [$inactiveUser, $inactiveMembership] = $this->makeMember(
            $this->alpha,
            'Admin',
            null,
            'active',
            'inactive',
        );
        $this->activate($inactiveUser, $inactiveMembership);

        $this->assertFalse($this->policy->viewAny($inactiveUser));

        [$disabledUser, $disabledMembership] = $this->makeMember(
            $this->alpha,
            'Admin',
            null,
            'inactive',
        );
        $this->activate($disabledUser, $disabledMembership);

        $this->assertFalse($this->policy->viewAny($disabledUser));
    }

    public function test_without_context_all_policy_checks_fail_closed(): void
    {
        TenantContext::clear();

        $this->assertFalse($this->policy->viewAny($this->adminUser));
        $this->assertFalse($this->policy->view($this->adminUser, $this->otherEmployee));
    }
}
