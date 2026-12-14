<?php

namespace Tests\Feature\Approval;

use App\Models\TenantContext;
use Tests\Feature\Approval\Support\ApprovalTestCase;

class ApprovalShowTest extends ApprovalTestCase
{
    public function test_requester_can_open_read_only_detail_without_decision_forms(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Show Requester');
        [$requesterUser, $requester] = $this->makeMember($tenant, 'Employee');
        [, $approver] = $this->makeMember($tenant, 'Manager');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $approver);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($requesterUser, $requester, $tenant);

        $response = $this->get('/approvals/'.$instance->id);

        $response->assertOk();
        $response->assertSee('Detail approval');
        $response->assertSee('Bukan approver aktif');
        $response->assertDontSee('id="approve-form"', false);
        $response->assertDontSee('id="reject-form"', false);
        $response->assertDontSee('id="cancel-form"', false);
    }

    public function test_same_tenant_non_approver_is_403_and_cross_tenant_is_404(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha T12 Show');
        $beta = $this->makeTenant('Tenant Beta T12 Show');

        [$wrongUser, $wrong] = $this->makeMember($alpha, 'Manager');
        [$alphaUser, $alphaManager] = $this->makeMember($alpha, 'Manager');
        [, $betaManager] = $this->makeMember($beta, 'Manager');

        $alphaRule = $this->approvalRule($alpha);
        $this->approvalStep($alphaRule);
        $alphaInstance = $this->approvalInstance($alpha, $alphaRule, $alphaManager);

        $betaRule = $this->approvalRule($beta);
        $this->approvalStep($betaRule);
        $betaInstance = $this->approvalInstance($beta, $betaRule, $betaManager);

        $this->registerSubjectForTenant($alpha, 'leave_request', 'leave', $alphaInstance->approvable_id);
        $this->registerSubjectForTenant($beta, 'leave_request', 'leave', $betaInstance->approvable_id);

        $this->loginAs($wrongUser, $wrong, $alpha);
        $this->get('/approvals/'.$alphaInstance->id)->assertForbidden();

        $this->loginAs($alphaUser, $alphaManager, $alpha);
        $this->get('/approvals/'.$betaInstance->id)->assertNotFound();
    }

    public function test_stalled_instance_detail_is_409_and_hr_sees_recovery_cancel(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Show Stalled');
        [$hrUser, $hr] = $this->makeMember($tenant, 'HR');
        [, $inactiveManager] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        TenantContext::runWithoutTenant(
            static fn () => $inactiveManager->forceFill(['status' => 'inactive'])->save(),
        );

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $inactiveManager);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($hrUser, $hr, $tenant);

        $response = $this->get('/approvals/'.$instance->id);

        $response->assertStatus(409);
        $response->assertSee('stalled');
        $response->assertSee('id="cancel-form"', false);
        $response->assertDontSee('id="approve-form"', false);
        $response->assertDontSee('id="reject-form"', false);
    }
}
