<?php

namespace Tests\Integration\Leave;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalRequestContext;
use App\Domain\Leave\Exceptions\LeaveBalanceAtApprovalException;
use App\Domain\Leave\Exceptions\LeaveConflictException;
use App\Domain\Leave\LeaveLedgerService;
use App\Domain\Leave\LeaveRequestService;
use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;
use App\Models\ApprovalRule;
use App\Models\Employee;
use App\Models\LeaveAccount;
use App\Models\LeaveLedger;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

class LeaveConcurrencyMySqlTest extends LeaveMySqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

        config(['database.connections.mysql_race' => config('database.connections.mysql')]);
        DB::purge('mysql_race');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_duplicate_ledger_event_key_is_one_row_and_database_unique(): void
    {
        [$tenant, , , , $policy, $account, $membership] = $this->fixture();

        $ids = TenantContext::runForTenant($tenant->id, function () use ($account): array {
            return DB::transaction(function () use ($account): array {
                $service = app(LeaveLedgerService::class);

                return [
                    $service->record($account, null, 'leave.approval:dup', -300, LeaveLedger::SOURCE_APPROVAL)->id,
                    $service->record($account, null, 'leave.approval:dup', -300, LeaveLedger::SOURCE_APPROVAL)->id,
                ];
            });
        }, $membership, 'Asia/Jakarta');

        $this->assertSame($ids[0], $ids[1]);
        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('event_key', 'leave.approval:dup')->count());

        $this->expectException(QueryException::class);

        TenantContext::runForTenant($tenant->id, function () use ($account): void {
            DB::table('leave_ledger')->insert([
                'id' => (string) Str::ulid(),
                'tenant_id' => $account->tenant_id,
                'leave_account_id' => $account->id,
                'leave_request_id' => null,
                'event_key' => 'leave.approval:dup',
                'delta' => '-1.00',
                'balance_after' => '11.00',
                'source_type' => LeaveLedger::SOURCE_APPROVAL,
                'created_by_membership_id' => null,
                'created_at' => now(),
            ]);
        }, $membership, 'Asia/Jakarta');
    }

    public function test_approval_engine_replay_keeps_one_ledger_and_one_decision(): void
    {
        [$tenant, $employee, $user, $membership, $policy, $account, $managerMembership] = $this->fixture();
        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'status' => LeaveRequest::STATUS_AWAITING,
            'submitted_at' => now(),
        ]);
        $instance = $this->instanceFor($tenant, $request, $managerMembership);

        $key = (string) Str::uuid();

        TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership, $key): void {
            $engine = app(ApprovalEngine::class);
            $engine->decide($instance, $managerMembership, 'approved', 1, $key, null, new ApprovalRequestContext);
            $engine->decide($instance, $managerMembership, 'approved', 1, $key, null, new ApprovalRequestContext);
        }, $managerMembership, 'Asia/Jakarta');

        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count());
        $this->assertSame(1, ApprovalDecision::withoutGlobalScopes()->where('approval_instance_id', $instance->id)->count());
        $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->fresh()->status);
        $account = LeaveAccount::withoutGlobalScopes()->whereKey($request->leave_account_id)->firstOrFail();
        $this->assertSame('9.00', $account->balance_cache);

        $this->assertNotSame($user->id, $managerMembership->user_id);
    }

    public function test_concurrent_approval_loser_times_out_and_balance_is_not_corrupted(): void
    {
        [$tenant, $employee, , $membership, $policy, $account, $managerMembership] = $this->fixture();
        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'status' => LeaveRequest::STATUS_AWAITING,
            'submitted_at' => now(),
        ]);
        $instance = $this->instanceFor($tenant, $request, $managerMembership);

        $race = DB::connection('mysql_race');
        $race->beginTransaction();
        $race->table('approval_instances')->where('id', $instance->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership): void {
                app(ApprovalEngine::class)->decide(
                    $instance,
                    $managerMembership,
                    'approved',
                    1,
                    (string) Str::uuid(),
                    null,
                    new ApprovalRequestContext,
                );
            }, $managerMembership, 'Asia/Jakarta');

            $this->fail('Expected the approval instance row lock to time out.');
        } catch (QueryException) {
            // Losing writer: the transaction rolled back, no ledger/decision.
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame(0, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count());
        $this->assertSame(0, ApprovalDecision::withoutGlobalScopes()->where('approval_instance_id', $instance->id)->count());
        $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->fresh()->status);

        // Winner (serialized after the lock is released) posts exactly once.
        TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership): void {
            app(ApprovalEngine::class)->decide(
                $instance,
                $managerMembership,
                'approved',
                1,
                (string) Str::uuid(),
                null,
                new ApprovalRequestContext,
            );
        }, $managerMembership, 'Asia/Jakarta');

        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count());
        $account = LeaveAccount::withoutGlobalScopes()->whereKey($request->leave_account_id)->firstOrFail();
        $this->assertSame('9.00', $account->balance_cache);
    }

    public function test_concurrent_cancel_writes_one_reversal(): void
    {
        [$tenant, $employee, , $membership, $policy, $account, $managerMembership] = $this->fixture();
        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'status' => LeaveRequest::STATUS_APPROVED,
            'version' => 2,
            'submitted_at' => now(),
            'decided_at' => now(),
        ]);

        TenantContext::runForTenant($tenant->id, function () use ($account, $request): void {
            DB::transaction(function () use ($account, $request): void {
                app(LeaveLedgerService::class)->record(
                    $account,
                    $request,
                    'leave.approval:'.$request->id,
                    -300,
                    LeaveLedger::SOURCE_APPROVAL,
                );
            });
        }, $membership, 'Asia/Jakarta');

        $hrMembership = $this->makeMember($tenant, 'HR');
        $hrUser = $hrMembership->user;

        $race = DB::connection('mysql_race');
        $race->beginTransaction();
        $race->table('leave_requests')->where('id', $request->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            TenantContext::runForTenant($tenant->id, function () use ($request, $hrMembership): void {
                app(LeaveRequestService::class)->cancel(
                    $request,
                    ['reason' => 'Batal race.', 'expected_version' => 2, 'idempotency_key' => (string) Str::uuid()],
                    $hrMembership,
                );
            }, $hrMembership, 'Asia/Jakarta');

            $this->fail('Expected the leave request row lock to time out.');
        } catch (QueryException) {
            // Losing writer.
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame(0, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)
            ->where('source_type', LeaveLedger::SOURCE_REVERSAL)->count());
        $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->fresh()->status);

        TenantContext::runForTenant($tenant->id, function () use ($request, $hrMembership): void {
            app(LeaveRequestService::class)->cancel(
                $request,
                ['reason' => 'Batal final.', 'expected_version' => 2, 'idempotency_key' => (string) Str::uuid()],
                $hrMembership,
            );
        }, $hrMembership, 'Asia/Jakarta');

        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)
            ->where('source_type', LeaveLedger::SOURCE_REVERSAL)->count());
        $this->assertSame(LeaveRequest::STATUS_REVERSED, $request->fresh()->status);

        $this->assertNotSame($hrUser->id, $managerMembership->user_id);
    }

    public function test_concurrent_submit_serializes_and_creates_one_instance(): void
    {
        [$tenant, $employee, , $membership, $policy, $account, $managerMembership] = $this->fixture();
        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership);

        $race = DB::connection('mysql_race');
        $race->beginTransaction();
        $race->table('leave_requests')->where('id', $request->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            TenantContext::runForTenant($tenant->id, function () use ($request, $membership): void {
                app(LeaveRequestService::class)->submit(
                    $request,
                    ['expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                    $membership,
                );
            }, $membership, 'Asia/Jakarta');

            $this->fail('Expected the leave request row lock to time out.');
        } catch (QueryException) {
            // Losing writer; idempotency row rolled back too.
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame(0, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $request->id)->count());
        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->fresh()->status);

        TenantContext::runForTenant($tenant->id, function () use ($request, $membership): void {
            app(LeaveRequestService::class)->submit(
                $request,
                ['expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                $membership,
            );
        }, $membership, 'Asia/Jakarta');

        $this->assertSame(1, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $request->id)->count());
        $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->fresh()->status);

        $this->assertNotSame($managerMembership->id, $membership->id);
    }

    /**
     * @return array{0: Tenant, 1: Employee, 2: User, 3: Membership, 4: LeavePolicy, 5: LeaveAccount, 6: Membership}
     */
    public function test_final_approval_rechecks_balance_under_lock_and_writes_nothing_when_negative(): void
    {
        [$tenant, $employee, , $membership, $policy, $account, $managerMembership] = $this->fixture();
        $account->forceFill(['opening_balance' => '1.00', 'balance_cache' => '1.00'])->save();

        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'status' => LeaveRequest::STATUS_AWAITING,
            'submitted_at' => now(),
        ]);
        $instance = $this->instanceFor($tenant, $request, $managerMembership);

        try {
            TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership): void {
                app(ApprovalEngine::class)->decide(
                    $instance,
                    $managerMembership,
                    'approved',
                    1,
                    (string) Str::uuid(),
                    null,
                    new ApprovalRequestContext,
                );
            }, $managerMembership, 'Asia/Jakarta');

            $this->fail('Expected the final balance recheck to reject the approval.');
        } catch (LeaveBalanceAtApprovalException) {
            // Expected: no ledger, decision, or subject approval.
        }

        $this->assertSame(0, LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count());
        $this->assertSame(0, ApprovalDecision::withoutGlobalScopes()->where('approval_instance_id', $instance->id)->count());
        $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->fresh()->status);

        $account->refresh();
        $this->assertSame('1.00', $account->balance_cache);
    }

    public function test_concurrent_overlapping_requests_serialize_per_employee_one_success_one_409(): void
    {
        [$tenant, $employee, , $membership, $policy, $account] = $this->fixture();

        $first = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'quantity' => '3.00',
        ]);
        $second = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-23',
            'quantity' => '3.00',
        ]);

        // Simulate an in-flight submit for the same employee: the employee row
        // lock is the serialization point for overlap + balance checks.
        $race = DB::connection('mysql_race');
        $race->beginTransaction();
        $race->table('employees')->where('id', $employee->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            TenantContext::runForTenant($tenant->id, function () use ($second, $membership): void {
                app(LeaveRequestService::class)->submit(
                    $second,
                    ['expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                    $membership,
                );
            }, $membership, 'Asia/Jakarta');

            $this->fail('Expected the employee row lock to serialize the submit.');
        } catch (QueryException) {
            // Losing writer waited on the employee lock.
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        TenantContext::runForTenant($tenant->id, function () use ($first, $membership): void {
            app(LeaveRequestService::class)->submit(
                $first,
                ['expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                $membership,
            );
        }, $membership, 'Asia/Jakarta');

        $this->assertSame(1, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $first->id)->count());
        $this->assertSame(LeaveRequest::STATUS_AWAITING, $first->fresh()->status);

        $this->expectException(LeaveConflictException::class);

        TenantContext::runForTenant($tenant->id, function () use ($second, $membership): void {
            app(LeaveRequestService::class)->submit(
                $second,
                ['expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                $membership,
            );
        }, $membership, 'Asia/Jakarta');
    }

    public function test_combined_balance_overdraw_is_rejected_after_serialized_submit(): void
    {
        [$tenant, $employee, , $membership, $policy, $account] = $this->fixture();
        $account->forceFill(['opening_balance' => '3.00', 'balance_cache' => '3.00'])->save();

        // Non-overlapping requests so only the combined balance can reject the
        // second one; the employee/account lock still serializes both checks.
        $first = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'quantity' => '2.00',
        ]);
        $second = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'start_date' => '2026-12-26',
            'end_date' => '2026-12-27',
            'quantity' => '2.00',
        ]);

        TenantContext::runForTenant($tenant->id, function () use ($first, $membership): void {
            app(LeaveRequestService::class)->submit(
                $first,
                ['expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                $membership,
            );
        }, $membership, 'Asia/Jakarta');

        $this->expectException(LeaveConflictException::class);

        TenantContext::runForTenant($tenant->id, function () use ($second, $membership): void {
            app(LeaveRequestService::class)->submit(
                $second,
                ['expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                $membership,
            );
        }, $membership, 'Asia/Jakarta');
    }

    public function test_cancel_locks_instance_before_request_against_approval_path(): void
    {
        [$tenant, $employee, , $membership, $policy, $account, $managerMembership] = $this->fixture();
        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, [
            'status' => LeaveRequest::STATUS_AWAITING,
            'submitted_at' => now(),
        ]);
        $instance = $this->instanceFor($tenant, $request, $managerMembership);

        $race = DB::connection('mysql_race');
        $race->beginTransaction();
        $race->table('approval_instances')->where('id', $instance->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            TenantContext::runForTenant($tenant->id, function () use ($request, $managerMembership): void {
                app(LeaveRequestService::class)->cancel(
                    $request,
                    ['reason' => 'Batal bersamaan.', 'expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                    $managerMembership,
                );
            }, $managerMembership, 'Asia/Jakarta');

            $this->fail('Expected cancel to wait on the approval instance lock first.');
        } catch (QueryException) {
            // Cancel uses instance -> request ordering, matching T12 decide.
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->fresh()->status);

        TenantContext::runForTenant($tenant->id, function () use ($request, $managerMembership): void {
            app(LeaveRequestService::class)->cancel(
                $request,
                ['reason' => 'Batal setelah lock lepas.', 'expected_version' => 1, 'idempotency_key' => (string) Str::uuid()],
                $managerMembership,
            );
        }, $managerMembership, 'Asia/Jakarta');

        $this->assertSame(LeaveRequest::STATUS_CANCELLED, $request->fresh()->status);
    }

    private function fixture(): array
    {
        $tenant = $this->makeTenant('Tenant T14 MySQL');
        $employee = $this->makeEmployee($tenant, 'EMP-MYSQL-LEAVE', 'MySQL Leave Employee');
        $membership = $this->makeMember($tenant, 'Employee', $employee);
        $managerEmployee = $this->makeEmployee($tenant, 'EMP-MYSQL-LEAVE-MGR', 'MySQL Leave Manager');
        $managerMembership = $this->makeMember($tenant, 'Manager', $managerEmployee);
        $this->assignManager($tenant, $employee, $managerEmployee);
        $this->leaveRule($tenant);
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);
        $user = $membership->user;

        return [$tenant, $employee, $user, $membership, $policy, $account, $managerMembership];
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
