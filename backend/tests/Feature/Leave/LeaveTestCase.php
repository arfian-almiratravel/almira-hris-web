<?php

namespace Tests\Feature\Leave;

use App\Domain\Approval\SubjectHandlerRegistry;
use App\Domain\Leave\LeaveApprovalHandler;
use App\Models\ApprovalRule;
use App\Models\ApprovalStep;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\FileObject;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Authorization\AuthorizationTestCase;

/**
 * Shared fixtures for T14 leave feature tests.
 *
 * Fixture rows are written through the explicit no-tenant bypass; HTTP requests
 * then establish the trusted tenant context from the session. The real leave
 * approval handler and file owner mapping are registered so approval/ledger and
 * attachment behaviour is exercised end-to-end.
 */
abstract class LeaveTestCase extends AuthorizationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
    protected function makeAccount(
        Tenant $tenant,
        Employee $employee,
        LeavePolicy $policy,
        array $overrides = [],
    ): LeaveAccount {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $policy, $overrides): LeaveAccount {
            $account = new LeaveAccount;
            $account->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'leave_policy_id' => $policy->id,
                'period_start' => '2026-01-01',
                'period_end' => '2026-12-31',
                'unit' => LeavePolicy::UNIT_DAY,
                'opening_balance' => (string) $policy->default_grant,
                'balance_cache' => (string) $policy->default_grant,
            ], $overrides))->save();

            return $account;
        });
    }

    protected function accountFor(Tenant $tenant, Employee $employee, LeavePolicy $policy): LeaveAccount
    {
        $account = LeaveAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->where('leave_policy_id', $policy->id)
            ->first();

        return $account instanceof LeaveAccount ? $account : $this->makeAccount($tenant, $employee, $policy);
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
        Membership $actor,
        array $overrides = [],
    ): LeaveRequest {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $policy, $account, $requester, $actor, $overrides): LeaveRequest {
            $request = new LeaveRequest;
            $request->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'leave_account_id' => $account->id,
                'leave_policy_id' => $policy->id,
                'leave_policy_version' => (int) $policy->version,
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

    /**
     * @return array{0: Employee, 1: User, 2: Membership}
     */
    protected function makeEmployeeMember(
        Tenant $tenant,
        string $number,
        string $name,
        string $role = 'Employee',
    ): array {
        $employee = $this->makeEmployee($tenant, $number, $name);
        [$user, $membership] = $this->makeMember($tenant, $role, $employee);

        return [$employee, $user, $membership];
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

    protected function leaveRule(Tenant $tenant, string $approverType = 'manager', int $version = 1): ApprovalRule
    {
        $roleId = $approverType === 'role' ? Role::findByName('HR', 'web')->id : null;

        return TenantContext::runWithoutTenant(function () use ($tenant, $approverType, $version, $roleId): ApprovalRule {
            $rule = new ApprovalRule;
            $rule->forceFill([
                'tenant_id' => $tenant->id,
                'feature' => 'leave',
                'version' => $version,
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeAttachment(
        Tenant $tenant,
        LeaveRequest $request,
        string $scanStatus = FileObject::SCAN_CLEAN,
        string $name = 'surat-dokter.pdf',
    ): FileObject {
        return TenantContext::runWithoutTenant(function () use ($tenant, $request, $scanStatus, $name): FileObject {
            $contents = '%PDF-1.4 synthetic leave attachment';

            Storage::disk('local')->put('files/t14/'.$request->id.'/'.$name, $contents);

            $file = new FileObject;
            $file->forceFill([
                'tenant_id' => $tenant->id,
                'owner_type' => 'leave_request',
                'owner_id' => $request->id,
                'storage_disk' => 'local',
                'storage_key' => 'files/t14/'.$request->id.'/'.$name,
                'original_name' => $name,
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($contents),
                'checksum_sha256' => hash('sha256', $contents),
                'scan_status' => $scanStatus,
                'visibility' => FileObject::VISIBILITY_PRIVATE,
                'expires_at' => null,
            ])->save();

            return $file;
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function draftPayload(LeavePolicy $policy, string $start = '2026-12-20', string $end = '2026-12-22', array $overrides = []): array
    {
        return array_merge([
            'leave_policy_id' => $policy->id,
            'start_date' => $start,
            'end_date' => $end,
            'duration_type' => LeaveRequest::DURATION_FULL_DAY,
            'request_type' => LeaveRequest::TYPE_LEAVE,
            'reason' => 'Keperluan keluarga.',
            'action' => 'draft',
            'idempotency_key' => (string) Str::uuid(),
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function submitPayload(LeaveRequest $request): array
    {
        return [
            'expected_version' => (int) $request->version,
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    protected function fakePdf(string $name = 'surat.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n",
        );
    }
}
