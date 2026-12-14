<?php

namespace Tests\Integration\Foundation;

use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class FoundationSchemaTest extends MySqlTestCase
{
    public function test_foundation_tables_use_char_26_ascii_bin_ulids(): void
    {
        $columns = [
            ['users', 'id'],
            ['tenants', 'id'],
            ['org_units', 'id'],
            ['employees', 'id'],
            ['employee_private', 'employee_id'],
            ['employment_assignments', 'manager_employee_id'],
            ['memberships', 'id'],
            ['invitations', 'membership_id'],
            ['tenant_settings', 'id'],
            ['roles', 'id'],
            ['permissions', 'id'],
            ['model_has_roles', 'model_id'],
            ['model_has_permissions', 'model_id'],
        ];

        foreach ($columns as [$table, $column]) {
            $row = DB::selectOne(
                'SELECT DATA_TYPE AS data_type, CHARACTER_MAXIMUM_LENGTH AS char_length, COLLATION_NAME AS collation_name
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column],
            );

            $this->assertNotNull($row, "Missing column {$table}.{$column}");
            $this->assertSame('char', strtolower((string) $row->data_type), "{$table}.{$column} must be CHAR");
            $this->assertSame(26, (int) $row->char_length, "{$table}.{$column} must be CHAR(26)");
            $this->assertSame('ascii_bin', $row->collation_name, "{$table}.{$column} must be ascii_bin");
        }
    }

    public function test_sessions_has_ulid_identity_context_columns(): void
    {
        foreach (['user_id', 'tenant_id', 'membership_id'] as $column) {
            $row = DB::selectOne(
                'SELECT DATA_TYPE AS data_type, CHARACTER_MAXIMUM_LENGTH AS char_length, COLLATION_NAME AS collation_name
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['sessions', $column],
            );

            $this->assertNotNull($row);
            $this->assertSame('char', strtolower((string) $row->data_type));
            $this->assertSame(26, (int) $row->char_length);
            $this->assertSame('ascii_bin', $row->collation_name);
        }

        foreach (['authenticated_at', 'absolute_expires_at'] as $column) {
            $row = DB::selectOne(
                'SELECT DATA_TYPE AS data_type, DATETIME_PRECISION AS datetime_precision
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['sessions', $column],
            );

            $this->assertNotNull($row);
            $this->assertSame('datetime', strtolower((string) $row->data_type));
            $this->assertSame(3, (int) $row->datetime_precision);
        }
    }

    public function test_accepted_domain_tables_exist_and_deferred_r2_tables_are_absent(): void
    {
        // T05 deliberately deferred transaction tables. T10 (audit/outbox/
        // idempotency/file), T12 (approval), T13 (attendance/shift/period
        // lock), T14 (leave) and T15 (notifications) have since landed, so
        // those tables must now exist.
        $accepted = [
            // T05 + T10
            'audit_events',
            'file_objects',
            'outbox_events',
            'idempotency_records',
            // T12
            'approval_rules',
            'approval_steps',
            'approval_instances',
            'approval_decisions',
            'delegations',
            // T13
            'shifts',
            'schedule_assignments',
            'attendance_events',
            'attendance_corrections',
            'period_locks',
            // T14
            'leave_policies',
            'leave_accounts',
            'leave_requests',
            'leave_ledger',
            // T15
            'notifications',
        ];

        foreach ($accepted as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "{$table} is part of the accepted T05+T10+T12+T13+T14+T15 schema.",
            );
        }

        // R1 still excludes the R2 payroll, asset, reimbursement and loan
        // modules, so none of their tables may be created prematurely.
        $deferred = [
            'payroll_runs',
            'payroll_items',
            'payslips',
            'assets',
            'asset_assignments',
            'reimbursement_claims',
            'loans',
            'loan_installments',
        ];

        foreach ($deferred as $table) {
            $this->assertFalse(
                Schema::hasTable($table),
                "{$table} belongs to a deferred R2 module (payroll/asset/reimbursement/loan).",
            );
        }
    }

    public function test_assignment_and_manager_relations_are_tenant_consistent(): void
    {
        $tenant = Tenant::factory()->create();
        $org = OrgUnit::factory()->create(['tenant_id' => $tenant->id, 'code' => 'ENG']);
        $job = JobPosition::factory()->create(['tenant_id' => $tenant->id, 'code' => 'SE']);
        $manager = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_number' => 'EMP-001']);
        $staff = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_number' => 'EMP-002']);

        $assignment = EmploymentAssignment::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => $staff->id,
            'org_unit_id' => $org->id,
            'job_position_id' => $job->id,
            'manager_employee_id' => $manager->id,
        ]);

        $this->assertTrue($assignment->manager->is($manager));
        $this->assertTrue($assignment->orgUnit->is($org));
        $this->assertTrue($assignment->jobPosition->is($job));
        $this->assertSame($tenant->id, $assignment->employee->getAttribute('tenant_id'));
        $this->assertSame($tenant->id, $assignment->manager->getAttribute('tenant_id'));
    }

    public function test_roles_are_assigned_to_memberships_with_ulid_pivot(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_number' => 'EMP-001']);
        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'employee_id' => $employee->id,
        ]);

        $role = Role::findOrCreate('Employee', 'web');
        $membership->assignRole($role);

        $this->assertTrue($membership->fresh()->hasRole('Employee'));

        $pivot = DB::table('model_has_roles')->where('model_id', $membership->id)->first();

        $this->assertNotNull($pivot);
        $this->assertSame(Membership::class, $pivot->model_type);
        $this->assertSame($role->id, $pivot->role_id);
        $this->assertTrue(Str::isUlid((string) $pivot->model_id));
        $this->assertTrue(Str::isUlid((string) $pivot->role_id));
    }
}
