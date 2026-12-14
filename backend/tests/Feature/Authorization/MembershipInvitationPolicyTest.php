<?php

namespace Tests\Feature\Authorization;

use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Tenant;
use App\Policies\InvitationPolicy;
use App\Policies\MembershipPolicy;

class MembershipInvitationPolicyTest extends AuthorizationTestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    private Membership $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->makeTenant('Tenant Alpha');
        $this->beta = $this->makeTenant('Tenant Beta');
        [, $this->target] = $this->makeMember($this->alpha, 'Employee');
    }

    public function test_only_admin_can_view_memberships_and_grant_roles(): void
    {
        $policy = new MembershipPolicy;
        [$admin, $adminMembership] = $this->makeMember($this->alpha, 'Admin');
        $this->activate($admin, $adminMembership);

        $this->assertTrue($policy->viewAny($admin));
        $this->assertTrue($policy->view($admin, $this->target));
        $this->assertTrue($policy->update($admin, $this->target));
        $this->assertTrue($policy->assignRole($admin, $this->target));
        $this->assertTrue($policy->revokeRole($admin, $this->target));

        [$hr, $hrMembership] = $this->makeMember($this->alpha, 'HR');
        $this->activate($hr, $hrMembership);

        $this->assertTrue($policy->viewAny($hr));
        $this->assertTrue($policy->view($hr, $this->target));
        $this->assertFalse($policy->assignRole($hr, $this->target));
        $this->assertFalse($policy->revokeRole($hr, $this->target));
        $this->assertFalse($policy->update($hr, $this->target));
        $this->assertFalse($policy->delete($hr, $this->target));

        foreach (['Manager', 'Employee', 'Auditor'] as $role) {
            [$user, $membership] = $this->makeMember($this->alpha, $role);
            $this->activate($user, $membership);

            $this->assertFalse($policy->viewAny($user));
            $this->assertFalse($policy->assignRole($user, $this->target));
        }
    }

    public function test_hr_and_admin_can_invite_and_revoke_but_others_cannot(): void
    {
        $policy = new InvitationPolicy;
        $invitation = Invitation::factory()->create([
            'tenant_id' => $this->alpha->id,
            'membership_id' => $this->target->id,
        ]);

        foreach (['Admin', 'HR'] as $role) {
            [$user, $membership] = $this->makeMember($this->alpha, $role);
            $this->activate($user, $membership);

            $this->assertTrue($policy->viewAny($user));
            $this->assertTrue($policy->view($user, $invitation));
            $this->assertTrue($policy->create($user));
            $this->assertTrue($policy->revoke($user, $invitation));
        }

        foreach (['Manager', 'Employee', 'Auditor'] as $role) {
            [$user, $membership] = $this->makeMember($this->alpha, $role);
            $this->activate($user, $membership);

            $this->assertFalse($policy->viewAny($user));
            $this->assertFalse($policy->create($user));
            $this->assertFalse($policy->revoke($user, $invitation));
        }
    }

    public function test_cross_tenant_membership_and_invitation_are_denied(): void
    {
        [, $betaMembership] = $this->makeMember($this->beta, 'Employee');
        $alphaInvitation = Invitation::factory()->create([
            'tenant_id' => $this->alpha->id,
            'membership_id' => $this->target->id,
        ]);

        [$admin, $adminMembership] = $this->makeMember($this->alpha, 'Admin');
        $this->activate($admin, $adminMembership);

        $this->assertFalse((new MembershipPolicy)->view($admin, $betaMembership));
        $this->assertFalse((new MembershipPolicy)->assignRole($admin, $betaMembership));
        $this->assertTrue((new InvitationPolicy)->view($admin, $alphaInvitation));
    }
}
