<?php

namespace Tests\Integration\Attendance;

use App\Domain\Approval\SubjectHandlerRegistry;
use App\Domain\Attendance\AttendanceCorrectionHandler;
use App\Models\ApprovalRule;
use App\Models\ApprovalStep;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Tests\Integration\Audit\AuditMySqlTestCase;

/**
 * Shared MySQL fixtures for T13 attendance integration tests.
 *
 * Runs only against the dedicated `almira_test` database (guard in
 * AuditMySqlTestCase). Uses DatabaseMigrations so locks/transactions are real.
 */
abstract class AttendanceMySqlTestCase extends AuditMySqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        SubjectHandlerRegistry::flush();
        SubjectHandlerRegistry::register(new AttendanceCorrectionHandler);
        TenantContext::clear();
    }

    protected function tearDown(): void
    {
        SubjectHandlerRegistry::flush();
        SubjectHandlerRegistry::register(new AttendanceCorrectionHandler);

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

    protected function makeAssignment(Tenant $tenant, Employee $employee, ?Employee $manager = null): void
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
                'manager_employee_id' => $manager?->id,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
            ]);
        });
    }

    protected function makeShift(Tenant $tenant, array $overrides = []): Shift
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $overrides): Shift {
            $shift = new Shift;
            $shift->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'name' => 'Reguler',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'spans_next_day' => false,
                'break_minutes' => 60,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'archived_at' => null,
            ], $overrides))->save();

            return $shift;
        });
    }

    protected function assignSchedule(Tenant $tenant, Employee $employee, Shift $shift, string $workDate): ScheduleAssignment
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $shift, $workDate): ScheduleAssignment {
            $row = new ScheduleAssignment;
            $row->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'shift_id' => $shift->id,
                'work_date' => $workDate,
                'status' => ScheduleAssignment::STATUS_SCHEDULED,
            ])->save();

            return $row;
        });
    }

    protected function makeEvent(Tenant $tenant, Employee $employee, string $type, string $occurredAt, string $workDate, string $clientId): AttendanceEvent
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $type, $occurredAt, $workDate, $clientId): AttendanceEvent {
            $event = new AttendanceEvent;
            $event->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'client_event_id' => $clientId,
                'external_id' => null,
                'event_type' => $type,
                'occurred_at' => $occurredAt,
                'received_at' => $occurredAt,
                'work_date' => $workDate,
                'source' => AttendanceEvent::SOURCE_WEB,
                'source_ip' => null,
                'source_user_agent' => null,
                'corrects_event_id' => null,
                'status' => AttendanceEvent::STATUS_RECORDED,
                'created_at' => $occurredAt,
            ])->save();

            return $event;
        });
    }

    protected function attendanceRule(Tenant $tenant): ApprovalRule
    {
        return TenantContext::runWithoutTenant(function () use ($tenant): ApprovalRule {
            $rule = new ApprovalRule;
            $rule->forceFill([
                'tenant_id' => $tenant->id,
                'feature' => 'attendance_correction',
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

            return $rule;
        });
    }
}
