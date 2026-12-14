<?php

namespace Tests\Integration\Employee;

use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Grade;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Tests\Integration\Authorization\AuthorizationMySqlTestCase;

/**
 * MySQL integration base for T11. The parent guard refuses anything other than
 * connection=mysql/database=almira_test; the dev database `almira` is untouched.
 */
abstract class EmployeeMySqlTestCase extends AuthorizationMySqlTestCase
{
    protected function tenant(string $name): Tenant
    {
        return Tenant::factory()->create(['name' => $name, 'timezone' => 'Asia/Jakarta', 'status' => 'active']);
    }

    protected function employee(Tenant $tenant, string $number, string $name = 'Synthetic Employee', string $status = 'active'): Employee
    {
        return Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => $number,
            'full_name' => $name,
            'status' => $status,
            'join_date' => '2020-01-01',
            'version' => 1,
        ]);
    }

    protected function org(Tenant $tenant, string $code = 'ORG'): OrgUnit
    {
        return OrgUnit::factory()->create([
            'tenant_id' => $tenant->id,
            'code' => $code,
        ]);
    }

    protected function job(Tenant $tenant, string $code = 'JOB'): JobPosition
    {
        return JobPosition::factory()->create([
            'tenant_id' => $tenant->id,
            'code' => $code,
        ]);
    }

    protected function grade(Tenant $tenant, string $code = 'G1'): Grade
    {
        return Grade::factory()->create([
            'tenant_id' => $tenant->id,
            'code' => $code,
        ]);
    }

    protected function adminContext(Tenant $tenant): Membership
    {
        $user = User::factory()->create();
        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $membership->syncRoles(['Admin']);

        TenantContext::set($tenant->id, $membership, 'Asia/Jakarta');

        return $membership;
    }

    protected function assignment(Employee $employee, OrgUnit $org, JobPosition $job, string $from = '2020-01-01'): EmploymentAssignment
    {
        return EmploymentAssignment::factory()->create([
            'tenant_id' => $employee->tenant_id,
            'employee_id' => $employee->id,
            'org_unit_id' => $org->id,
            'job_position_id' => $job->id,
            'org_unit_name' => $org->name,
            'job_position_name' => $job->name,
            'effective_from' => $from,
            'effective_to' => null,
        ]);
    }
}
