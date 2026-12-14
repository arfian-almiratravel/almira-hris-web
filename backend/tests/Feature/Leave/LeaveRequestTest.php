<?php

namespace Tests\Feature\Leave;

use App\Domain\Leave\LeaveQuantity;
use App\Domain\Leave\LeaveRequestService;
use App\Models\ApprovalInstance;
use App\Models\Employee;
use App\Models\FileObject;
use App\Models\LeaveAccount;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LeaveRequestTest extends LeaveTestCase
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

    public function test_create_draft_computes_quantity_server_side_and_saves_policy_snapshot(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->tenantWithEmployeeAndManager();

        $this->loginAs($user, $membership, $tenant);

        $response = $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-22', [
            'quantity' => '99.00',
        ]));

        $response->assertRedirect();

        $request = LeaveRequest::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->status);
        $this->assertSame('3.00', $request->quantity);
        $this->assertSame(1, $request->version);
        $this->assertSame($employee->id, $request->employee_id);
        $this->assertSame($membership->id, $request->requester_membership_id);
        $this->assertSame(1, $request->policy_snapshot['version']);
    }

    public function test_draft_validation_errors_do_not_create_a_partial_request(): void
    {
        [$tenant, , $user, $membership, $policy] = $this->tenantWithEmployeeAndManager();

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.store'), $this->draftPayload($policy, '', ''))
            ->assertSessionHasErrors(['start_date', 'end_date']);

        $this->assertSame(0, LeaveRequest::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_update_draft_uses_optimistic_version_and_rejects_stale_write(): void
    {
        [$tenant, , $user, $membership, $policy] = $this->tenantWithEmployeeAndManager();
        $request = $this->draftFor($tenant, $membership, $policy);

        $this->loginAs($user, $membership, $tenant);

        $this->patch(route('leave.update', $request), $this->draftPayload($policy, '2026-12-20', '2026-12-23', [
            'expected_version' => 1,
        ]))->assertRedirect();

        $request->refresh();
        $this->assertSame(2, $request->version);
        $this->assertSame('4.00', $request->quantity);

        $this->patch(route('leave.update', $request), $this->draftPayload($policy, '2026-12-20', '2026-12-24', [
            'expected_version' => 1,
        ]))->assertStatus(409);

        $request->refresh();
        $this->assertSame(2, $request->version);
    }

    public function test_submit_without_eligible_approver_is_409_and_leaves_request_as_draft(): void
    {
        $tenant = $this->makeTenant('Tenant T14 No Approver');
        [$employee, $user, $membership] = $this->makeEmployeeMember($tenant, 'EMP-NO-APP', 'No Approver');
        $policy = $this->makePolicy($tenant);
        $this->makeAccount($tenant, $employee, $policy);
        $request = $this->draftFor($tenant, $membership, $policy, $employee);

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertStatus(409);

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->status);
        $this->assertSame(0, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $request->id)->count());
    }

    public function test_submit_rejects_overlap_with_another_active_request(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->tenantWithEmployeeAndManager();
        $account = $this->accountFor($tenant, $employee, $policy);

        $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
            'status' => LeaveRequest::STATUS_APPROVED,
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-23',
            'quantity' => '3.00',
        ]);

        $request = $this->draftFor($tenant, $membership, $policy, $employee, '2026-12-20', '2026-12-22');

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertStatus(409);

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->status);
        $this->assertSame(0, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $request->id)->count());
    }

    public function test_submit_rejects_insufficient_balance(): void
    {
        $tenant = $this->makeTenant('Tenant T14 Insufficient');
        [$employee, $user, $membership] = $this->makeEmployeeMember($tenant, 'EMP-LOW', 'Low Balance');
        $policy = $this->makePolicy($tenant, ['default_grant' => '1.00']);
        $this->makeAccount($tenant, $employee, $policy, ['opening_balance' => '1.00', 'balance_cache' => '1.00']);
        $this->leaveRule($tenant);
        $this->assignManager($tenant, $employee, $this->makeEmployee($tenant, 'EMP-MGR-LOW', 'Manager Low'));
        $this->makeMember($tenant, 'Manager', Employee::withoutGlobalScopes()->where('employee_number', 'EMP-MGR-LOW')->firstOrFail());

        $request = $this->draftFor($tenant, $membership, $policy, $employee, '2026-12-20', '2026-12-22');

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertStatus(409);

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->status);
    }

    public function test_submit_creates_approval_instance_and_outbox_atomically(): void
    {
        [$tenant, $employee, $user, $membership, $policy, $manager] = $this->tenantWithEmployeeAndManager();
        $request = $this->draftFor($tenant, $membership, $policy, $employee);

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertRedirect();

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->status);
        $this->assertNotNull($request->submitted_at);
        $this->assertSame(2, $request->version);

        $instance = ApprovalInstance::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('approvable_type', 'leave_request')
            ->where('approvable_id', $request->id)
            ->firstOrFail();

        $this->assertSame($manager->id, $instance->resolved_approver_membership_id);
        $this->assertSame(1, OutboxEvent::withoutGlobalScopes()->where('event_type', 'leave.request.submitted')->count());
        $this->assertSame(0, DB::table('leave_ledger')->where('leave_request_id', $request->id)->count());

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'actor_membership_id' => $membership->id,
            'action' => 'leave.request.submit',
            'entity_id' => $request->id,
            'outcome' => 'success',
        ]);
    }

    public function test_attachment_upload_is_private_clean_and_limited_to_five_files(): void
    {
        Storage::fake('local');
        [$tenant, , $user, $membership, $policy] = $this->tenantWithEmployeeAndManager();

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.store'), array_merge($this->draftPayload($policy), [
            'attachments' => [$this->fakePdf('surat-dokter.pdf')],
        ]))->assertRedirect();

        $request = LeaveRequest::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $file = FileObject::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('owner_type', 'leave_request')
            ->where('owner_id', $request->id)
            ->firstOrFail();

        $this->assertSame(FileObject::SCAN_CLEAN, $file->scan_status);
        $this->assertSame(FileObject::VISIBILITY_PRIVATE, $file->visibility);
        Storage::disk('local')->assertExists($file->storage_key);

        $show = $this->get(route('leave.show', $request))->assertOk()->getContent();
        $this->assertStringNotContainsString($file->storage_key, $show);

        $tooMany = array_map(fn (int $index): UploadedFile => $this->fakePdf('file-'.$index.'.pdf'), range(1, 6));

        $this->post(route('leave.store'), array_merge($this->draftPayload($policy), [
            'attachments' => $tooMany,
        ]))->assertSessionHasErrors('attachments');
    }

    public function test_submit_idempotency_replays_same_key_and_conflicts_on_different_payload(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->tenantWithEmployeeAndManager();
        $request = $this->draftFor($tenant, $membership, $policy, $employee);
        $key = (string) Str::uuid();

        $this->loginAs($user, $membership, $tenant);

        $payload = ['expected_version' => 1, 'idempotency_key' => $key];
        $this->post(route('leave.submit', $request), $payload)->assertRedirect();

        // Retry with the same key/payload replays the first result instead of
        // creating a second instance or returning 403 for the now-awaiting row.
        $this->post(route('leave.submit', $request), $payload)->assertRedirect();
        $this->assertSame(1, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $request->id)->count());

        $this->post(route('leave.submit', $request), [
            'expected_version' => 2,
            'idempotency_key' => $key,
        ])->assertStatus(409);
    }

    public function test_submit_is_blocked_while_attachment_scan_is_pending(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->tenantWithEmployeeAndManager();
        $request = $this->draftFor($tenant, $membership, $policy, $employee);
        $this->makeAttachment($tenant, $request, 'pending');

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertStatus(409);

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->status);
    }

    public function test_submit_is_blocked_when_attachment_scan_rejected(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->tenantWithEmployeeAndManager();
        $request = $this->draftFor($tenant, $membership, $policy, $employee);
        $this->makeAttachment($tenant, $request, 'rejected');

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertStatus(409);

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->refresh()->status);
    }

    public function test_hr_can_draft_on_behalf_of_unlinked_employee_but_submit_requires_membership(): void
    {
        $tenant = $this->makeTenant('Tenant T14 Unlinked');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $employee = $this->makeEmployee($tenant, 'EMP-UNLINKED', 'Unlinked Employee');
        $policy = $this->makePolicy($tenant);

        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'employee_id' => $employee->id,
        ]))->assertRedirect();

        $request = LeaveRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->firstOrFail();

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->status);
        $this->assertSame($hrMembership->id, $request->requester_membership_id);
        $this->assertSame($hrMembership->id, $request->requested_by_membership_id);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertStatus(409);

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->refresh()->status);
    }

    public function test_policy_version_snapshot_is_not_rewritten_by_a_new_version(): void
    {
        [$tenant, $employee, , $membership, $policy] = $this->tenantWithEmployeeAndManager();
        $request = $this->draftFor($tenant, $membership, $policy, $employee);

        $this->makePolicy($tenant, [
            'version' => 2,
            'name' => 'Cuti Tahunan Baru',
            'effective_from' => '2026-06-01',
        ]);

        $request->refresh();
        $this->assertSame(1, $request->policy_snapshot['version']);
        $this->assertSame('Cuti Tahunan', $request->policy_snapshot['name']);
        $this->assertSame($policy->id, $request->leave_policy_id);
    }

    public function test_service_level_submit_is_idempotent_even_after_status_changes(): void
    {
        [$tenant, $employee, , $membership, $policy] = $this->tenantWithEmployeeAndManager();
        $request = $this->draftFor($tenant, $membership, $policy, $employee);
        $key = (string) Str::uuid();

        TenantContext::runForTenant($tenant->id, function () use ($request, $key, $membership): void {
            $service = app(LeaveRequestService::class);
            $first = $service->submit($request, ['expected_version' => 1, 'idempotency_key' => $key], $membership);
            $second = $service->submit($request->fresh(), ['expected_version' => 1, 'idempotency_key' => $key], $membership);

            $this->assertSame($first->id, $second->id);
        }, $membership, 'Asia/Jakarta');

        $this->assertSame(1, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $request->id)->count());
    }

    /**
     * @return array{0: Tenant, 1: Employee, 2: User, 3: Membership, 4: LeavePolicy, 5: Membership}
     */
    private function tenantWithEmployeeAndManager(): array
    {
        $tenant = $this->makeTenant('Tenant T14 Requests');
        [$employee, $user, $membership] = $this->makeEmployeeMember($tenant, 'EMP-REQ', 'Request Employee');
        [$managerEmployee] = $this->makeEmployeeMember($tenant, 'EMP-MGR', 'Manager Request', 'Manager');
        $managerMembership = Membership::query()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $managerEmployee->id)
            ->firstOrFail();

        $this->assignManager($tenant, $employee, $managerEmployee);
        $this->leaveRule($tenant);
        $policy = $this->makePolicy($tenant);
        $this->makeAccount($tenant, $employee, $policy);

        return [$tenant, $employee, $user, $membership, $policy, $managerMembership];
    }

    private function draftFor(
        Tenant $tenant,
        Membership $membership,
        LeavePolicy $policy,
        ?Employee $employee = null,
        string $start = '2026-12-20',
        string $end = '2026-12-22',
    ): LeaveRequest {
        $employee ??= Employee::withoutGlobalScopes()->whereKey($membership->employee_id)->firstOrFail();
        $account = LeaveAccount::withoutGlobalScopes()
            ->where('employee_id', $employee->id)
            ->where('leave_policy_id', $policy->id)
            ->first()
            ?? $this->makeAccount($tenant, $employee, $policy);

        return $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
            'start_date' => $start,
            'end_date' => $end,
            'quantity' => LeaveQuantity::fromMinor(
                LeaveQuantity::compute(LeaveRequest::DURATION_FULL_DAY, $start, $end),
            ),
        ]);
    }
}
