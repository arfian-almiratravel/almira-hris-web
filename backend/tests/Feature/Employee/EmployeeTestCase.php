<?php

namespace Tests\Feature\Employee;

use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\Grade;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Tests\Feature\Authorization\AuthorizationTestCase;

/**
 * Shared fixtures/auth helpers for T11 feature tests.
 *
 * Feature tests always run on the explicit SQLite :memory: env (the parent
 * AuthorizationTestCase refuses to touch MySQL). Domain fixtures are created
 * through the trusted no-tenant bypass and assertions read with an explicit
 * tenant context when needed.
 */
abstract class EmployeeTestCase extends AuthorizationTestCase
{
    protected Tenant $tenant;

    protected User $adminUser;

    protected Membership $adminMembership;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->makeTenant('Tenant T11');
        [$this->adminUser, $this->adminMembership] = $this->makeMember($this->tenant, 'Admin');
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

    protected function loginAdmin(): void
    {
        $this->loginAs($this->adminUser, $this->adminMembership, $this->tenant);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function employee(Tenant $tenant, array $attributes = []): Employee
    {
        return TenantContext::runWithoutTenant(fn (): Employee => Employee::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'employee_number' => 'EMP-'.strtoupper(bin2hex(random_bytes(3))),
            'full_name' => 'Synthetic Employee',
            'status' => 'active',
            'join_date' => '2020-01-01',
            'version' => 1,
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function employeePrivate(Employee $employee, array $attributes = []): EmployeePrivate
    {
        return TenantContext::runWithoutTenant(fn (): EmployeePrivate => EmployeePrivate::factory()->create(array_merge([
            'tenant_id' => $employee->tenant_id,
            'employee_id' => $employee->id,
        ], $attributes)));
    }

    protected function orgUnit(Tenant $tenant, array $attributes = []): OrgUnit
    {
        return TenantContext::runWithoutTenant(fn (): OrgUnit => OrgUnit::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'effective_from' => '2000-01-01',
        ], $attributes)));
    }

    protected function jobPosition(Tenant $tenant, array $attributes = []): JobPosition
    {
        return TenantContext::runWithoutTenant(fn (): JobPosition => JobPosition::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
        ], $attributes)));
    }

    protected function jobLevel(Tenant $tenant, array $attributes = []): JobLevel
    {
        return TenantContext::runWithoutTenant(fn (): JobLevel => JobLevel::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
        ], $attributes)));
    }

    protected function grade(Tenant $tenant, array $attributes = []): Grade
    {
        return TenantContext::runWithoutTenant(fn (): Grade => Grade::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function assignment(Employee $employee, array $attributes = [], ?Employee $manager = null): EmploymentAssignment
    {
        return TenantContext::runWithoutTenant(function () use ($employee, $attributes, $manager): EmploymentAssignment {
            $org = OrgUnit::factory()->create(['tenant_id' => $employee->tenant_id]);
            $job = JobPosition::factory()->create(['tenant_id' => $employee->tenant_id]);

            return EmploymentAssignment::factory()->create(array_merge([
                'tenant_id' => $employee->tenant_id,
                'employee_id' => $employee->id,
                'org_unit_id' => $org->id,
                'job_position_id' => $job->id,
                'job_level_id' => null,
                'grade_id' => null,
                'manager_employee_id' => $manager?->id,
                'org_unit_name' => $org->name,
                'job_position_name' => $job->name,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
            ], $attributes));
        });
    }

    protected function today(): string
    {
        return now('Asia/Jakarta')->toDateString();
    }

    protected function tomorrow(): string
    {
        return now('Asia/Jakarta')->addDay()->toDateString();
    }

    protected function yesterday(): string
    {
        return now('Asia/Jakarta')->subDay()->toDateString();
    }
}
