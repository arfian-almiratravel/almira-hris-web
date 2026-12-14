<?php

namespace Tests\Feature\Leave;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalRequestContext;
use App\Domain\Approval\Exceptions\SelfApprovalException;
use App\Models\ApprovalInstance;
use App\Models\ApprovalRule;
use App\Models\Employee;
use App\Models\LeaveAccount;
use App\Models\LeaveLedger;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class LeaveApprovalCancelTest extends LeaveTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_approved_decision_debits_ledger_exactly_once_and_replay_is_idempotent(): void
    {
        [$tenant, $employee, , $membership, $policy, $account, $managerEmployee, $managerMembership] = $this->fixture();
        $request = $this->awaitingRequest($tenant, $employee, $policy, $account, $membership, $managerMembership);
        $instance = $this->instanceFor($tenant, $request, $managerMembership);

        $key = (string) Str::uuid();

        TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership, $key): void {
            app(ApprovalEngine::class)->decide(
                $instance,
                $managerMembership,
                'approved',
                1,
                $key,
                null,
                new ApprovalRequestContext,
            );
        }, $managerMembership, 'Asia/Jakarta');

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->status);
        $this->assertSame(2, $request->version);
        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count());

        $ledger = LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->firstOrFail();
        $this->assertSame('-3.00', $ledger->delta);
        $this->assertSame('9.00', $ledger->balance_after);
        $this->assertSame(LeaveLedger::SOURCE_APPROVAL, $ledger->source_type);

        $account->refresh();
        $this->assertSame('9.00', $account->balance_cache);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'actor_membership_id' => $managerMembership->id,
            'action' => 'leave.request.approved',
            'entity_id' => $request->id,
            'outcome' => 'success',
        ]);

        // Same idempotency key: engine replay, no second ledger/decision.
        TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership, $key): void {
            app(ApprovalEngine::class)->decide(
                $instance,
                $managerMembership,
                'approved',
                1,
                $key,
                null,
                new ApprovalRequestContext,
            );
        }, $managerMembership, 'Asia/Jakarta');

        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count());

        $this->assertSame($managerEmployee->id, $managerMembership->employee_id);
    }

    public function test_rejected_decision_writes_no_ledger(): void
    {
        [$tenant, $employee, , $membership, $policy, $account, , $managerMembership] = $this->fixture();
        $request = $this->awaitingRequest($tenant, $employee, $policy, $account, $membership, $managerMembership);
        $instance = $this->instanceFor($tenant, $request, $managerMembership);

        TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership): void {
            app(ApprovalEngine::class)->decide(
                $instance,
                $managerMembership,
                'rejected',
                1,
                (string) Str::uuid(),
                'Beban kerja tim tidak memungkinkan.',
                new ApprovalRequestContext,
            );
        }, $managerMembership, 'Asia/Jakarta');

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_REJECTED, $request->status);
        $this->assertSame(0, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count());

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'action' => 'leave.request.rejected',
            'entity_id' => $request->id,
            'outcome' => 'success',
        ]);
    }

    public function test_self_approval_is_rejected_server_side(): void
    {
        [$tenant, $employee, , $membership, $policy, $account] = $this->fixture();
        $request = $this->awaitingRequest($tenant, $employee, $policy, $account, $membership, $membership);
        $instance = $this->instanceFor($tenant, $request, $membership);

        $this->expectException(SelfApprovalException::class);

        TenantContext::runForTenant($tenant->id, function () use ($instance, $membership): void {
            app(ApprovalEngine::class)->decide(
                $instance,
                $membership,
                'approved',
                1,
                (string) Str::uuid(),
                null,
                new ApprovalRequestContext,
            );
        }, $membership, 'Asia/Jakarta');
    }

    public function test_t12_cancel_of_pending_request_marks_it_cancelled_without_ledger(): void
    {
        [$tenant, $employee, , $membership, $policy, $account, , $managerMembership] = $this->fixture();
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $request = $this->awaitingRequest($tenant, $employee, $policy, $account, $membership, $managerMembership);
        $instance = $this->instanceFor($tenant, $request, $hrMembership);

        TenantContext::runForTenant($tenant->id, function () use ($instance, $hrMembership): void {
            app(ApprovalEngine::class)->cancel(
                $instance,
                $hrMembership,
                1,
                (string) Str::uuid(),
                'Dibatalkan HR sebelum diputuskan.',
                new ApprovalRequestContext,
            );
        }, $hrMembership, 'Asia/Jakarta');

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_CANCELLED, $request->status);
        $this->assertSame(0, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count());

        $this->assertNotSame($hrUser->id, $membership->user_id);
    }

    public function test_cancel_pending_request_persists_reason_and_detail_shows_it(): void
    {
        [$tenant, $employee, $user, $membership, $policy, $account, , $managerMembership] = $this->fixture();
        $request = $this->awaitingRequest($tenant, $employee, $policy, $account, $membership, $managerMembership);
        $this->instanceFor($tenant, $request, $managerMembership);

        $this->loginAs($user, $membership, $tenant);

        $reason = 'Dibatalkan karena jadwal tim berubah.';

        $this->post(route('leave.cancel', $request), [
            'reason' => $reason,
            'expected_version' => 1,
            'confirm' => '1',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_CANCELLED, $request->status);
        $this->assertSame($reason, $request->cancellation_reason);

        $this->assertDatabaseHas('approval_decisions', [
            'tenant_id' => $tenant->id,
            'approval_instance_id' => ApprovalInstance::withoutGlobalScopes()
                ->where('approvable_id', $request->id)
                ->value('id'),
            'decision' => 'cancelled',
            'reason' => $reason,
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'action' => 'leave.request.cancelled',
            'entity_id' => $request->id,
        ]);

        $this->get(route('leave.show', $request))->assertOk()->assertSee($reason, false);
    }

    public function test_cancel_approved_request_writes_one_reversal_and_is_idempotent(): void
    {
        [$tenant, $employee, $user, $membership, $policy, $account, , $managerMembership] = $this->fixture();
        $request = $this->awaitingRequest($tenant, $employee, $policy, $account, $membership, $managerMembership);
        $instance = $this->instanceFor($tenant, $request, $managerMembership);

        TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership): void {
            app(ApprovalEngine::class)->decide($instance, $managerMembership, 'approved', 1, (string) Str::uuid(), null, new ApprovalRequestContext);
        }, $managerMembership, 'Asia/Jakarta');

        $request->refresh();
        $this->loginAs($user, $membership, $tenant);

        $key = (string) Str::uuid();
        $payload = [
            'reason' => 'Rencana perjalanan dibatalkan.',
            'expected_version' => $request->version,
            'confirm' => '1',
            'idempotency_key' => $key,
        ];

        $this->post(route('leave.cancel', $request), $payload)->assertRedirect();

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_REVERSED, $request->status);
        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)
            ->where('source_type', LeaveLedger::SOURCE_REVERSAL)->count());

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'actor_membership_id' => $membership->id,
            'action' => 'leave.request.reversed',
            'entity_id' => $request->id,
            'outcome' => 'success',
        ]);

        $reversal = LeaveLedger::withoutGlobalScopes()
            ->where('leave_request_id', $request->id)
            ->where('source_type', LeaveLedger::SOURCE_REVERSAL)
            ->firstOrFail();
        $this->assertSame('3.00', $reversal->delta);
        $this->assertSame('12.00', $reversal->balance_after);

        // Same key replays; different key after reversal is a 409 conflict.
        $this->post(route('leave.cancel', $request), $payload)->assertRedirect();
        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)
            ->where('source_type', LeaveLedger::SOURCE_REVERSAL)->count());

        $this->post(route('leave.cancel', $request), array_merge($payload, [
            'idempotency_key' => (string) Str::uuid(),
        ]))->assertStatus(409);

        $account->refresh();
        $this->assertSame('12.00', $account->balance_cache);
    }

    public function test_employee_can_cancel_draft_before_start_but_not_after_start_and_hr_can_cancel_anytime(): void
    {
        [$tenant, $employee, $user, $membership, $policy, $account] = $this->fixture();
        $draft = $this->requestFor($tenant, $employee, $policy, $account, $membership, $membership, [
            'status' => LeaveRequest::STATUS_DRAFT,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'quantity' => '2.00',
        ]);

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.cancel', $draft), [
            'reason' => 'Batal draft.',
            'expected_version' => 1,
            'confirm' => '1',
        ])->assertRedirect();

        $draft->refresh();
        $this->assertSame(LeaveRequest::STATUS_CANCELLED, $draft->status);

        // Stale version after the transition.
        $this->post(route('leave.cancel', $draft), [
            'reason' => 'Coba lagi.',
            'expected_version' => 1,
            'confirm' => '1',
        ])->assertStatus(409);

        $started = $this->requestFor($tenant, $employee, $policy, $account, $membership, $membership, [
            'status' => LeaveRequest::STATUS_APPROVED,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-02',
            'quantity' => '2.00',
            'version' => 1,
        ]);

        $this->post(route('leave.cancel', $started), [
            'reason' => 'Batal setelah mulai.',
            'expected_version' => 1,
            'confirm' => '1',
        ])->assertStatus(403);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->post(route('leave.cancel', $started), [
            'reason' => 'Dibatalkan HR setelah mulai.',
            'expected_version' => 1,
            'confirm' => '1',
        ])->assertRedirect();

        $started->refresh();
        $this->assertSame(LeaveRequest::STATUS_REVERSED, $started->status);
        $this->assertSame(
            1,
            LeaveLedger::withoutGlobalScopes()
                ->where('leave_request_id', $started->id)
                ->where('source_type', LeaveLedger::SOURCE_REVERSAL)
                ->count(),
        );
    }

    public function test_cancel_requires_reason_confirm_and_current_version(): void
    {
        [$tenant, $employee, $user, $membership, $policy, $account] = $this->fixture();
        $draft = $this->requestFor($tenant, $employee, $policy, $account, $membership, $membership);

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.cancel', $draft), [
            'reason' => '',
            'expected_version' => 1,
        ])->assertSessionHasErrors(['reason', 'confirm']);

        $draft->refresh();
        $this->assertSame(LeaveRequest::STATUS_DRAFT, $draft->status);
    }

    /**
     * @return array{0: Tenant, 1: Employee, 2: User, 3: Membership, 4: LeavePolicy, 5: LeaveAccount, 6: Employee, 7: Membership}
     */
    private function fixture(): array
    {
        $tenant = $this->makeTenant('Tenant T14 Approval');
        [$employee, $user, $membership] = $this->makeEmployeeMember($tenant, 'EMP-APP', 'Approval Employee');
        [$managerEmployee, , $managerMembership] = $this->makeEmployeeMember($tenant, 'EMP-APP-MGR', 'Approval Manager', 'Manager');
        $this->assignManager($tenant, $employee, $managerEmployee);
        $this->leaveRule($tenant);
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);

        return [$tenant, $employee, $user, $membership, $policy, $account, $managerEmployee, $managerMembership];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function requestFor(
        Tenant $tenant,
        Employee $employee,
        LeavePolicy $policy,
        LeaveAccount $account,
        Membership $requester,
        Membership $actor,
        array $overrides = [],
    ): LeaveRequest {
        return $this->makeRequest($tenant, $employee, $policy, $account, $requester, $actor, $overrides);
    }

    private function awaitingRequest(
        Tenant $tenant,
        Employee $employee,
        LeavePolicy $policy,
        LeaveAccount $account,
        Membership $requester,
        ?Membership $manager = null,
    ): LeaveRequest {
        return $this->requestFor($tenant, $employee, $policy, $account, $requester, $requester, [
            'status' => LeaveRequest::STATUS_AWAITING,
            'submitted_at' => now(),
        ]);
    }

    private function instanceFor(Tenant $tenant, LeaveRequest $request, Membership $approver): ApprovalInstance
    {
        $rule = ApprovalRule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('feature', 'leave')
            ->firstOrFail();

        return TenantContext::runWithoutTenant(function () use ($tenant, $request, $approver, $rule): ApprovalInstance {
            $instance = new ApprovalInstance;
            $instance->forceFill([
                'tenant_id' => $tenant->id,
                'approvable_type' => 'leave_request',
                'approvable_id' => $request->id,
                'approval_rule_id' => $rule->id,
                'approval_rule_version' => 1,
                'step_sequence' => 1,
                'resolved_approver_membership_id' => $approver->id,
                'resolved_from' => 'manager',
                'status' => ApprovalInstance::STATUS_PENDING,
                'version' => 1,
            ])->save();

            return $instance;
        });
    }
}
