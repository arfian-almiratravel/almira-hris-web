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

class ApprovalDelegationTest extends ApprovalTestCase
{
    public function test_active_delegate_can_decide_and_records_acted_for_and_delegation(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegate');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        [, $approver] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $approver);
        $delegation = $this->delegation($tenant, $approver, $delegate);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($delegateUser, $delegate, $tenant);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect('/approvals/'.$instance->id);

        TenantContext::runForTenant($tenant->id, function () use ($instance, $approver, $delegate, $delegation): void {
            $decision = ApprovalDecision::query()->where('approval_instance_id', $instance->id)->first();
            $this->assertNotNull($decision);
            $this->assertSame($delegate->id, $decision->approver_membership_id);
            $this->assertSame($approver->id, $decision->acted_for_membership_id);
            $this->assertSame($delegation->id, $decision->delegation_id);
        });

        $this->assertSame('approved', FakeSubjectHandler::statusOf('leave_request', $instance->approvable_id));
    }

    public function test_expired_delegation_is_409_on_detail_and_decision(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Expired');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        [, $approver] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $approver);
        $this->delegation($tenant, $approver, $delegate, 'leave', [
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
        ]);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($delegateUser, $delegate, $tenant);

        $this->get('/approvals/'.$instance->id)->assertStatus(409);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(409);

        $this->assertSame(ApprovalInstance::STATUS_PENDING, TenantContext::runForTenant(
            $tenant->id,
            static fn (): string => (string) $instance->refresh()->status,
        ));
        $this->assertSame(0, TenantContext::runForTenant(
            $tenant->id,
            static fn (): int => ApprovalDecision::query()->count(),
        ));
    }

