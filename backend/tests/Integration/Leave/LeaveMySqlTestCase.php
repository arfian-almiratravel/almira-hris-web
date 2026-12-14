<?php

namespace Tests\Integration\Leave;

use App\Domain\Approval\SubjectHandlerRegistry;
use App\Domain\Leave\LeaveApprovalHandler;
use App\Models\ApprovalRule;
use App\Models\ApprovalStep;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\JobPosition;
use App\Models\LeaveAccount;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use App\Services\Files\FileOwnerRegistry;
use Database\Seeders\PermissionSeeder;
use Tests\Integration\Audit\AuditMySqlTestCase;

/**
 * Shared MySQL fixtures for T14 leave integration tests.
 *
 * Runs only against the dedicated `almira_test` database (guard in
 * AuditMySqlTestCase). Uses DatabaseMigrations so row locks and transaction
 * commits/rollbacks are real rather than savepoint simulations.
 */
abstract class LeaveMySqlTestCase extends AuditMySqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        SubjectHandlerRegistry::flush();
        SubjectHandlerRegistry::register(new LeaveApprovalHandler);
        FileOwnerRegistry::register('leave_request', LeaveRequest::class);
        TenantContext::clear();
    }

    protected function tearDown(): void
    {
        SubjectHandlerRegistry::flush();
        FileOwnerRegistry::flush();

        parent::tearDown();
    }

    protected function makeTenant(string $name): Tenant
    {
        return TenantContext::runWithoutTenant(fn (): Tenant => Tenant::factory()->create([
            'name' => $name,
            'timezone' => 'Asia/Jakarta',
            'status' => 'active',
        ]));
    }

    protected function makeEmployee(Tenant $tenant, string $number, string $name): Employee
    {
        return TenantContext::runWithoutTenant(fn (): Employee => Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => $number,
            'full_name' => $name,
            'status' => 'active',
            'join_date' => '2020-01-01',
            'version' => 1,
        ]));
    }

    protected function makeMember(Tenant $tenant, string $role, ?Employee $employee = null): Membership
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $role, $employee): Membership {
            $user = User::factory()->create();

            $membership = Membership::factory()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'employee_id' => $employee?->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);
            $membership->syncRoles([$role]);

            return $membership;
        });
    }

    protected function assignManager(Tenant $tenant, Employee $employee, Employee $manager): void
    {
        TenantContext::runWithoutTenant(function () use ($tenant, $employee, $manager): void {
            $orgUnit = OrgUnit::factory()->create(['tenant_id' => $tenant->id]);
            $jobPosition = JobPosition::factory()->create(['tenant_id' => $tenant->id]);

            EmploymentAssignment::factory()->create([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'org_unit_id' => $orgUnit->id,
                'job_position_id' => $jobPosition->id,
                'job_level_id' => null,
                'grade_id' => null,
                'manager_employee_id' => $manager->id,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makePolicy(Tenant $tenant, array $overrides = []): LeavePolicy
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $overrides): LeavePolicy {
            $policy = new LeavePolicy;
            $policy->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'code' => 'ANNUAL',
                'name' => 'Cuti Tahunan',
                'balance_type' => LeavePolicy::BALANCE_FIXED,
                'unit' => LeavePolicy::UNIT_DAY,
                'accrual_rule' => null,
                'expiry_rule' => null,
                'allow_negative' => false,
                'allow_half_day' => true,
                'allow_hour' => true,
                'default_grant' => '12.00',
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'version' => 1,
                'archived_at' => null,
            ], $overrides))->save();

            return $policy;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeAccount(Tenant $tenant, Employee $employee, LeavePolicy $policy, array $overrides = []): LeaveAccount
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $policy, $overrides): LeaveAccount {
            $account = new LeaveAccount;
            $account->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'leave_policy_id' => $policy->id,
                'period_start' => '2026-01-01',
                'period_end' => '2026-12-31',
                'unit' => LeavePolicy::UNIT_DAY,
                'opening_balance' => '12.00',
                'balance_cache' => '12.00',
            ], $overrides))->save();

            return $account;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeRequest(
        Tenant $tenant,
        Employee $employee,
        LeavePolicy $policy,
        LeaveAccount $account,
        Membership $requester,
        array $overrides = [],
    ): LeaveRequest {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $policy, $account, $requester, $overrides): LeaveRequest {
            $request = new LeaveRequest;
            $request->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'leave_account_id' => $account->id,
                'leave_policy_id' => $policy->id,
                'leave_policy_version' => (int) $policy->version,
                'requester_membership_id' => $requester->id,
                'requested_by_membership_id' => $requester->id,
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
                'status' => LeaveRequest::STATUS_DRAFT,
                'version' => 1,
                'policy_snapshot' => $policy->snapshot(),
                'submitted_at' => null,
                'decided_at' => null,
                'cancellation_reason' => null,
                'cancelled_at' => null,
                'cancelled_by_membership_id' => null,
            ], $overrides))->save();

            return $request;
        });
    }

    protected function leaveRule(Tenant $tenant, string $approverType = 'manager'): ApprovalRule
    {
        $roleId = $approverType === 'role' ? Role::findByName('HR', 'web')->id : null;

        return TenantContext::runWithoutTenant(function () use ($tenant, $approverType, $roleId): ApprovalRule {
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
                'approver_type' => $approverType,
                'approver_role_id' => $roleId,
            ])->save();

            return $rule;
        });
    }
}
