<?php

namespace Tests\Feature\Leave;

use App\Models\ApprovalInstance;
use App\Models\ApprovalRule;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\FileObject;
use App\Models\LeaveAccount;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

class LeaveAuthorizationTest extends LeaveTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_auditor_cannot_open_leave_list(): void
    {
        $tenant = $this->makeTenant('Tenant T14 Auditor');
        [$user, $membership] = $this->makeMember($tenant, 'Auditor');

        $this->loginAs($user, $membership, $tenant);

        $this->get(route('leave.index'))->assertStatus(403);
    }

    public function test_employee_list_scope_is_mine_only_and_scope_all_is_forbidden(): void
    {
        [$tenant, $employeeA, $userA, $membershipA, $policy, $accountA] = $this->fixture();
        [$employeeB, , $membershipB] = $this->makeEmployeeMember($tenant, 'EMP-B', 'Karyawan B');
        $accountB = $this->makeAccount($tenant, $employeeB, $policy);

        $this->makeRequest($tenant, $employeeA, $policy, $accountA, $membershipA, $membershipA, [
            'reason' => 'Keperluan A.',
        ]);
        $this->makeRequest($tenant, $employeeB, $policy, $accountB, $membershipB, $membershipB, [
            'reason' => 'Rahasia B.',
        ]);

        $this->loginAs($userA, $membershipA, $tenant);

        $this->get(route('leave.index'))
            ->assertOk()
            ->assertDontSee('Keperluan A.', false)
            ->assertDontSee('Rahasia B.', false)
            ->assertDontSee('Karyawan B', false);

        $this->get(route('leave.index', ['scope' => 'all']))->assertStatus(403);
    }

    public function test_employee_cannot_view_other_employee_request_and_cross_tenant_is_404(): void
    {
        [$tenant, , $userA, $membershipA, $policy] = $this->fixture();
        [$employeeB, , $membershipB] = $this->makeEmployeeMember($tenant, 'EMP-B', 'Karyawan B');
        $accountB = $this->makeAccount($tenant, $employeeB, $policy);
        $requestB = $this->makeRequest($tenant, $employeeB, $policy, $accountB, $membershipB, $membershipB);

        [$otherTenant, $foreignRequest] = $this->foreignRequest();

        $this->loginAs($userA, $membershipA, $tenant);

        $this->get(route('leave.show', $requestB))->assertStatus(403);
        $this->get(route('leave.show', $foreignRequest))->assertNotFound();

        $this->assertNotSame($tenant->id, $otherTenant->id);
    }

    public function test_manager_can_view_direct_report_and_team_list_but_not_unrelated_employee_reason(): void
    {
        [$tenant, $employeeA, , , $policy] = $this->fixture();
        [$managerEmployee, $managerUser, $managerMembership] = $this->makeEmployeeMember($tenant, 'EMP-MGR', 'Manager View', 'Manager');
        $this->assignManager($tenant, $employeeA, $managerEmployee);

        [$employeeC, $userC, $membershipC] = $this->makeEmployeeMember($tenant, 'EMP-C', 'Karyawan C');
        $accountC = $this->makeAccount($tenant, $employeeC, $policy);
        $requestC = $this->makeRequest($tenant, $employeeC, $policy, $accountC, $membershipC, $membershipC, [
            'reason' => 'Rahasia tidak terkait.',
        ]);

        $accountA = $this->accountFor($tenant, $employeeA, $policy);
        $employeeAMembership = $this->membershipFor($tenant, $employeeA);
        $requestA = $this->makeRequest($tenant, $employeeA, $policy, $accountA, $employeeAMembership, $employeeAMembership, [
            'reason' => 'Keperluan tim.',
        ]);

        // A direct report's draft reason is hidden until the manager is the
        // resolved approver for that specific request.
        $this->leaveRule($tenant);
        $rule = ApprovalRule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('feature', 'leave')
            ->firstOrFail();

        $awaiting = $this->makeRequest($tenant, $employeeA, $policy, $accountA, $employeeAMembership, $employeeAMembership, [
            'status' => LeaveRequest::STATUS_AWAITING,
            'reason' => 'Keperluan approval tim.',
            'submitted_at' => now(),
        ]);

        TenantContext::runWithoutTenant(function () use ($tenant, $awaiting, $managerMembership, $rule): void {
            $instance = new ApprovalInstance;
            $instance->forceFill([
                'tenant_id' => $tenant->id,
                'approvable_type' => 'leave_request',
                'approvable_id' => $awaiting->id,
                'approval_rule_id' => $rule->id,
                'approval_rule_version' => 1,
                'step_sequence' => 1,
                'resolved_approver_membership_id' => $managerMembership->id,
                'resolved_from' => 'manager',
                'status' => ApprovalInstance::STATUS_PENDING,
                'version' => 1,
            ])->save();
        });

        $this->loginAs($managerUser, $managerMembership, $tenant);

        $this->get(route('leave.show', $requestA))->assertOk()->assertDontSee('Keperluan tim.', false);
        $this->get(route('leave.show', $awaiting))->assertOk()->assertSee('Keperluan approval tim.', false);
        $this->get(route('leave.show', $requestC))->assertStatus(403);

        $html = $this->get(route('leave.index', ['scope' => 'team']))->assertOk()->getContent();
        $this->assertStringContainsString('Karyawan A', $html);
        $this->assertStringNotContainsString('Karyawan C', $html);
        $this->assertStringNotContainsString('Rahasia tidak terkait.', $html);
        $this->assertStringNotContainsString('Keperluan tim.', $html);

        // Manager can still create only for self, never for a direct report.
        $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'employee_id' => $employeeA->id,
        ]))->assertStatus(403);

        // Only the fixture draft exists; the forbidden on-behalf POST created none.
        $this->assertSame(1, LeaveRequest::withoutGlobalScopes()->where('employee_id', $employeeA->id)->where('status', LeaveRequest::STATUS_DRAFT)->count());

        $this->assertNotSame($userC->id, $managerUser->id);
    }

    public function test_employee_cannot_create_for_another_employee_but_hr_can_create_on_behalf_with_audit(): void
    {
        [$tenant, $employeeA, $userA, $membershipA, $policy] = $this->fixture();
        [$employeeB, , $membershipB] = $this->makeEmployeeMember($tenant, 'EMP-B', 'Karyawan B');
        $this->makeAccount($tenant, $employeeB, $policy);

        $this->loginAs($userA, $membershipA, $tenant);
        $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'employee_id' => $employeeB->id,
        ]))->assertStatus(403);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'employee_id' => $employeeB->id,
        ]))->assertRedirect();

        $created = LeaveRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employeeB->id)
            ->firstOrFail();

        $this->assertSame($membershipB->id, $created->requester_membership_id);
        $this->assertSame($hrMembership->id, $created->requested_by_membership_id);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'actor_membership_id' => $hrMembership->id,
            'action' => 'leave.request.create',
            'entity_id' => $created->id,
        ]);

        $this->assertNotSame($employeeA->id, $created->employee_id);
    }

    public function test_hr_cross_tenant_on_behalf_is_not_found(): void
    {
        [$tenant, , , , $policy] = $this->fixture();
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $foreignTenant = $this->makeTenant('Tenant T14 Foreign HR');
        [$foreignEmployee] = $this->makeEmployeeMember($foreignTenant, 'EMP-FH', 'Foreign HR Employee');

        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'employee_id' => $foreignEmployee->id,
        ]))->assertNotFound();

        $this->assertSame(0, LeaveRequest::withoutGlobalScopes()->where('employee_id', $foreignEmployee->id)->count());
        $this->assertNotSame($tenant->id, $foreignTenant->id);
    }

    public function test_attachment_download_requires_clean_scan_and_request_scope(): void
    {
        [$tenant, $employeeA, $userA, $membershipA, $policy] = $this->fixture();
        [$managerEmployee, $managerUser, $managerMembership] = $this->makeEmployeeMember($tenant, 'EMP-MGR', 'Manager File', 'Manager');
        $this->assignManager($tenant, $employeeA, $managerEmployee);

        $account = $this->accountFor($tenant, $employeeA, $policy);
        $request = $this->makeRequest($tenant, $employeeA, $policy, $account, $membershipA, $membershipA);
        $file = $this->makeAttachment($tenant, $request, 'clean', 'surat-clean.pdf');

        [$otherEmployee, $otherUser, $otherMembership] = $this->makeEmployeeMember($tenant, 'EMP-OTHER', 'Other Employee');
        $otherAccount = $this->makeAccount($tenant, $otherEmployee, $policy);
        $otherRequest = $this->makeRequest($tenant, $otherEmployee, $policy, $otherAccount, $otherMembership, $otherMembership);
        $otherFile = $this->makeAttachment($tenant, $otherRequest, 'clean', 'other.pdf');

        $pendingFile = $this->makeAttachment($tenant, $request, 'pending', 'pending.pdf');
        $expiredFile = $this->makeAttachment($tenant, $request, 'clean', 'expired.pdf');

        TenantContext::runWithoutTenant(function () use ($expiredFile): void {
            FileObject::withoutGlobalScopes()
                ->whereKey($expiredFile->id)
                ->update(['expires_at' => now()->subDay()]);
        });

        $this->loginAs($managerUser, $managerMembership, $tenant);

        $this->get(route('leave.attachments.download', [$request, $file]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->get(route('leave.attachments.download', [$request, $expiredFile]))->assertStatus(403);
        $this->get(route('leave.attachments.download', [$request, $pendingFile]))->assertStatus(403);
        $this->get(route('leave.attachments.download', [$otherRequest, $otherFile]))->assertStatus(403);

        // Revoking the reporting line removes the manager's download right.
        TenantContext::runWithoutTenant(function () use ($tenant, $employeeA, $managerEmployee): void {
            EmploymentAssignment::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('employee_id', $employeeA->id)
                ->where('manager_employee_id', $managerEmployee->id)
                ->update(['effective_to' => '2026-12-12']);
        });

        $this->get(route('leave.attachments.download', [$request, $file]))->assertStatus(403);

        $this->loginAs($userA, $membershipA, $tenant);
        $this->get(route('leave.attachments.download', [$otherRequest, $otherFile]))->assertStatus(403);

        $show = $this->get(route('leave.show', $request))->assertOk()->getContent();
        $this->assertStringNotContainsString('storage_key', $show);
        $this->assertStringNotContainsString('files/t14', $show);

        $foreign = $this->foreignFile();
        $this->get(route('leave.attachments.download', [$foreign['request'], $foreign['file']]))->assertNotFound();

        $this->assertNotSame($otherUser->id, $userA->id);
    }

    public function test_list_and_detail_do_not_expose_payroll_or_sensitive_fields(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->fixture();
        $account = $this->accountFor($tenant, $employee, $policy);
        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership);

        $this->loginAs($user, $membership, $tenant);

        foreach ([route('leave.index'), route('leave.show', $request)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('salary', $html);
            $this->assertStringNotContainsString('payroll', $html);
            $this->assertStringNotContainsString('encashment', $html);
            $this->assertStringNotContainsString('NIK', $html);
        }

        $this->assertSame('3.00', $request->quantity);
    }

    private function membershipFor(Tenant $tenant, Employee $employee): Membership
    {
        return Membership::query()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->firstOrFail();
    }

    /**
     * @return array{0: Tenant, 1: Employee, 2: User, 3: Membership, 4: LeavePolicy, 5: LeaveAccount}
     */
    private function fixture(): array
    {
        $tenant = $this->makeTenant('Tenant T14 Auth');
        [$employee, $user, $membership] = $this->makeEmployeeMember($tenant, 'EMP-A', 'Karyawan A');
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);

        return [$tenant, $employee, $user, $membership, $policy, $account];
    }

    /**
     * @return array{0: Tenant, 1: LeaveRequest}
     */
    private function foreignRequest(): array
    {
        $tenant = $this->makeTenant('Tenant T14 Foreign');
        [$employee, , $membership] = $this->makeEmployeeMember($tenant, 'EMP-F', 'Foreign Employee');
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);
        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership);

        return [$tenant, $request];
    }

    /**
     * @return array{request: LeaveRequest, file: FileObject}
     */
    private function foreignFile(): array
    {
        [$tenant, $request] = $this->foreignRequest();
        $file = $this->makeAttachment($tenant, $request, 'clean', 'foreign.pdf');

        return ['request' => $request, 'file' => $file];
    }
}
