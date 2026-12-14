<?php

namespace Tests\Feature\Approval;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\SubjectHandlerRegistry;
use App\Domain\Attendance\AttendanceCorrectionHandler;
use App\Domain\Leave\LeaveApprovalHandler;
use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\LeaveAccount;
use App\Models\LeaveLedger;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Feature\Approval\Support\ApprovalTestCase;

/**
 * T12 integration: approval screens and decisions over real T14 leave rows and
 * T13 attendance corrections.
 *
 * The T12 unit-style feature tests use an in-memory subject handler. This suite
 * registers the production {@see LeaveApprovalHandler} and
 * {@see AttendanceCorrectionHandler} and writes actual leave_requests/leave_ledger
 * and attendance_correction/attendance_event rows, so approve/reject/cancel,
 * stale versions, self-approval, delegation and the sequential two-actor check
 * validate the boundary between the generic engine and the domain handlers.
 */
class ApprovalRealSubjectEndToEndTest extends ApprovalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Parent flushes handlers; install the production handlers for this
        // integration suite so subject status/ledger/event effects are real.
        SubjectHandlerRegistry::register(new LeaveApprovalHandler);
        SubjectHandlerRegistry::register(new AttendanceCorrectionHandler);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_list_detail_and_approve_real_leave_request_write_ledger_audit_and_outbox(): void
    {
        [$tenant, $managerUser, $manager, , , $requester, $requesterEmployee, $policy, $account, $request] = $this->leaveFixture('Tenant T12 E2E Approve');
        $instance = $this->startInstance($tenant, $request, $requester);

        $this->loginAs($managerUser, $manager, $tenant);

        $list = $this->get('/approvals');
        $list->assertOk();
        $list->assertSee(url('/approvals/'.$instance->id), false);
        $list->assertSee('Cuti Tahunan');
        $list->assertSee('EMP-REQ');
        $list->assertSee('Menunggu');
        $list->assertDontSee('data-preview', false);

        $detail = $this->get('/approvals/'.$instance->id);
        $detail->assertOk();
        $detail->assertSee('Detail approval');
        $detail->assertSee('Requester One');
        $detail->assertSee('EMP-REQ');
        $detail->assertSee('Cuti Tahunan');
        $detail->assertSee('3 hari');
        $detail->assertSee('id="approve-form"', false);
        $detail->assertSee('id="reject-form"', false);
        $detail->assertSee('id="approval-timeline-heading"', false);
        $detail->assertSee('Langkah saat ini');
        $detail->assertDontSee('data-preview', false);
        $detail->assertDontSee('salary', false);
        $detail->assertDontSee('payroll', false);
        $detail->assertDontSee('Gaji', false);

        $response = $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Sesuai kebijakan cuti.',
        ]);

        $response->assertRedirect('/approvals/'.$instance->id);
        $response->assertSessionHas('status', 'Pengajuan disetujui.');

        TenantContext::runForTenant($tenant->id, function () use (
            $tenant,
            $instance,
            $manager,
            $requesterEmployee,
            $request,
            $account,
        ): void {
            $instance->refresh();
            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $instance->status);
            $this->assertSame(2, (int) $instance->version);

            $decision = ApprovalDecision::query()->where('approval_instance_id', $instance->id)->firstOrFail();
            $this->assertSame('approved', $decision->decision);
            $this->assertSame($manager->id, $decision->approver_membership_id);
            $this->assertNull($decision->acted_for_membership_id);
            $this->assertNull($decision->delegation_id);
            $this->assertSame('Sesuai kebijakan cuti.', $decision->reason);
            $this->assertSame(2, (int) $decision->version);

            $request->refresh();
            $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->status);
            $this->assertSame(2, (int) $request->version);
            $this->assertNotNull($request->decided_at);

            $ledger = LeaveLedger::query()->where('leave_request_id', $request->id)->sole();
            $this->assertSame('-3.00', $ledger->delta);
            $this->assertSame('9.00', $ledger->balance_after);
            $this->assertSame(LeaveLedger::SOURCE_APPROVAL, $ledger->source_type);
            $this->assertSame('leave.approval:'.$request->id, $ledger->event_key);
            $this->assertSame($manager->id, $ledger->created_by_membership_id);

            $account->refresh();
            $this->assertSame('9.00', $account->balance_cache);

            $approvalAudit = AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_SUCCESS)
                ->where('entity_id', $instance->id)
                ->firstOrFail();
            $this->assertSame($manager->id, $approvalAudit->actor_membership_id);

            $subjectAudit = AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'leave.request.approved')
                ->where('outcome', AuditEvent::OUTCOME_SUCCESS)
                ->where('entity_id', $request->id)
                ->firstOrFail();
            $this->assertSame($manager->id, $subjectAudit->actor_membership_id);

            $approvalOutbox = OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'approval.approved')
                ->firstOrFail();
            $this->assertSame($instance->id, $approvalOutbox->payload['approval_instance_id']);
            $this->assertSame($request->id, $approvalOutbox->payload['approvable_id']);
            $this->assertSame('approved', $approvalOutbox->payload['decision']);

            $subjectOutbox = OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'leave.request.approved')
                ->firstOrFail();
            $this->assertSame($request->id, $subjectOutbox->payload['leave_request_id']);
            $this->assertSame($requesterEmployee->id, $subjectOutbox->payload['employee_id']);
        });

        $after = $this->get('/approvals/'.$instance->id);
        $after->assertOk();
        $after->assertSee('Disetujui');
        $after->assertSee('Sesuai kebijakan cuti.');
        $after->assertDontSee('id="approve-form"', false);
        $after->assertDontSee('id="reject-form"', false);
        $after->assertDontSee('id="cancel-form"', false);
    }

    public function test_reject_real_leave_request_keeps_ledger_empty_and_shows_reason(): void
    {
        [$tenant, $managerUser, $manager, , , $requester, , , , $request] = $this->leaveFixture('Tenant T12 E2E Reject');
        $instance = $this->startInstance($tenant, $request, $requester);

        $this->loginAs($managerUser, $manager, $tenant);

        $invalid = $this->post('/approvals/'.$instance->id.'/reject', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $invalid->assertSessionHasErrorsIn('reject', ['reason']);

        $response = $this->post('/approvals/'.$instance->id.'/reject', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Tim kekurangan anggota pada tanggal tersebut.',
        ]);

        $response->assertRedirect('/approvals/'.$instance->id);
        $response->assertSessionHas('status', 'Pengajuan ditolak.');

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $request): void {
            $instance->refresh();
            $request->refresh();

            $this->assertSame(ApprovalInstance::STATUS_REJECTED, $instance->status);
            $this->assertSame(LeaveRequest::STATUS_REJECTED, $request->status);
            $this->assertSame(0, LeaveLedger::query()->where('leave_request_id', $request->id)->count());

            $decision = ApprovalDecision::query()->where('approval_instance_id', $instance->id)->firstOrFail();
            $this->assertSame('rejected', $decision->decision);
            $this->assertSame('Tim kekurangan anggota pada tanggal tersebut.', $decision->reason);

            $this->assertSame(1, OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'approval.rejected')
                ->count());
            $this->assertSame(1, OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'leave.request.rejected')
                ->count());
        });

        $detail = $this->get('/approvals/'.$instance->id);
        $detail->assertOk();
        $detail->assertSee('Ditolak');
        $detail->assertSee('Tim kekurangan anggota pada tanggal tersebut.');
        $detail->assertDontSee('id="approve-form"', false);
    }

    public function test_cancel_by_active_delegate_updates_real_leave_without_ledger(): void
    {
        [$tenant, , $manager, , , $requester, , , , $request] = $this->leaveFixture('Tenant T12 E2E Cancel');
        [$hrUser, $hr] = $this->makeMember($tenant, 'HR');
        $delegation = $this->delegation($tenant, $manager, $hr);

        $instance = $this->startInstance($tenant, $request, $requester);
        $this->loginAs($hrUser, $hr, $tenant);

        $show = $this->get('/approvals/'.$instance->id);
        $show->assertOk();
        $show->assertSee('Delegasi');
        $show->assertSee('Aktif');
        $show->assertSee('id="cancel-form"', false);

        $response = $this->post('/approvals/'.$instance->id.'/cancel', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Dibatalkan setelah penjadwalan ulang tim.',
        ]);

        $response->assertRedirect('/approvals/'.$instance->id);
        $response->assertSessionHas('status', 'Approval dibatalkan.');

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $request, $hr, $manager, $delegation): void {
            $instance->refresh();
            $request->refresh();

            $this->assertSame(ApprovalInstance::STATUS_CANCELLED, $instance->status);
            $this->assertSame(LeaveRequest::STATUS_CANCELLED, $request->status);
            $this->assertSame(0, LeaveLedger::query()->where('leave_request_id', $request->id)->count());

            $decision = ApprovalDecision::query()->where('approval_instance_id', $instance->id)->firstOrFail();
            $this->assertSame('cancelled', $decision->decision);
            $this->assertSame($hr->id, $decision->approver_membership_id);
            $this->assertSame($manager->id, $decision->acted_for_membership_id);
            $this->assertSame($delegation->id, $decision->delegation_id);

            $cancelAudit = AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.cancel')
                ->where('outcome', AuditEvent::OUTCOME_SUCCESS)
                ->where('entity_id', $instance->id)
                ->sole();
            $this->assertContains('acted_for_membership_id', $cancelAudit->changed_fields);
            $this->assertContains('delegation_id', $cancelAudit->changed_fields);
            $this->assertContains('status', $cancelAudit->changed_fields);

            $cancelOutbox = OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'approval.cancelled')
                ->sole();
            $this->assertSame($manager->id, $cancelOutbox->payload['acted_for_membership_id']);
            $this->assertSame($delegation->id, $cancelOutbox->payload['delegation_id']);

            $this->assertSame(1, OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'leave.request.cancelled')
                ->count());
        });
    }

    public function test_approve_by_active_delegate_records_acted_for_and_debites_ledger_once(): void
    {
        [$tenant, , $manager, , , $requester, , , $account, $request] = $this->leaveFixture('Tenant T12 E2E Delegate Approve');
        [$hrUser, $hr] = $this->makeMember($tenant, 'HR');
        $delegation = $this->delegation($tenant, $manager, $hr);

        $instance = $this->startInstance($tenant, $request, $requester);
        $this->loginAs($hrUser, $hr, $tenant);

        $show = $this->get('/approvals/'.$instance->id);
        $show->assertOk();
        $show->assertSee('Delegasi');
        $show->assertSee('Aktif');
        $show->assertSee('id="approve-form"', false);

        $response = $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Disetujui atas nama manager.',
        ]);

        $response->assertRedirect('/approvals/'.$instance->id);
        $response->assertSessionHas('status', 'Pengajuan disetujui.');

        TenantContext::runForTenant($tenant->id, function () use (
            $tenant,
            $instance,
            $request,
            $account,
            $hr,
            $manager,
            $delegation,
        ): void {
            $instance->refresh();
            $request->refresh();

            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $instance->status);
            $this->assertSame(2, (int) $instance->version);
            $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->status);

            $decision = ApprovalDecision::query()->where('approval_instance_id', $instance->id)->sole();
            $this->assertSame('approved', $decision->decision);
            $this->assertSame($hr->id, $decision->approver_membership_id);
            $this->assertSame($manager->id, $decision->acted_for_membership_id);
            $this->assertSame($delegation->id, $decision->delegation_id);

            $ledger = LeaveLedger::query()->where('leave_request_id', $request->id)->sole();
            $this->assertSame('-3.00', $ledger->delta);
            $this->assertSame('9.00', $ledger->balance_after);
            $this->assertSame($hr->id, $ledger->created_by_membership_id);

            $account->refresh();
            $this->assertSame('9.00', $account->balance_cache);

            $approvalAudit = AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_SUCCESS)
                ->where('entity_id', $instance->id)
                ->sole();
            $this->assertSame($hr->id, $approvalAudit->actor_membership_id);
            $this->assertContains('acted_for_membership_id', $approvalAudit->changed_fields);
            $this->assertContains('delegation_id', $approvalAudit->changed_fields);

            $approvalOutbox = OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'approval.approved')
                ->sole();
            $this->assertSame($hr->id, $approvalOutbox->payload['actor_membership_id']);
            $this->assertSame($manager->id, $approvalOutbox->payload['acted_for_membership_id']);
            $this->assertSame($delegation->id, $approvalOutbox->payload['delegation_id']);
        });
    }

    public function test_replay_of_approved_leave_decision_does_not_duplicate_ledger(): void
    {
        [$tenant, $managerUser, $manager, , , $requester, , , $account, $request] = $this->leaveFixture('Tenant T12 E2E Approve Replay');
        $instance = $this->startInstance($tenant, $request, $requester);

        $this->loginAs($managerUser, $manager, $tenant);

        $key = (string) Str::uuid();
        $payload = ['expected_version' => 1, 'idempotency_key' => $key];

        $first = $this->post('/approvals/'.$instance->id.'/approve', $payload);
        $first->assertRedirect('/approvals/'.$instance->id);
        $first->assertSessionHas('status', 'Pengajuan disetujui.');

        // Same key + same decision is a replay: 302 with the first outcome and
        // no new ledger/decision/outbox effect (AC-X03).
        $replay = $this->post('/approvals/'.$instance->id.'/approve', $payload);
        $replay->assertRedirect('/approvals/'.$instance->id);
        $replay->assertSessionHas('status', 'Pengajuan disetujui.');

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $request, $account): void {
            $instance->refresh();
            $request->refresh();
            $account->refresh();

            $this->assertSame(1, LeaveLedger::query()->where('leave_request_id', $request->id)->count());
            $this->assertSame('9.00', $account->balance_cache);
            $this->assertSame(1, ApprovalDecision::query()->where('approval_instance_id', $instance->id)->count());
            $this->assertSame(2, (int) $instance->version);
            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $instance->status);
            $this->assertSame(1, OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'approval.approved')
                ->count());
            $this->assertSame(1, OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'leave.request.approved')
                ->count());
        });
    }

    public function test_stale_version_on_real_leave_request_returns_409_without_any_effect(): void
    {
        [$tenant, $managerUser, $manager, , , $requester, , , , $request] = $this->leaveFixture('Tenant T12 E2E Stale');
        $instance = $this->startInstance($tenant, $request, $requester);

        $this->loginAs($managerUser, $manager, $tenant);

        $response = $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 2,
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $response->assertStatus(409);
        $response->assertSee('Data sudah berubah');
        $response->assertSee('Muat ulang data');

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $request): void {
            $instance->refresh();
            $request->refresh();

            $this->assertSame(ApprovalInstance::STATUS_PENDING, $instance->status);
            $this->assertSame(1, (int) $instance->version);
            $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->status);
            $this->assertSame(1, (int) $request->version);
            $this->assertSame(0, ApprovalDecision::query()->where('approval_instance_id', $instance->id)->count());
            $this->assertSame(0, LeaveLedger::query()->where('leave_request_id', $request->id)->count());
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->where('entity_id', $instance->id)
                ->count());
        });
    }

    public function test_self_approval_real_request_is_denied_and_audited_without_ledger(): void
    {
        $tenant = $this->makeTenant('Tenant T12 E2E Self');
        [$user, $membership, $employee] = $this->memberWithEmployee($tenant, 'Admin', 'EMP-SELF', 'Self Approver');
        $policy = $this->leavePolicy($tenant);
        $account = $this->leaveAccount($tenant, $employee, $policy);
        $request = $this->leaveRequest($tenant, $employee, $policy, $account, $membership, $membership);
        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $instance = $this->approvalInstance($tenant, $rule, $membership, 'leave_request', $request->id);

        $this->loginAs($user, $membership, $tenant);

        $show = $this->get('/approvals/'.$instance->id);
        $show->assertOk();
        $show->assertSee('Self-approval ditolak');
        $show->assertDontSee('id="approve-form"', false);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(403);

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $request): void {
            $instance->refresh();
            $request->refresh();

            $this->assertSame(ApprovalInstance::STATUS_PENDING, $instance->status);
            $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->status);
            $this->assertSame(0, ApprovalDecision::query()->where('approval_instance_id', $instance->id)->count());
            $this->assertSame(0, LeaveLedger::query()->where('leave_request_id', $request->id)->count());
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->where('entity_id', $instance->id)
                ->count());
        });
    }

    public function test_wrong_approver_and_cross_tenant_are_denied_on_real_request(): void
    {
        [$tenant, , , , , $requester, , , , $request] = $this->leaveFixture('Tenant T12 E2E Wrong');
        $instance = $this->startInstance($tenant, $request, $requester);

        [$wrongUser, $wrong] = $this->makeMember($tenant, 'Manager');

        $this->loginAs($wrongUser, $wrong, $tenant);
        $denied = $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $denied->assertForbidden();
        $denied->assertSee('Anda bukan approver aktif untuk pengajuan ini.');

        $otherTenant = $this->makeTenant('Tenant T12 E2E Other');
        [$otherUser, $other] = $this->makeMember($otherTenant, 'Manager');

        $this->loginAs($otherUser, $other, $otherTenant);
        $this->get('/approvals/'.$instance->id)->assertNotFound();

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $request): void {
            $instance->refresh();
            $request->refresh();

            $this->assertSame(ApprovalInstance::STATUS_PENDING, $instance->status);
            $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->status);
            $this->assertSame(0, ApprovalDecision::query()->where('approval_instance_id', $instance->id)->count());
            $this->assertSame(0, LeaveLedger::query()->where('leave_request_id', $request->id)->count());

            // AC-P08-6: the wrong same-tenant approver is denied and audited.
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->where('entity_id', $instance->id)
                ->count());
        });

        TenantContext::runForTenant($otherTenant->id, function () use ($otherTenant, $instance): void {
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $otherTenant->id)
                ->where('action', 'approval.show')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->where('entity_id', $instance->id)
                ->count());
        });
    }

    public function test_expired_delegation_on_real_leave_request_returns_409_without_effect(): void
    {
        [$tenant, , $manager, , , $requester, , , , $request] = $this->leaveFixture('Tenant T12 E2E Expired Delegation');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        $this->delegation($tenant, $manager, $delegate, 'leave', [
            'starts_at' => now()->subHours(3),
            'ends_at' => now()->subHour(),
        ]);

        $instance = $this->startInstance($tenant, $request, $requester);
        $this->loginAs($delegateUser, $delegate, $tenant);

        $show = $this->get('/approvals/'.$instance->id);
        $show->assertStatus(409);
        $show->assertSee('Delegasi berakhir');
        $show->assertDontSee('id="approve-form"', false);

        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(409);

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $request): void {
            $instance->refresh();
            $request->refresh();

            $this->assertSame(ApprovalInstance::STATUS_PENDING, $instance->status);
            $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->status);
            $this->assertSame(0, ApprovalDecision::query()->where('approval_instance_id', $instance->id)->count());
            $this->assertSame(0, LeaveLedger::query()->where('leave_request_id', $request->id)->count());
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'approval.approve')
                ->where('outcome', AuditEvent::OUTCOME_DENIED)
                ->where('entity_id', $instance->id)
                ->count());
        });
    }

    public function test_sequential_second_decision_is_rejected_as_already_decided(): void
    {
        [$tenant, $managerUser, $manager, , , $requester, , , , $request] = $this->leaveFixture('Tenant T12 E2E Race');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        $this->delegation($tenant, $manager, $delegate);

        $instance = $this->startInstance($tenant, $request, $requester);

        // This is intentionally sequential, not a real parallel race: the first
        // request commits, then the second actor still presents version 1. The
        // engine checks "already decided" before the version, so the 409 here is
        // an already-decided answer, not a version conflict.
        // True two-process concurrency (row locks/version conflicts) is covered
        // by tests/Integration/Approval/ApprovalConcurrencyMySqlTest.php on
        // MySQL and is run by the orchestrator; this feature test makes no claim
        // about real races.
        $this->loginAs($managerUser, $manager, $tenant);
        $first = $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $first->assertRedirect('/approvals/'.$instance->id);

        $this->loginAs($delegateUser, $delegate, $tenant);
        $second = $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $second->assertStatus(409);
        $second->assertSee('Pengajuan ini sudah diputuskan.');

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $request): void {
            $instance->refresh();
            $request->refresh();

            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $instance->status);
            $this->assertSame(2, (int) $instance->version);
            $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->status);
            $this->assertSame(1, ApprovalDecision::query()->where('approval_instance_id', $instance->id)->count());
            $this->assertSame(1, LeaveLedger::query()->where('leave_request_id', $request->id)->count());
            $this->assertSame(1, OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'approval.approved')
                ->count());
        });
    }

    public function test_attendance_correction_approval_uses_real_subject_and_creates_new_event_once(): void
    {
        $tenant = $this->makeTenant('Tenant T12 E2E Attendance');
        [$managerUser, $manager, $managerEmployee] = $this->memberWithEmployee($tenant, 'Manager', 'EMP-MGR-ATT', 'Attendance Manager');
        [, $requester, $requesterEmployee] = $this->memberWithEmployee($tenant, 'Employee', 'EMP-REQ-ATT', 'Attendance Requester');
        $this->makeAssignment($tenant, $requesterEmployee, $managerEmployee);

        $rule = $this->approvalRule($tenant, 'attendance_correction');
        $this->approvalStep($rule);

        // A real correction must point at a real original event: approving it
        // creates new events and must leave the original row untouched.
        $originalEvent = $this->originalAttendanceEvent($tenant, $requesterEmployee);
        $correction = $this->attendanceCorrection($tenant, $requesterEmployee, $requester, $originalEvent);
        $instance = $this->approvalInstance(
            $tenant,
            $rule,
            $manager,
            'attendance_correction',
            $correction->id,
        );

        $this->loginAs($managerUser, $manager, $tenant);

        $list = $this->get('/approvals?feature=attendance_correction');
        $list->assertOk();
        $list->assertSee('Koreksi absensi');
        $list->assertSee(url('/approvals/'.$instance->id), false);

        $detail = $this->get('/approvals/'.$instance->id);
        $detail->assertOk();
        $detail->assertSee('Koreksi absensi');
        $detail->assertSee('Koreksi edit untuk tanggal kerja 2026-12-10.');
        $detail->assertSee('id="approve-form"', false);

        $key = (string) Str::uuid();
        $response = $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => $key,
        ]);
        $response->assertRedirect('/approvals/'.$instance->id);

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $correction, $manager, $originalEvent): void {
            $instance->refresh();
            $correction->refresh();

            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $instance->status);
            $this->assertSame(AttendanceCorrection::STATUS_APPLIED, $correction->status);
            $this->assertSame($manager->id, $correction->approved_by_membership_id);
            $this->assertSame(2, (int) $correction->version);
            $this->assertSame($originalEvent->id, $correction->attendance_event_id);

            // The original event is immutable: same occurred_at/status/source.
            $originalEvent->refresh();
            $this->assertSame('2026-12-10 00:30:00', $originalEvent->occurred_at->utc()->format('Y-m-d H:i:s'));
            $this->assertSame(AttendanceEvent::STATUS_RECORDED, $originalEvent->status);
            $this->assertSame(AttendanceEvent::SOURCE_WEB, $originalEvent->source);
            $this->assertNull($originalEvent->corrects_event_id);

            $events = AttendanceEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('employee_id', $correction->employee_id)
                ->where('source', AttendanceEvent::SOURCE_CORRECTION)
                ->orderBy('event_type')
                ->get();

            $this->assertCount(2, $events);
            $this->assertSame(['clock_in', 'clock_out'], $events->pluck('event_type')->all());
            $this->assertSame(
                ['corr:'.$correction->id.':clock_in', 'corr:'.$correction->id.':clock_out'],
                $events->pluck('client_event_id')->all(),
            );
            $this->assertSame(
                [$originalEvent->id, $originalEvent->id],
                $events->pluck('corrects_event_id')->all(),
            );

            $this->assertSame(1, OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'attendance.correction.applied')
                ->count());
            $this->assertSame(1, AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('action', 'attendance.correction.applied')
                ->where('outcome', AuditEvent::OUTCOME_SUCCESS)
                ->count());
        });

        // Idempotent replay of the same key must not create another event nor
        // bump versions/decisions/outbox again.
        $this->post('/approvals/'.$instance->id.'/approve', [
            'expected_version' => 1,
            'idempotency_key' => $key,
        ])->assertRedirect('/approvals/'.$instance->id);

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $instance, $correction): void {
            $instance->refresh();
            $correction->refresh();

            $this->assertSame(2, AttendanceEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('employee_id', $correction->employee_id)
                ->where('source', AttendanceEvent::SOURCE_CORRECTION)
                ->count());
            $this->assertSame(2, (int) $correction->version);
            $this->assertSame(AttendanceCorrection::STATUS_APPLIED, $correction->status);
            $this->assertSame(2, (int) $instance->version);
            $this->assertSame(ApprovalInstance::STATUS_APPROVED, $instance->status);
            $this->assertSame(1, ApprovalDecision::query()->where('approval_instance_id', $instance->id)->count());
            $this->assertSame(1, OutboxEvent::query()
                ->where('tenant_id', $tenant->id)
                ->where('event_type', 'attendance.correction.applied')
                ->count());
        });
    }

    /**
     * @return array{0: Tenant, 1: User, 2: Membership, 3: Employee, 4: User, 5: Membership, 6: Employee, 7: LeavePolicy, 8: LeaveAccount, 9: LeaveRequest}
     */
    private function leaveFixture(string $tenantName): array
    {
        $tenant = $this->makeTenant($tenantName);
        [$managerUser, $manager, $managerEmployee] = $this->memberWithEmployee($tenant, 'Manager', 'EMP-MGR', 'Manager One');
        [$requesterUser, $requester, $requesterEmployee] = $this->memberWithEmployee($tenant, 'Employee', 'EMP-REQ', 'Requester One');
        $this->makeAssignment($tenant, $requesterEmployee, $managerEmployee);

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);
        $policy = $this->leavePolicy($tenant);
        $account = $this->leaveAccount($tenant, $requesterEmployee, $policy);
        $request = $this->leaveRequest($tenant, $requesterEmployee, $policy, $account, $requester, $requester);

        return [
            $tenant,
            $managerUser,
            $manager,
            $managerEmployee,
            $requesterUser,
            $requester,
            $requesterEmployee,
            $policy,
            $account,
            $request,
        ];
    }

    private function startInstance(Tenant $tenant, LeaveRequest $request, Membership $requester): ApprovalInstance
    {
        return TenantContext::runForTenant(
            $tenant->id,
            static fn (): ApprovalInstance => app(ApprovalEngine::class)->start($request, $requester),
            $requester,
            'Asia/Jakarta',
        );
    }

    private function originalAttendanceEvent(Tenant $tenant, Employee $employee): AttendanceEvent
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee): AttendanceEvent {
            $event = new AttendanceEvent;
            $event->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'client_event_id' => 'seed-original-'.Str::ulid(),
                'external_id' => null,
                'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
                'occurred_at' => '2026-12-10 00:30:00',
                'received_at' => '2026-12-10 00:30:00',
                'work_date' => '2026-12-10',
                'source' => AttendanceEvent::SOURCE_WEB,
                'source_ip' => null,
                'source_user_agent' => null,
                'corrects_event_id' => null,
                'status' => AttendanceEvent::STATUS_RECORDED,
                'created_at' => '2026-12-10 00:30:00',
            ])->save();

            return $event;
        });
    }

    private function attendanceCorrection(
        Tenant $tenant,
        Employee $employee,
        Membership $requester,
        ?AttendanceEvent $original = null,
    ): AttendanceCorrection {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $requester, $original): AttendanceCorrection {
            $correction = new AttendanceCorrection;
            $correction->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'attendance_event_id' => $original?->id,
                'correction_type' => $original instanceof AttendanceEvent
                    ? AttendanceCorrection::TYPE_EDIT
                    : AttendanceCorrection::TYPE_ADD,
                'work_date' => '2026-12-10',
                'old_values' => $original instanceof AttendanceEvent
                    ? ['clock_in' => '2026-12-10T00:30:00Z']
                    : null,
                'new_values' => [
                    'clock_in' => '2026-12-10T01:00:00Z',
                    'clock_out' => '2026-12-10T10:00:00Z',
                ],
                'reason' => 'Lupa melakukan clock in dan clock out.',
                'status' => AttendanceCorrection::STATUS_SUBMITTED,
                'requested_by_membership_id' => $requester->id,
                'approved_by_membership_id' => null,
                'version' => 1,
            ])->save();

            return $correction;
        });
    }

    private function leavePolicy(Tenant $tenant): LeavePolicy
    {
        return TenantContext::runWithoutTenant(function () use ($tenant): LeavePolicy {
            $policy = new LeavePolicy;
            $policy->forceFill([
                'tenant_id' => $tenant->id,
                'code' => 'ANNUAL',
                'name' => 'Cuti Tahunan',
                'balance_type' => LeavePolicy::BALANCE_FIXED,
                'unit' => LeavePolicy::UNIT_DAY,
                'accrual_rule' => null,
                'expiry_rule' => null,
                'allow_negative' => false,
                'allow_half_day' => false,
                'allow_hour' => false,
                'default_grant' => '12.00',
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'version' => 1,
                'archived_at' => null,
            ])->save();

            return $policy;
        });
    }

    private function leaveAccount(Tenant $tenant, Employee $employee, LeavePolicy $policy): LeaveAccount
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $policy): LeaveAccount {
            $account = new LeaveAccount;
            $account->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'leave_policy_id' => $policy->id,
                'period_start' => '2026-01-01',
                'period_end' => '2026-12-31',
                'unit' => LeavePolicy::UNIT_DAY,
                'opening_balance' => '12.00',
                'balance_cache' => '12.00',
            ])->save();

            return $account;
        });
    }

    private function leaveRequest(
        Tenant $tenant,
        Employee $employee,
        LeavePolicy $policy,
        LeaveAccount $account,
        Membership $requester,
        Membership $actor,
    ): LeaveRequest {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $policy, $account, $requester, $actor): LeaveRequest {
            $request = new LeaveRequest;
            $request->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'leave_account_id' => $account->id,
                'leave_policy_id' => $policy->id,
                'leave_policy_version' => 1,
                'requester_membership_id' => $requester->id,
                'requested_by_membership_id' => $actor->id,
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-22',
                'duration_type' => LeaveRequest::DURATION_FULL_DAY,
                'half_day_period' => null,
                'start_time' => null,
                'end_time' => null,
                'quantity' => '3.00',
                'unit' => LeavePolicy::UNIT_DAY,
                'request_type' => LeaveRequest::TYPE_LEAVE,
                'reason' => 'Keperluan keluarga.',
                'status' => LeaveRequest::STATUS_AWAITING,
                'version' => 1,
                'policy_snapshot' => $policy->snapshot(),
                'submitted_at' => now(),
                'decided_at' => null,
                'cancellation_reason' => null,
                'cancelled_at' => null,
                'cancelled_by_membership_id' => null,
            ])->save();

            return $request;
        });
    }
}
