<?php

namespace Tests\Feature\Approval;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\Exceptions\ApprovalRuleMissingException;
use App\Domain\Approval\Exceptions\NoEligibleApproverException;
use App\Models\ApprovalInstance;
use App\Models\TenantContext;
use Illuminate\Support\Str;
use LogicException;
use Tests\Feature\Approval\Support\ApprovalTestCase;
use Tests\Feature\Approval\Support\FakeApprovalSubject;

class ApprovalEngineStartTest extends ApprovalTestCase
{
    public function test_start_snapshots_rule_and_resolves_direct_manager(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Start');
        [, $manager, $managerEmployee] = $this->memberWithEmployee($tenant, 'Manager', 'EMP-MGR', 'Manager One');
        [, $requester, $requesterEmployee] = $this->memberWithEmployee($tenant, 'Employee', 'EMP-REQ', 'Requester One');
        $this->makeAssignment($tenant, $requesterEmployee, $managerEmployee);

        $rule = $this->approvalRule($tenant, 'leave', 3);
        $this->approvalStep($rule);

        $subject = new FakeApprovalSubject('leave_request', (string) Str::ulid(), $requesterEmployee->id);

        $instance = TenantContext::runForTenant(
            $tenant->id,
            fn (): ApprovalInstance => app(ApprovalEngine::class)->start($subject, $requester),
        );

        $this->assertSame($tenant->id, $instance->tenant_id);
        $this->assertSame($rule->id, $instance->approval_rule_id);
        $this->assertSame(3, (int) $instance->approval_rule_version);
        $this->assertSame(1, (int) $instance->step_sequence);
        $this->assertSame($manager->id, $instance->resolved_approver_membership_id);
        $this->assertSame('manager', $instance->resolved_from);
        $this->assertSame(ApprovalInstance::STATUS_PENDING, $instance->status);
        $this->assertSame(1, (int) $instance->version);
    }

    public function test_start_falls_back_to_hr_then_admin_and_never_self(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Fallback');
        [, $requester, $requesterEmployee] = $this->memberWithEmployee($tenant, 'Employee', 'EMP-REQ', 'Requester One');
        [, $hr] = $this->makeMember($tenant, 'HR');
        [, $admin] = $this->makeMember($tenant, 'Admin');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);

        $subject = new FakeApprovalSubject('leave_request', (string) Str::ulid(), $requesterEmployee->id);

        $hrInstance = TenantContext::runForTenant(
            $tenant->id,
            fn (): ApprovalInstance => app(ApprovalEngine::class)->start($subject, $requester),
        );
        $this->assertSame($hr->id, $hrInstance->resolved_approver_membership_id);
        $this->assertSame('hr', $hrInstance->resolved_from);

        TenantContext::runWithoutTenant(fn () => $hr->forceFill(['status' => 'inactive'])->save());

        $adminInstance = TenantContext::runForTenant(
            $tenant->id,
            fn (): ApprovalInstance => app(ApprovalEngine::class)->start(
                new FakeApprovalSubject('leave_request', (string) Str::ulid(), $requesterEmployee->id),
                $requester,
            ),
        );
        $this->assertSame($admin->id, $adminInstance->resolved_approver_membership_id);
        $this->assertSame('admin', $adminInstance->resolved_from);
    }

    public function test_start_skips_a_manager_who_is_the_requester(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Self Manager');
        [, $requester, $requesterEmployee] = $this->memberWithEmployee($tenant, 'Manager', 'EMP-REQ', 'Self Manager');
        [, $hr] = $this->makeMember($tenant, 'HR');
        $this->makeAssignment($tenant, $requesterEmployee, $requesterEmployee);

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);

        $instance = TenantContext::runForTenant(
            $tenant->id,
            fn (): ApprovalInstance => app(ApprovalEngine::class)->start(
                new FakeApprovalSubject('leave_request', (string) Str::ulid(), $requesterEmployee->id),
                $requester,
            ),
        );

        $this->assertSame($hr->id, $instance->resolved_approver_membership_id);
        $this->assertSame('hr', $instance->resolved_from);
    }

    public function test_start_without_an_eligible_approver_throws(): void
    {
        $tenant = $this->makeTenant('Tenant T12 No Approver');
        [, $requester, $requesterEmployee] = $this->memberWithEmployee($tenant, 'Admin', 'EMP-REQ', 'Only Admin');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);

        $this->expectException(NoEligibleApproverException::class);

        TenantContext::runForTenant(
            $tenant->id,
            fn (): ApprovalInstance => app(ApprovalEngine::class)->start(
                new FakeApprovalSubject('leave_request', (string) Str::ulid(), $requesterEmployee->id),
                $requester,
            ),
        );
    }

    public function test_start_without_an_active_rule_throws_before_insert(): void
    {
        $tenant = $this->makeTenant('Tenant T12 No Rule');
        [, $requester, $requesterEmployee] = $this->memberWithEmployee($tenant, 'Employee', 'EMP-REQ', 'Requester');

        $this->expectException(ApprovalRuleMissingException::class);

        try {
            TenantContext::runForTenant(
                $tenant->id,
                fn (): ApprovalInstance => app(ApprovalEngine::class)->start(
                    new FakeApprovalSubject('leave_request', (string) Str::ulid(), $requesterEmployee->id),
                    $requester,
                ),
            );
        } finally {
            $this->assertSame(0, TenantContext::runForTenant(
                $tenant->id,
                static fn (): int => ApprovalInstance::query()->count(),
            ));
        }
    }

    public function test_start_rejects_a_subject_from_another_employee(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Mismatch');
        [, $requester] = $this->memberWithEmployee($tenant, 'Employee', 'EMP-REQ', 'Requester');
        [, , $otherEmployee] = $this->memberWithEmployee($tenant, 'Employee', 'EMP-OTHER', 'Other');

        $this->expectException(LogicException::class);

        TenantContext::runForTenant(
            $tenant->id,
            fn (): ApprovalInstance => app(ApprovalEngine::class)->start(
                new FakeApprovalSubject('leave_request', (string) Str::ulid(), $otherEmployee->id),
                $requester,
            ),
        );
    }
}
