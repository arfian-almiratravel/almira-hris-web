<?php

namespace Tests\Integration\Approval;

use App\Domain\Approval\ApprovalDecisionResult;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalPresenter;
use App\Domain\Approval\ApprovalRequestContext;
use App\Domain\Approval\Exceptions\AlreadyDecidedException;
use App\Domain\Approval\Exceptions\ApprovalNotFoundException;
use App\Domain\Approval\SubjectHandlerRegistry;
use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;
use App\Models\ApprovalRule;
use App\Models\ApprovalStep;
use App\Models\Employee;
use App\Models\IdempotencyRecord;
use App\Models\Membership;
use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Feature\Approval\Support\FakeSubjectHandler;
use Tests\Integration\Audit\AuditMySqlTestCase;

/**
 * T12 engine concurrency/transaction guarantees on real MySQL/InnoDB.
 *
 * Run against `almira_test` only. Uses DatabaseMigrations so transaction
 * commit/rollback and row locks are real.
 */
class ApprovalConcurrencyMySqlTest extends AuditMySqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        Queue::fake();
        SubjectHandlerRegistry::flush();
        FakeSubjectHandler::reset();

        config(['database.connections.mysql_race' => config('database.connections.mysql')]);
        DB::purge('mysql_race');
    }

    protected function tearDown(): void
    {
        SubjectHandlerRegistry::flush();
        FakeSubjectHandler::reset();

        parent::tearDown();
    }

    public function test_two_competing_decisions_produce_one_success_and_one_conflict(): void
    {
        [$tenant, $manager, $requester, $instance] = $this->fixture('Tenant T12 Race');

        $race = DB::connection('mysql_race');
        $race->beginTransaction();
        $race->table('approval_instances')->where('id', $instance->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        $timedOut = false;

        try {
            $this->decide($tenant, $instance, $manager, 'key-race-1');
        } catch (QueryException) {
            $timedOut = true;
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertTrue($timedOut);
        $this->assertSame(0, $this->rowCount(ApprovalDecision::class));
        $this->assertSame(0, $this->rowCount(OutboxEvent::class));

        $first = $this->decide($tenant, $instance, $manager, 'key-race-2');
        $this->assertFalse($first->replayed);
        $this->assertSame(ApprovalInstance::STATUS_APPROVED, $first->instance->status);
        $this->assertSame(1, $this->rowCount(ApprovalDecision::class));
        $this->assertSame(1, $this->rowCount(OutboxEvent::class));

        $this->expectException(AlreadyDecidedException::class);
        $this->decide($tenant, $instance, $manager, 'key-race-3');
    }

    public function test_same_key_is_a_replay_without_duplicate_effects(): void
    {
        [$tenant, $manager, $requester, $instance] = $this->fixture('Tenant T12 Replay');

        $first = $this->decide($tenant, $instance, $manager, 'key-replay-1');
        $this->assertFalse($first->replayed);

        $replay = $this->decide($tenant, $instance, $manager, 'key-replay-1');

        $this->assertTrue($replay->replayed);
        $this->assertSame(1, $this->rowCount(ApprovalDecision::class));
        $this->assertSame(1, $this->rowCount(OutboxEvent::class));
        $this->assertSame(1, $this->rowCount(IdempotencyRecord::class));
    }

    public function test_failed_subject_effect_rolls_back_decision_outbox_and_idempotency(): void
    {
        [$tenant, $manager, $requester, $instance] = $this->fixture('Tenant T12 Rollback');

        FakeSubjectHandler::put('leave_request', $instance->approvable_id, [
            'tenant_id' => $tenant->id,
            'requester_membership_id' => $requester->id,
            'status' => 'awaiting_approval',
            'employee_name' => 'Synthetic Employee',
            'employee_number' => 'EMP-001',
            'throw_on_apply' => true,
        ]);

        try {
            $this->decide($tenant, $instance, $manager, 'key-rollback');
            $this->fail('The fake subject handler should throw.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, $this->rowCount(ApprovalDecision::class));
        $this->assertSame(0, $this->rowCount(OutboxEvent::class));
        $this->assertSame(0, $this->rowCount(IdempotencyRecord::class));

        $status = TenantContext::runForTenant(
            $tenant->id,
            static fn (): array => [
                'status' => (string) $instance->refresh()->status,
                'version' => (int) $instance->version,
            ],
        );

        $this->assertSame(ApprovalInstance::STATUS_PENDING, $status['status']);
        $this->assertSame(1, $status['version']);
        $this->assertSame('awaiting_approval', FakeSubjectHandler::statusOf('leave_request', $instance->approvable_id));
    }

    public function test_only_one_decision_row_can_exist_per_instance(): void
    {
        [$tenant, $manager, $requester, $instance] = $this->fixture('Tenant T12 Unique');

        $this->decide($tenant, $instance, $manager, 'key-unique-1');

        $this->expectException(QueryException::class);

        TenantContext::runForTenant($tenant->id, static function () use ($tenant, $manager, $instance): void {
            $row = new ApprovalDecision;
            $row->forceFill([
                'tenant_id' => $tenant->id,
                'approval_instance_id' => $instance->id,
                'approver_membership_id' => $manager->id,
                'decision' => 'approved',
                'decided_at' => now(),
                'version' => 2,
            ])->save();
        });
    }

    public function test_engine_is_tenant_scoped_for_instances_and_decisions(): void
    {
        [$alpha, $alphaManager, $alphaRequester, $alphaInstance] = $this->fixture('Tenant Alpha T12 Iso');
        [$beta, $betaManager, $betaRequester, $betaInstance] = $this->fixture('Tenant Beta T12 Iso');

        $this->assertSame(1, TenantContext::runForTenant(
            $alpha->id,
            static fn (): int => ApprovalInstance::query()->count(),
        ));

        $this->assertSame(0, TenantContext::runForTenant(
            $alpha->id,
            static fn (): int => ApprovalInstance::query()->whereKey($betaInstance->id)->count(),
        ));

        $this->expectException(ApprovalNotFoundException::class);

        $this->decide($alpha, $betaInstance, $alphaManager, 'key-iso-1');
    }

    public function test_assigned_list_query_runs_on_mysql_with_delegation_scope(): void
    {
        [$tenant, $manager, $requester, $instance] = $this->fixture('Tenant T12 List MySQL');

        $data = TenantContext::runForTenant($tenant->id, function () use ($manager): array {
            $request = Request::create('/approvals', 'GET');

            return app(ApprovalPresenter::class)->index($request, $manager, [
                'status' => 'all',
                'feature' => 'all',
                'per_page' => 25,
            ]);
        });

        $this->assertSame(1, $data['table']['pagination']['total']);
        $this->assertSame($instance->id, $data['table']['rows'][0]['id']);
    }

    /**
     * @return array{0: Tenant, 1: Membership, 2: Membership, 3: ApprovalInstance}
     */
    private function fixture(string $tenantName): array
    {
        return TenantContext::runWithoutTenant(function () use ($tenantName): array {
            $tenant = Tenant::factory()->create([
                'name' => $tenantName,
                'timezone' => 'Asia/Jakarta',
                'status' => 'active',
            ]);

            $requesterEmployee = Employee::factory()->create([
                'tenant_id' => $tenant->id,
                'employee_number' => 'EMP-REQ-'.strtoupper(bin2hex(random_bytes(3))),
                'full_name' => 'Requester Synthetic',
                'status' => 'active',
            ]);

            $managerEmployee = Employee::factory()->create([
                'tenant_id' => $tenant->id,
                'employee_number' => 'EMP-MGR-'.strtoupper(bin2hex(random_bytes(3))),
                'full_name' => 'Manager Synthetic',
                'status' => 'active',
            ]);

            $requester = $this->membership($tenant, 'Employee', $requesterEmployee);
            $manager = $this->membership($tenant, 'Manager', $managerEmployee);

            $rule = new ApprovalRule;
            $rule->forceFill([
                'tenant_id' => $tenant->id,
                'feature' => 'leave',
                'version' => 1,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'is_active' => true,
            ])->save();

            $step = new ApprovalStep;
            $step->forceFill([
                'tenant_id' => $tenant->id,
                'approval_rule_id' => $rule->id,
                'sequence' => 1,
                'approver_type' => 'manager',
                'is_required' => true,
            ])->save();

            $subjectId = (string) Str::ulid();

            $instance = new ApprovalInstance;
            $instance->forceFill([
                'tenant_id' => $tenant->id,
                'approvable_type' => 'leave_request',
                'approvable_id' => $subjectId,
                'approval_rule_id' => $rule->id,
                'approval_rule_version' => 1,
                'step_sequence' => 1,
                'resolved_approver_membership_id' => $manager->id,
                'resolved_from' => 'manager',
                'status' => ApprovalInstance::STATUS_PENDING,
                'version' => 1,
            ])->save();

            FakeSubjectHandler::put('leave_request', $subjectId, [
                'tenant_id' => $tenant->id,
                'requester_membership_id' => $requester->id,
                'employee_id' => $requesterEmployee->id,
                'status' => 'awaiting_approval',
                'employee_name' => $requesterEmployee->full_name,
                'employee_number' => $requesterEmployee->employee_number,
                'start_date' => '2026-12-12',
                'end_date' => '2026-12-14',
                'quantity' => 3,
                'unit' => 'day',
            ]);
            SubjectHandlerRegistry::register(new FakeSubjectHandler('leave_request', 'leave'));

            return [$tenant, $manager, $requester, $instance];
        });
    }

    private function membership(Tenant $tenant, string $role, Employee $employee): Membership
    {
        $user = User::factory()->create();

        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'employee_id' => $employee->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $membership->syncRoles([$role]);

        return $membership;
    }

    private function decide(
        Tenant $tenant,
        ApprovalInstance $instance,
        Membership $actor,
        string $key,
    ): ApprovalDecisionResult {
        return TenantContext::runForTenant(
            $tenant->id,
            fn (): ApprovalDecisionResult => app(ApprovalEngine::class)->decide(
                instance: $instance,
                actor: $actor,
                decision: ApprovalEngine::DECISION_APPROVED,
                expectedVersion: 1,
                idempotencyKey: $key,
                reason: null,
                context: new ApprovalRequestContext(correlationId: 'corr-'.$key),
            ),
        );
    }

    private function rowCount(string $model): int
    {
        return $model::query()->withoutGlobalScopes()->count();
    }
}
