<?php

namespace Tests\Feature\Approval\Support;

use App\Domain\Approval\SubjectHandlerRegistry;
use App\Models\ApprovalInstance;
use App\Models\ApprovalRule;
use App\Models\ApprovalStep;
use App\Models\Delegation;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Feature\Authorization\AuthorizationTestCase;

/**
 * Shared fixtures for T12 feature tests.
 *
 * Fixture rows are written through the explicit no-tenant bypass; HTTP requests
 * then resolve the tenant context from the session and exercise fail-closed
 * Policies/engine. Subject handlers are in-memory fakes.
 */
abstract class ApprovalTestCase extends AuthorizationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SubjectHandlerRegistry::flush();
        FakeSubjectHandler::reset();
    }

    protected function tearDown(): void
    {
        SubjectHandlerRegistry::flush();
        FakeSubjectHandler::reset();

        parent::tearDown();
    }

    protected function loginAs(User $user, Membership $membership, Tenant $tenant): void
    {
        $role = (string) ($membership->getRoleNames()->first() ?? 'Employee');

        $this->actingAs($user);
        $this->withSession([
            'auth.tenant_id' => $membership->tenant_id,
            'auth.membership_id' => $membership->id,
            'auth.membership_role' => $role,
            'auth.tenant_name' => $tenant->name,
            'auth.authenticated_at' => now()->timestamp,
            'auth.absolute_expires_at' => now()->addHours(12)->timestamp,
        ]);
    }

    /**
     * @return array{0: User, 1: Membership, 2: Employee}
     */
    protected function memberWithEmployee(
        Tenant $tenant,
        string $role,
        string $number,
        string $name,
    ): array {
        $employee = TenantContext::runWithoutTenant(fn (): Employee => Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => $number,
            'full_name' => $name,
            'status' => 'active',
            'join_date' => '2020-01-01',
            'version' => 1,
        ]));

        [$user, $membership] = $this->makeMember($tenant, $role, $employee);

        return [$user, $membership, $employee];
    }

    protected function approvalRule(
        Tenant $tenant,
        string $feature = 'leave',
        int $version = 1,
        bool $active = true,
    ): ApprovalRule {
        return TenantContext::runWithoutTenant(function () use ($tenant, $feature, $version, $active): ApprovalRule {
            $rule = new ApprovalRule;
            $rule->forceFill([
                'tenant_id' => $tenant->id,
                'feature' => $feature,
                'version' => $version,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'is_active' => $active,
            ])->save();

            return $rule;
        });
    }

    protected function approvalStep(ApprovalRule $rule, string $approverType = 'manager'): ApprovalStep
    {
        return TenantContext::runWithoutTenant(function () use ($rule, $approverType): ApprovalStep {
            $step = new ApprovalStep;
            $step->forceFill([
                'tenant_id' => $rule->tenant_id,
                'approval_rule_id' => $rule->id,
                'sequence' => 1,
                'approver_type' => $approverType,
                'is_required' => true,
            ])->save();

            return $step;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function approvalInstance(
        Tenant $tenant,
        ApprovalRule $rule,
        Membership $resolvedApprover,
        string $approvableType = 'leave_request',
        ?string $approvableId = null,
        array $overrides = [],
    ): ApprovalInstance {
        return TenantContext::runWithoutTenant(function () use (
            $tenant,
            $rule,
            $resolvedApprover,
            $approvableType,
            $approvableId,
            $overrides,
        ): ApprovalInstance {
            $instance = new ApprovalInstance;
            $instance->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'approvable_type' => $approvableType,
                'approvable_id' => $approvableId ?? (string) Str::ulid(),
                'approval_rule_id' => $rule->id,
                'approval_rule_version' => (int) $rule->version,
                'step_sequence' => 1,
                'resolved_approver_membership_id' => $resolvedApprover->id,
                'resolved_from' => 'manager',
                'status' => ApprovalInstance::STATUS_PENDING,
                'version' => 1,
            ], $overrides))->save();

            return $instance;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function delegation(
        Tenant $tenant,
        Membership $delegator,
        Membership $delegate,
        string $feature = 'leave',
        array $overrides = [],
    ): Delegation {
        return TenantContext::runWithoutTenant(function () use ($tenant, $delegator, $delegate, $feature, $overrides): Delegation {
            $delegation = new Delegation;
            $delegation->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'delegator_membership_id' => $delegator->id,
                'delegate_membership_id' => $delegate->id,
                'feature' => $feature,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addHour(),
                'status' => Delegation::STATUS_ACTIVE,
            ], $overrides))->save();

            return $delegation;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function registerSubject(
        string $type,
        string $feature,
        string $id,
        array $overrides = [],
    ): void {
        $tenantId = (string) TenantContext::tenantId();

        FakeSubjectHandler::put($type, $id, array_merge([
            'tenant_id' => $tenantId,
            'status' => 'awaiting_approval',
            'employee_name' => 'Synthetic Employee',
            'employee_number' => 'EMP-001',
            'label' => $type === 'attendance_correction' ? 'Koreksi absensi' : 'Cuti tahunan',
            'summary' => 'Ringkasan pengajuan sintetis.',
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-14',
            'quantity' => 3,
            'unit' => 'day',
            'detail_url' => url('/synthetic/'.$id),
        ], $overrides));

        SubjectHandlerRegistry::register(new FakeSubjectHandler($type, $feature));
    }

    protected function registerSubjectForTenant(
        Tenant $tenant,
        string $type,
        string $feature,
        string $id,
        array $overrides = [],
    ): void {
        FakeSubjectHandler::put($type, $id, array_merge([
            'tenant_id' => $tenant->id,
            'status' => 'awaiting_approval',
            'employee_name' => 'Synthetic Employee',
            'employee_number' => 'EMP-001',
            'label' => $type === 'attendance_correction' ? 'Koreksi absensi' : 'Cuti tahunan',
            'summary' => 'Ringkasan pengajuan sintetis.',
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-14',
            'quantity' => 3,
            'unit' => 'day',
        ], $overrides));

        SubjectHandlerRegistry::register(new FakeSubjectHandler($type, $feature));
    }
}
