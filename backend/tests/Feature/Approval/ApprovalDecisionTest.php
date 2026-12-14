<?php

namespace Tests\Feature\Approval;

use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;
use App\Models\AuditEvent;
use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Models\TenantContext;
use Illuminate\Support\Str;
use Tests\Feature\Approval\Support\ApprovalTestCase;
use Tests\Feature\Approval\Support\FakeSubjectHandler;

class ApprovalDecisionTest extends ApprovalTestCase
{
    public function test_approve_is_atomic_and_writes_decision_subject_audit_and_outbox(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Approve');
        [$managerUser, $manager, $managerEmployee] = $this->memberWithEmployee($tenant, 'Manager', 'EMP-MGR', 'Manager One');
        [, $requester, $requesterEmployee] = $this->memberWithEmployee($tenant, 'Employee', 'EMP-REQ', 'Requester One');
        $this->makeAssignment($tenant, $requesterEmployee, $managerEmployee);

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $manager);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
            'employee_id' => $requesterEmployee->id,
        ]);

        $this->loginAs($managerUser, $manager, $tenant);

        $response = $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Sesuai kebijakan.',
        ]);

        $response->assertRedirect('/approvals/'.$instance->id);
        $response->assertSessionHas('status', 'Pengajuan disetujui.');

        TenantContext::runForTenant($tenant->id, function () use ($instance, $manager, $tenant): void {
            $instance->refresh();

            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $instance->status);
            $this->assertSame(2, (int) $instance->version);

            $decision = ApprovalDecision::query()->where('approval_instance_id', $instance->id)->first();
            $this->assertNotNull($decision);
            $this->assertSame('approved', $decision->decision);
            $this->assertSame($manager->id, $decision->approver_membership_id);
            $this->assertNull($decision->acted_for_membership_id);
            $this->assertNull($decision->delegation_id);
            $this->assertSame('Sesuai kebijakan.', $decision->reason);
            $this->assertSame(2, (int) $decision->version);

            $audit = AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_SUCCESS)
                ->where('entity_id', $instance->id)
                ->first();
            $this->assertNotNull($audit);

            $outbox = OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'approval.approved')
                ->first();
            $this->assertNotNull($outbox);
            $this->assertSame($instance->id, $outbox->payload['approval_instance_id']);
            $this->assertSame('approved', $outbox->payload['decision']);
        });

        $this->assertSame('approved', FakeSubjectHandler::statusOf('leave_request', $instance->approvable_id));
    }

    public function test_reject_requires_reason_then_updates_subject_without_ledger(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Reject');
        [$managerUser, $manager] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $manager);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($managerUser, $manager, $tenant);

        $invalid = $this->post('/approvals/'.$instance->id.'/reject', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $invalid->assertSessionHasErrorsIn('reject', ['reason']);
        $this->assertSame(ApprovalInstance::STATUS_PENDING, $this->instanceStatus($tenant, $instance));

        $valid = $this->post('/approvals/'.$instance->id.'/reject', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Dokumen tidak lengkap.',
        ]);

        $valid->assertRedirect('/approvals/'.$instance->id);
        $valid->assertSessionHas('status', 'Pengajuan ditolak.');

        TenantContext::runForTenant($tenant->id, function () use ($instance): void {
            $instance->refresh();
            $this->assertSame(ApprovalInstance::STATUS_REJECTED, $instance->status);
            $this->assertSame(1, ApprovalDecision::query()->where('approval_instance_id', $instance->id)->count());
            $this->assertSame(0, OutboxEvent::query()->where('event_type', 'approval.approved')->count());
            $this->assertSame(1, OutboxEvent::query()->where('event_type', 'approval.rejected')->count());
        });

        $this->assertSame('rejected', FakeSubjectHandler::statusOf('leave_request', $instance->approvable_id));
    }

    public function test_stale_version_returns_409_without_overwrite(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Stale');
        [$managerUser, $manager] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $manager);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($managerUser, $manager, $tenant);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 2,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(409);

        TenantContext::runForTenant($tenant->id, function () use ($instance, $tenant): void {
            $instance->refresh();
            $this->assertSame(ApprovalInstance::STATUS_PENDING, $instance->status);
            $this->assertSame(1, (int) $instance->version);
            $this->assertSame(0, ApprovalDecision::query()->count());
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->count());
        });
    }

    public function test_self_approval_is_denied_without_data_change(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Self');
        [$user, $membership] = $this->makeMember($tenant, 'Admin');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $membership);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $membership->id,
            'employee_id' => $membership->employee_id,
        ]);

        $this->loginAs($user, $membership, $tenant);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(403);

        $this->assertSame(ApprovalInstance::STATUS_PENDING, $this->instanceStatus($tenant, $instance));
        $this->assertSame(0, $this->decisionCount($tenant));

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance): void {
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->where('entity_id', $instance->id)
                ->count());
        });
    }

    public function test_wrong_approver_is_denied_and_audited(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Wrong');
        [$wrongUser, $wrong] = $this->makeMember($tenant, 'Manager');
        [, $resolved] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $resolved);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($wrongUser, $wrong, $tenant);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(403);

        $this->assertSame(ApprovalInstance::STATUS_PENDING, $this->instanceStatus($tenant, $instance));

        TenantContext::runForTenant($tenant->id, function () use ($tenant): void {
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->count());
        });
    }

    public function test_cross_tenant_instance_is_404_and_audited_with_actor_tenant(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha T12 Cross');
        $beta = $this->makeTenant('Tenant Beta T12 Cross');

        [$alphaUser, $alphaManager] = $this->makeMember($alpha, 'Manager');
        [, $betaManager] = $this->makeMember($beta, 'Manager');

        $betaRule = $this->approvalRule($beta);
        $this->approvalStep($betaRule);
        $betaInstance = $this->approvalInstance($beta, $betaRule, $betaManager);
        $this->registerSubjectForTenant($beta, 'leave_request', 'leave', $betaInstance->approvable_id);

        $this->loginAs($alphaUser, $alphaManager, $alpha);

        $this->post('/approvals/'.$betaInstance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertNotFound();

        TenantContext::runForTenant($alpha->id, function () use ($alpha, $betaInstance): void {
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $alpha->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->where('entity_id', $betaInstance->id)
                ->count());
        });
    }

    public function test_idempotent_replay_has_no_effect_and_conflicting_payload_is_409(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Idempotency');
        [$managerUser, $manager] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $manager);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($managerUser, $manager, $tenant);
        $key = (string) Str::uuid();

        $payload = [
            'expected_version' => 1,
            'idempotency_key' => $key,
            'reason' => 'Disetujui.',
        ];

        $this->post('/approvals/'.$instance->id.'/approve', $payload)
            ->assertRedirect('/approvals/'.$instance->id);

        $counts = $this->counts($tenant);

        $this->post('/approvals/'.$instance->id.'/approve', $payload)
            ->assertRedirect('/approvals/'.$instance->id)
            ->assertSessionHas('status', 'Pengajuan disetujui.');

        $this->assertSame($counts, $this->counts($tenant));

        // Same key, different decision/payload: idempotency conflict before the
        // already-decided check.
        $this->post('/approvals/'.$instance->id.'/reject', [
            'expected_version' => 1,
            'idempotency_key' => $key,
            'reason' => 'Berbeda.',
        ])->assertStatus(409);

        // New key after decided: already decided.
        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(409);
    }

    private function instanceStatus(Tenant $tenant, ApprovalInstance $instance): string
    {
        return TenantContext::runForTenant($tenant->id, function () use ($instance): string {
            return (string) $instance->refresh()->status;
        });
    }

    private function decisionCount(Tenant $tenant): int
    {
        return TenantContext::runForTenant(
            $tenant->id,
            static fn (): int => ApprovalDecision::query()->count(),
        );
    }

    /**
     * @return array{decisions:int,audit:int,outbox:int}
     */
    private function counts(Tenant $tenant): array
    {
        return TenantContext::runForTenant($tenant->id, static fn (): array => [
            'decisions' => ApprovalDecision::query()->count(),
            'audit' => AuditEvent::query()->where('tenant_id', $tenant->id)->count(),
            'outbox' => OutboxEvent::query()->where('tenant_id', $tenant->id)->count(),
        ]);
    }
}
