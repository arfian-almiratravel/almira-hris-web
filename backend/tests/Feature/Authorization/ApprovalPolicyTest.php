<?php

namespace Tests\Feature\Authorization;

use App\Models\Tenant;
use App\Models\TenantContext;
use App\Policies\ApprovalInstancePolicy;
use Tests\Feature\Authorization\Support\ApprovableSubjectStub;

class ApprovalPolicyTest extends AuthorizationTestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    private ApprovableSubjectStub $instance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->makeTenant('Tenant Alpha');
        $this->beta = $this->makeTenant('Tenant Beta');

        [, $requester] = $this->makeMember($this->alpha, 'Employee');
        [$manager, $approver] = $this->makeMember($this->alpha, 'Manager');

        $this->instance = new ApprovableSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: $requester->employee_id,
            requesterMembershipId: $requester->id,
            resolvedApproverMembershipId: $approver->id,
        );
    }

    public function test_assigned_list_requires_approval_view_and_auditor_is_denied(): void
    {
        $policy = new ApprovalInstancePolicy;

        foreach (['Admin', 'HR', 'Manager', 'Employee'] as $role) {
            [$user, $membership] = $this->makeMember($this->alpha, $role);
            $this->activate($user, $membership);

            $this->assertTrue($policy->viewAny($user), $role);
        }

        [$auditor, $auditorMembership] = $this->makeMember($this->alpha, 'Auditor');
        $this->activate($auditor, $auditorMembership);

        $this->assertFalse($policy->viewAny($auditor));

        TenantContext::clear();
        [$admin, $adminMembership] = $this->makeMember($this->alpha, 'Admin');
        TenantContext::clear();
        $this->actingAs($admin);

        $this->assertFalse($policy->viewAny($admin));
    }

    public function test_resolved_approver_can_view_and_act_but_not_when_inactive(): void
    {
        [$manager, $approver] = $this->makeMember($this->alpha, 'Manager');
        $policy = new ApprovalInstancePolicy;

        $this->instance = new ApprovableSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: 'emp-target',
            requesterMembershipId: 'requester-membership',
            resolvedApproverMembershipId: $approver->id,
        );

        $this->activate($manager, $approver);

        $this->assertTrue($policy->view($manager, $this->instance));
        $this->assertTrue($policy->act($manager, $this->instance));
        // A Manager who is the resolved approver may approve/reject but may not
        // cancel a T12 approval; cancel is limited to Admin/HR.
        $this->assertFalse($policy->cancel($manager, $this->instance));

        $approver->forceFill(['status' => 'inactive'])->save();
        $this->activate($manager, $approver->refresh());

        $this->assertFalse($policy->view($manager, $this->instance));
        $this->assertFalse($policy->act($manager, $this->instance));
        $this->assertFalse($policy->cancel($manager, $this->instance));
    }

    public function test_stalled_instance_cannot_be_acted_on_even_by_the_resolved_approver(): void
    {
        [$manager, $approver] = $this->makeMember($this->alpha, 'Manager');
        $stalled = new ApprovableSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: 'emp-target',
            requesterMembershipId: 'requester-membership',
            resolvedApproverMembershipId: $approver->id,
            stalled: true,
        );

        $this->activate($manager, $approver);

        $policy = new ApprovalInstancePolicy;

        $this->assertTrue($policy->view($manager, $stalled));
        $this->assertFalse($policy->act($manager, $stalled));
        $this->assertFalse($policy->cancel($manager, $stalled));
    }

    public function test_active_delegate_can_act_but_expired_delegation_cannot(): void
    {
        [$delegate, $delegateMembership] = $this->makeMember($this->alpha, 'Manager');

        $active = new ApprovableSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: 'emp-target',
            requesterMembershipId: 'requester-membership',
            resolvedApproverMembershipId: 'approver-membership',
            activeDelegationMembershipId: $delegateMembership->id,
        );

        $expired = new ApprovableSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: 'emp-target',
            requesterMembershipId: 'requester-membership',
            resolvedApproverMembershipId: 'approver-membership',
            activeDelegationMembershipId: null,
        );

        $policy = new ApprovalInstancePolicy;
        $this->activate($delegate, $delegateMembership);

        $this->assertTrue($policy->view($delegate, $active));
        $this->assertTrue($policy->act($delegate, $active));
        $this->assertFalse($policy->act($delegate, $expired));
    }

    public function test_self_approval_is_denied_even_when_routing_resolves_to_self(): void
    {
        [, $selfApprover] = $this->makeMember($this->alpha, 'Admin');

        $instance = new ApprovableSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: 'emp-target',
            requesterMembershipId: $selfApprover->id,
            resolvedApproverMembershipId: $selfApprover->id,
        );

        $user = $selfApprover->user;

        $this->activate($user, $selfApprover->refresh());

        $policy = new ApprovalInstancePolicy;

        $this->assertTrue($policy->view($user, $instance));
        $this->assertFalse($policy->act($user, $instance));
    }

    public function test_non_resolved_admin_has_no_blanket_bypass(): void
    {
        [$admin, $adminMembership] = $this->makeMember($this->alpha, 'Admin');
        $policy = new ApprovalInstancePolicy;
        $this->activate($admin, $adminMembership);

        $this->assertFalse($policy->view($admin, $this->instance));
        $this->assertFalse($policy->act($admin, $this->instance));
        $this->assertFalse($policy->cancel($admin, $this->instance));
    }

    public function test_stalled_recovery_cancel_is_limited_to_hr_and_admin(): void
    {
        $stalled = new ApprovableSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: 'emp-target',
            requesterMembershipId: 'requester-membership',
            resolvedApproverMembershipId: null,
            stalled: true,
        );

        $policy = new ApprovalInstancePolicy;

        foreach (['Admin', 'HR'] as $role) {
            [$user, $membership] = $this->makeMember($this->alpha, $role);
            $this->activate($user, $membership);

            $this->assertTrue($policy->view($user, $stalled));
            $this->assertTrue($policy->cancel($user, $stalled));
        }

        [$manager, $managerMembership] = $this->makeMember($this->alpha, 'Manager');
        $this->activate($manager, $managerMembership);

        $this->assertFalse($policy->cancel($manager, $stalled));
    }

    public function test_not_pending_cross_tenant_and_auditor_are_denied(): void
    {
        [$admin, $adminMembership] = $this->makeMember($this->alpha, 'Admin');
        $policy = new ApprovalInstancePolicy;
        $this->activate($admin, $adminMembership);

        $decided = new ApprovableSubjectStub(
            tenantId: $this->alpha->id,
            employeeId: 'emp-target',
            requesterMembershipId: 'requester-membership',
            resolvedApproverMembershipId: $adminMembership->id,
            pending: false,
        );

        $this->assertFalse($policy->act($admin, $decided));
        $this->assertFalse($policy->cancel($admin, $decided));

        $crossTenant = new ApprovableSubjectStub(
            tenantId: $this->beta->id,
            employeeId: 'emp-target',
            requesterMembershipId: 'requester-membership',
            resolvedApproverMembershipId: $adminMembership->id,
        );

        $this->assertFalse($policy->act($admin, $crossTenant));

        [$auditor, $auditorMembership] = $this->makeMember($this->alpha, 'Auditor');
        $this->activate($auditor, $auditorMembership);

        $this->assertFalse($policy->view($auditor, $this->instance));
        $this->assertFalse($policy->act($auditor, $this->instance));
    }
}