    public function test_delegate_cannot_approve_their_own_request(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegate Self');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        [, $approver] = $this->makeMember($tenant, 'Manager');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $approver);
        $delegation = $this->delegation($tenant, $approver, $delegate);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $delegate->id,
            'employee_id' => $delegate->employee_id,
        ]);

        $this->loginAs($delegateUser, $delegate, $tenant);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(403);

        $this->assertSame(ApprovalInstance::STATUS_PENDING, TenantContext::runForTenant(
            $tenant->id,
            static fn (): string => (string) $instance->refresh()->status,
        ));
        $this->assertSame($delegate->id, $delegation->delegate_membership_id);
    }

    public function test_inactive_resolved_approver_is_stalled_and_hr_can_cancel_recovery(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Stalled');
        [, $inactiveManager] = $this->makeMember($tenant, 'Manager', null, 'active');
        [$hrUser, $hr] = $this->makeMember($tenant, 'HR');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        // Retire the resolved approver after the instance snapshot was written.
        TenantContext::runWithoutTenant(fn () => $inactiveManager->forceFill(['status' => 'inactive'])->save());

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $inactiveManager);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
            'cancelled_status' => 'cancelled',
        ]);

        $this->loginAs($hrUser, $hr, $tenant);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(409);

        $this->post('/approvals/'.$instance->id.'/cancel', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Pemulihan approver nonaktif.',
        ])->assertRedirect('/approvals/'.$instance->id);

        TenantContext::runForTenant($tenant->id, function () use ($instance, $hr): void {
            $instance->refresh();
            $this->assertSame(ApprovalInstance::STATUS_CANCELLED, $instance->status);

            $decision = ApprovalDecision::query()->where('approval_instance_id', $instance->id)->first();
            $this->assertNotNull($decision);
            $this->assertSame('cancelled', $decision->decision);
            $this->assertSame($hr->id, $decision->approver_membership_id);
            $this->assertSame('Pemulihan approver nonaktif.', $decision->reason);
        });
    }

    public function test_manager_cannot_cancel_even_when_resolved_approver(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Cancel Role');
        [$managerUser, $manager] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $manager);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($managerUser, $manager, $tenant);

        $this->post('/approvals/'.$instance->id.'/cancel', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Batal.',
        ])->assertStatus(403);

        $this->assertSame(ApprovalInstance::STATUS_PENDING, TenantContext::runForTenant(
            $tenant->id,
            static fn (): string => (string) $instance->refresh()->status,
        ));
    }

    public function test_same_delegate_with_two_active_feature_delegations_can_approve_both(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Multi Feature Delegate');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        [, $approver] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $leaveRule = $this->approvalRule($tenant, 'leave');
        $this->approvalStep($leaveRule);
        $attendanceRule = $this->approvalRule($tenant, 'attendance_correction');
        $this->approvalStep($attendanceRule);

        $leave = $this->approvalInstance($tenant, $leaveRule, $approver, 'leave_request');
        $attendance = $this->approvalInstance($tenant, $attendanceRule, $approver, 'attendance_correction');

        // Create leave first, attendance last: the newest relationship is the
        // other feature and used to shadow the matching leave delegation.
        $this->delegation($tenant, $approver, $delegate, 'leave');
        $this->delegation($tenant, $approver, $delegate, 'attendance_correction');

        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $leave->approvable_id, [
            'requester_membership_id' => $requester->id,
            'label' => 'Cuti tahunan',
        ]);
        $this->registerSubjectForTenant($tenant, 'attendance_correction', 'attendance_correction', $attendance->approvable_id, [
            'requester_membership_id' => $requester->id,
            'label' => 'Koreksi absensi',
            'cancelled_status' => 'draft',
        ]);

        $this->loginAs($delegateUser, $delegate, $tenant);

        $this->post('/approvals/'.$leave->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect('/approvals/'.$leave->id);

        $this->post('/approvals/'.$attendance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect('/approvals/'.$attendance->id);

        TenantContext::runForTenant($tenant->id, function () use ($leave, $attendance, $delegate): void {
            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $leave->refresh()->status);
            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $attendance->refresh()->status);
            $this->assertSame(2, ApprovalDecision::query()
                ->whereIn('approval_instance_id', [$leave->id, $attendance->id])
                ->where('approver_membership_id', $delegate->id)
                ->count());
        });

        $this->assertSame('approved', FakeSubjectHandler::statusOf('leave_request', $leave->approvable_id));
        $this->assertSame('approved', FakeSubjectHandler::statusOf('attendance_correction', $attendance->approvable_id));
    }

    public function test_delegation_feature_mismatch_and_future_window_are_409_not_403(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegation Invalid');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        [, $approver] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $approver);
        $this->delegation($tenant, $approver, $delegate, 'attendance_correction');
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($delegateUser, $delegate, $tenant);

        $this->get('/approvals/'.$instance->id)->assertStatus(409);
        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(409);

        $this->assertSame(ApprovalInstance::STATUS_PENDING, TenantContext::runForTenant(
            $tenant->id,
            static fn (): string => (string) $instance->refresh()->status,
        ));
    }

    public function test_future_delegation_is_409_not_403(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegation Future');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        [, $approver] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $approver);
        $this->delegation($tenant, $approver, $delegate, 'leave', [
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($delegateUser, $delegate, $tenant);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(409);
    }

    public function test_revoked_delegation_is_409_not_403(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegation Revoked');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        [, $approver] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $approver);
        $this->delegation($tenant, $approver, $delegate, 'leave', [
            'status' => 'revoked',
        ]);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($delegateUser, $delegate, $tenant);

        $this->get('/approvals/'.$instance->id)->assertStatus(409);
        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(409);
    }

    public function test_delegate_without_approval_act_is_403(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegate No Act');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Employee');
        [, $approver] = $this->makeMember($tenant, 'Manager');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $approver);
        $this->delegation($tenant, $approver, $delegate);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($delegateUser, $delegate, $tenant);

        $this->get('/approvals/'.$instance->id)->assertOk();
        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(403);

        $this->assertSame(ApprovalInstance::STATUS_PENDING, TenantContext::runForTenant(
            $tenant->id,
            static fn (): string => (string) $instance->refresh()->status,
        ));
    }

    public function test_cancel_idempotent_replay_has_no_duplicate_effect(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Cancel Replay');
        [$hrUser, $hr] = $this->makeMember($tenant, 'HR');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $hr);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($hrUser, $hr, $tenant);
        $key = (string) Str::uuid();
        $payload = [
            'expected_version' => 1,
            'idempotency_key' => $key,
            'reason' => 'Permintaan pemohon.',
        ];

        $this->post('/approvals/'.$instance->id.'/cancel', $payload)
            ->assertRedirect('/approvals/'.$instance->id);

        $counts = $this->approvalCounts($tenant);

        $this->post('/approvals/'.$instance->id.'/cancel', $payload)
            ->assertRedirect('/approvals/'.$instance->id)
            ->assertSessionHas('status', 'Approval dibatalkan.');

        $this->assertSame($counts, $this->approvalCounts($tenant));
    }

    /**
     * @return array{decisions:int,audit:int,outbox:int}
     */
    private function approvalCounts(Tenant $tenant): array
    {
        return TenantContext::runForTenant($tenant->id, static fn (): array => [
            'decisions' => ApprovalDecision::query()->count(),
            'audit' => AuditEvent::query()->where('tenant_id', $tenant->id)->count(),
            'outbox' => OutboxEvent::query()->where('tenant_id', $tenant->id)->count(),
        ]);
    }

    public function test_hr_cancel_maps_attendance_correction_back_to_draft(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Cancel Correction');
        [$hrUser, $hr] = $this->makeMember($tenant, 'HR');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant, 'attendance_correction');
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $hr, 'attendance_correction');
        $this->registerSubjectForTenant($tenant, 'attendance_correction', 'attendance_correction', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
            'label' => 'Koreksi absensi',
            'cancelled_status' => 'draft',
        ]);

        $this->loginAs($hrUser, $hr, $tenant);

        $this->post('/approvals/'.$instance->id.'/cancel', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Dibatalkan pemohon.',
        ])->assertRedirect('/approvals/'.$instance->id);

        $this->assertSame(
            'draft',
            FakeSubjectHandler::statusOf('attendance_correction', $instance->approvable_id),
        );
    }

    public function test_hr_approver_can_cancel_pending_with_reason(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Cancel HR');
        [$hrUser, $hr] = $this->makeMember($tenant, 'HR');
        [, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $hr);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id, [
            'requester_membership_id' => $requester->id,
        ]);

        $this->loginAs($hrUser, $hr, $tenant);

        $this->post('/approvals/'.$instance->id.'/cancel', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Permintaan pemohon.',
        ])->assertRedirect('/approvals/'.$instance->id)
            ->assertSessionHas('status', 'Approval dibatalkan.');

        $this->assertSame('cancelled', FakeSubjectHandler::statusOf('leave_request', $instance->approvable_id));
    }
}
