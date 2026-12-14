<?php

namespace Tests\Integration\Employee;

use App\Domain\Employee\EmployeeMutationService;
use App\Domain\Employee\Exceptions\ConflictException;
use App\Domain\Employee\Exceptions\StaleVersionException;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class EmployeeIntegrityMySqlTest extends EmployeeMySqlTestCase
{
    public function test_employee_number_is_unique_per_tenant_and_case_insensitive(): void
    {
        $alpha = $this->tenant('Alpha');
        $beta = $this->tenant('Beta');

        $this->adminContext($alpha);
        $this->employee($alpha, 'EMP-001', 'Alpha One');

        // Different tenant may reuse the same number.
        $this->employee($beta, 'EMP-001', 'Beta One');
        $this->assertSame(2, TenantContext::runWithoutTenant(fn (): int => Employee::query()->count()));

        $this->expectException(QueryException::class);

        $this->employee($alpha, 'emp-001', 'Alpha Duplicate');
    }

    public function test_composite_foreign_key_rejects_cross_tenant_assignment(): void
    {
        $alpha = $this->tenant('Alpha');
        $beta = $this->tenant('Beta');

        $this->adminContext($alpha);
        $employee = $this->employee($alpha, 'EMP-FK');
        $alphaJob = $this->job($alpha);
        $betaOrg = $this->org($beta);

        $this->expectException(QueryException::class);

        EmploymentAssignment::factory()->create([
            'tenant_id' => $alpha->id,
            'employee_id' => $employee->id,
            'org_unit_id' => $betaOrg->id,
            'job_position_id' => $alphaJob->id,
            'effective_from' => '2020-01-01',
            'effective_to' => null,
        ]);
    }

    public function test_unique_employee_effective_from_prevents_duplicate_assignment(): void
    {
        $alpha = $this->tenant('Alpha');
        $this->adminContext($alpha);

        $employee = $this->employee($alpha, 'EMP-DUPASSIGN');
        $org = $this->org($alpha);
        $job = $this->job($alpha);
        $this->assignment($employee, $org, $job, '2020-01-01');

        $this->expectException(QueryException::class);

        $this->assignment($employee, $org, $job, '2020-01-01');
    }

    public function test_transfer_closes_and_reopens_assignments_in_one_transaction(): void
    {
        $alpha = $this->tenant('Alpha');
        $membership = $this->adminContext($alpha);

        $employee = $this->employee($alpha, 'EMP-TR');
        $oldOrg = $this->org($alpha, 'OLD');
        $oldJob = $this->job($alpha, 'OLDJOB');
        $old = $this->assignment($employee, $oldOrg, $oldJob, '2020-01-01');

        $newOrg = $this->org($alpha, 'NEW');
        $newJob = $this->job($alpha, 'NEWJOB');
        $tomorrow = now('Asia/Jakarta')->addDay()->toDateString();

        $assignment = app(EmployeeMutationService::class)->assign($employee, [
            'version' => 1,
            'effective_from' => $tomorrow,
            'effective_to' => null,
            'org_unit_id' => $newOrg->id,
            'job_position_id' => $newJob->id,
            'job_level_id' => null,
            'grade_id' => null,
            'manager_employee_id' => null,
            'reason' => 'Rotation',
        ], $membership);

        $this->assertSame($newOrg->id, $assignment->org_unit_id);
        $this->assertSame($newOrg->name, $assignment->org_unit_name);
        $this->assertSame($tomorrow, $assignment->effective_from->toDateString());
        $this->assertSame(
            now('Asia/Jakarta')->toDateString(),
            EmploymentAssignment::query()->whereKey($old->id)->firstOrFail()->effective_to?->toDateString(),
        );
        $this->assertSame(2, (int) Employee::query()->whereKey($employee->id)->value('version'));

        // A stale version is rejected without touching the new assignment.
        $this->expectException(StaleVersionException::class);

        app(EmployeeMutationService::class)->assign($employee, [
            'version' => 1,
            'effective_from' => now('Asia/Jakarta')->addDays(3)->toDateString(),
            'org_unit_id' => $newOrg->id,
            'job_position_id' => $newJob->id,
            'reason' => 'Stale',
        ], $membership);
    }

    public function test_transfer_rolls_back_when_a_reference_is_cross_tenant(): void
    {
        $alpha = $this->tenant('Alpha');
        $beta = $this->tenant('Beta');
        $membership = $this->adminContext($alpha);

        $employee = $this->employee($alpha, 'EMP-RB');
        $old = $this->assignment($employee, $this->org($alpha), $this->job($alpha), '2020-01-01');
        $betaOrg = $this->org($beta, 'BETAORG');

        try {
            app(EmployeeMutationService::class)->assign($employee, [
                'version' => 1,
                'effective_from' => now('Asia/Jakarta')->addDay()->toDateString(),
                'effective_to' => null,
                'org_unit_id' => $betaOrg->id,
                'job_position_id' => $this->job($alpha, 'JOB2')->id,
                'job_level_id' => null,
                'grade_id' => null,
                'manager_employee_id' => null,
                'reason' => 'Rollback',
            ], $membership);

            $this->fail('Cross-tenant master must not be accepted.');
        } catch (ValidationException) {
            // expected: cross-tenant reference is rejected before any write
        }

        $this->assertNull(EmploymentAssignment::query()->whereKey($old->id)->firstOrFail()->effective_to);
        $this->assertSame(1, (int) Employee::query()->whereKey($employee->id)->value('version'));
        $this->assertSame(0, EmploymentAssignment::query()->where('employee_id', $employee->id)->where('effective_from', '>', now('Asia/Jakarta')->toDateString())->count());
    }

    public function test_overlapping_or_future_assignment_blocks_transfer(): void
    {
        $alpha = $this->tenant('Alpha');
        $membership = $this->adminContext($alpha);

        $employee = $this->employee($alpha, 'EMP-OVL');
        $org = $this->org($alpha);
        $job = $this->job($alpha);
        $this->assignment($employee, $org, $job, '2020-01-01');

        $future = now('Asia/Jakarta')->addDays(10)->toDateString();
        $this->assignment($employee, $org, $job, $future);

        $this->expectException(ConflictException::class);

        app(EmployeeMutationService::class)->assign($employee, [
            'version' => 1,
            'effective_from' => now('Asia/Jakarta')->addDay()->toDateString(),
            'effective_to' => null,
            'org_unit_id' => $org->id,
            'job_position_id' => $job->id,
            'job_level_id' => null,
            'grade_id' => null,
            'manager_employee_id' => null,
            'reason' => 'Overlap',
        ], $membership);
    }

    public function test_tenant_scope_fails_closed_for_t11_tables_on_mysql(): void
    {
        $alpha = $this->tenant('Alpha');
        $beta = $this->tenant('Beta');

        TenantContext::runWithoutTenant(function () use ($alpha, $beta): void {
            $this->employee($alpha, 'EMP-SCOPE-A');
            $this->employee($beta, 'EMP-SCOPE-B');
        });

        TenantContext::set($alpha->id);
        $this->assertSame(1, Employee::query()->count());

        TenantContext::clear();
        $this->assertSame(0, Employee::query()->count());
        $this->assertSame(0, EmploymentAssignment::query()->count());
    }
}
