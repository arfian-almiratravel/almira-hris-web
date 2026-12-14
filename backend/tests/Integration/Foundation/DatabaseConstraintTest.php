<?php

namespace Tests\Integration\Foundation;

use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\Invitation;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseConstraintTest extends MySqlTestCase
{
    public function test_employee_number_is_unique_per_tenant_but_reusable_across_tenants(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');

        $this->employee($alpha, 'EMP-001');

        $this->assertUniqueViolation(fn () => $this->employee($alpha, 'EMP-001'));

        $this->employee($beta, 'EMP-001');

        $this->assertSame(1, Employee::query()->forTenant((string) $alpha->id)->where('employee_number', 'EMP-001')->count());
        $this->assertSame(1, Employee::query()->forTenant((string) $beta->id)->where('employee_number', 'EMP-001')->count());
    }

    public function test_user_email_is_globally_unique_and_case_insensitive(): void
    {
        User::query()->create([
            'name' => 'Synthetic One',
            'email' => 'duplicate@example.invalid',
            'password' => 'synthetic-password',
            'status' => 'active',
        ]);

        $this->assertUniqueViolation(fn () => User::query()->create([
            'name' => 'Synthetic Two',
            'email' => 'DUPlicate@Example.Invalid',
            'password' => 'synthetic-password',
            'status' => 'active',
        ]), 'users_email_unique');

        $this->assertSame(1, User::query()->where('email', 'duplicate@example.invalid')->count());
    }

    public function test_membership_unique_tenant_user_and_tenant_employee(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $employeeAlpha = $this->employee($alpha, 'EMP-001');
        $employeeBeta = $this->employee($beta, 'EMP-001');

        $this->membership($alpha, $user, $employeeAlpha);

        $this->assertUniqueViolation(fn () => $this->membership($alpha, $user), 'memberships_tenant_id_user_id_unique');

        $this->assertUniqueViolation(
            fn () => $this->membership($alpha, $other, $employeeAlpha),
            'memberships_tenant_id_employee_id_unique',
        );

        // The same global user and the same employee number may belong to
        // another tenant; uniqueness is always tenant-scoped.
        $this->membership($beta, $user, $employeeBeta);

        $this->assertSame(2, Membership::query()->where('user_id', $user->id)->count());
    }

    public function test_composite_foreign_key_rejects_cross_tenant_employee_private(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');
        $employeeBeta = $this->employee($beta, 'EMP-001');

        $this->assertForeignKeyViolation(fn () => EmployeePrivate::query()->forceCreate([
            'tenant_id' => $alpha->id,
            'employee_id' => $employeeBeta->id,
        ]));

        $valid = EmployeePrivate::factory()->create([
            'tenant_id' => $beta->id,
            'employee_id' => $employeeBeta->id,
        ]);

        $this->assertSame($beta->id, $valid->tenant_id);
    }

    public function test_composite_foreign_key_rejects_cross_tenant_assignment(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');
        $employeeAlpha = $this->employee($alpha, 'EMP-001');
        $orgBeta = $this->orgUnit($beta, 'HQ');
        $jobAlpha = JobPosition::factory()->create([
            'tenant_id' => $alpha->id,
            'code' => 'SE',
        ]);

        $this->assertForeignKeyViolation(fn () => EmploymentAssignment::query()->forceCreate([
            'tenant_id' => $alpha->id,
            'employee_id' => $employeeAlpha->id,
            'org_unit_id' => $orgBeta->id,
            'job_position_id' => $jobAlpha->id,
            'effective_from' => '2025-01-01',
        ]));

        $orgAlpha = $this->orgUnit($alpha, 'ENG');

        $valid = EmploymentAssignment::factory()->create([
            'tenant_id' => $alpha->id,
            'employee_id' => $employeeAlpha->id,
            'org_unit_id' => $orgAlpha->id,
            'job_position_id' => $jobAlpha->id,
        ]);

        $this->assertSame($orgAlpha->id, $valid->org_unit_id);
    }

    public function test_composite_foreign_key_rejects_cross_tenant_membership_employee(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');
        $employeeBeta = $this->employee($beta, 'EMP-001');
        $user = User::factory()->create();

        $this->assertForeignKeyViolation(fn () => Membership::query()->forceCreate([
            'tenant_id' => $alpha->id,
            'user_id' => $user->id,
            'employee_id' => $employeeBeta->id,
            'status' => 'active',
        ]));
    }

    public function test_invitation_cross_tenant_membership_and_invited_by_are_rejected(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');
        $membershipAlpha = $this->membership($alpha, User::factory()->create());
        $membershipBeta = $this->membership($beta, User::factory()->create());

        $this->assertForeignKeyViolation(fn () => $this->invitation(
            $alpha,
            $membershipBeta,
            'cross-membership@example.invalid',
        ));

        $this->assertForeignKeyViolation(fn () => $this->invitation(
            $alpha,
            $membershipAlpha,
            'cross-inviter@example.invalid',
            $membershipBeta,
        ));

        $valid = $this->invitation($alpha, $membershipAlpha, 'valid@example.invalid', $membershipAlpha);
        $this->assertSame($membershipAlpha->id, $valid->membership_id);
    }

    public function test_invitation_token_hash_is_unique_across_tenants(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');
        $membershipAlpha = $this->membership($alpha, User::factory()->create());
        $membershipBeta = $this->membership($beta, User::factory()->create());
        $token = hash('sha256', 'shared-synthetic-token');

        $this->invitation($alpha, $membershipAlpha, 'token-a@example.invalid', null, $token);

        $this->assertUniqueViolation(
            fn () => $this->invitation($beta, $membershipBeta, 'token-b@example.invalid', null, $token),
            'invitations_token_hash_unique',
        );
    }

    public function test_only_one_invited_invitation_per_tenant_email(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');
        $membershipOne = $this->membership($alpha, User::factory()->create());
        $membershipTwo = $this->membership($alpha, User::factory()->create());
        $membershipBeta = $this->membership($beta, User::factory()->create());

        $this->invitation($alpha, $membershipOne, 'one-pending@example.invalid');

        $this->assertUniqueViolation(
            fn () => $this->invitation(
                $alpha,
                $membershipTwo,
                'one-pending@example.invalid',
                null,
                hash('sha256', 'duplicate-invited-email-token'),
            ),
            'invitations_tenant_id_invited_email_unique',
        );

        // Revoked/accepted history for the same tenant/email is still allowed.
        Invitation::query()->forceCreate([
            'tenant_id' => $alpha->id,
            'membership_id' => $membershipTwo->id,
            'email' => 'one-pending@example.invalid',
            'token_hash' => hash('sha256', 'revoked-synthetic-token'),
            'status' => 'revoked',
            'expires_at' => now()->addHours(72),
        ]);

        // The same email can be invited in another tenant.
        $this->invitation($beta, $membershipBeta, 'one-pending@example.invalid');
    }

    public function test_org_parent_cross_tenant_is_rejected(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');
        $parentBeta = $this->orgUnit($beta, 'HQ');

        $this->assertForeignKeyViolation(fn () => OrgUnit::query()->forceCreate([
            'tenant_id' => $alpha->id,
            'parent_id' => $parentBeta->id,
            'type' => 'department',
            'code' => 'CROSS',
            'name' => 'Cross tenant child',
            'effective_from' => '2025-01-01',
        ]));

        $parentAlpha = $this->orgUnit($alpha, 'HQ');
        $valid = OrgUnit::query()->forceCreate([
            'tenant_id' => $alpha->id,
            'parent_id' => $parentAlpha->id,
            'type' => 'department',
            'code' => 'CHILD',
            'name' => 'Valid child',
            'effective_from' => '2025-01-01',
        ]);

        $this->assertSame($parentAlpha->id, $valid->parent_id);
    }

    public function test_tenant_settings_key_is_unique_per_tenant(): void
    {
        $alpha = $this->tenant('Tenant Alpha');
        $beta = $this->tenant('Tenant Beta');

        TenantSetting::query()->forceCreate([
            'tenant_id' => $alpha->id,
            'key' => 'annual_leave_default_days',
            'value' => 12,
        ]);

        $this->assertUniqueViolation(fn () => TenantSetting::query()->forceCreate([
            'tenant_id' => $alpha->id,
            'key' => 'annual_leave_default_days',
            'value' => 15,
        ]), 'tenant_settings_tenant_id_key_unique');

        TenantSetting::query()->forceCreate([
            'tenant_id' => $beta->id,
            'key' => 'annual_leave_default_days',
            'value' => 12,
        ]);

        $this->assertSame(2, TenantSetting::query()->where('key', 'annual_leave_default_days')->count());
    }

    public function test_sessions_user_foreign_key_and_cascade_are_enforced(): void
    {
        $this->assertForeignKeyViolation(fn () => DB::table('sessions')->insert([
            'id' => 'missing-user-session',
            'user_id' => (string) Str::ulid(),
            'payload' => 'synthetic',
            'last_activity' => time(),
        ]));

        $user = User::factory()->create();

        DB::table('sessions')->insert([
            'id' => 'valid-user-session',
            'user_id' => $user->id,
            'payload' => 'synthetic',
            'last_activity' => time(),
        ]);

        $this->assertDatabaseHas('sessions', ['id' => 'valid-user-session', 'user_id' => $user->id]);

        DB::table('users')->where('id', $user->id)->delete();

        $this->assertDatabaseMissing('sessions', ['id' => 'valid-user-session']);
    }

    public function test_check_constraints_reject_invalid_statuses(): void
    {
        $this->assertCheckViolation(fn () => User::query()->forceCreate([
            'name' => 'Invalid Status',
            'email' => 'invalid-status@example.invalid',
            'password' => 'synthetic-password',
            'status' => 'bogus',
        ]));

        $tenant = $this->tenant('Tenant Alpha');
        $user = User::factory()->create();

        $this->assertCheckViolation(fn () => Membership::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'employee_id' => null,
            'status' => 'bogus',
        ]));
    }

    public function test_tenant_and_employee_delete_are_restricted_when_referenced(): void
    {
        $tenant = $this->tenant('Tenant Alpha');
        $this->employee($tenant, 'EMP-001');

        $this->assertForeignKeyViolation(fn () => DB::table('tenants')->where('id', $tenant->id)->delete());

        $employee = $this->employee($tenant, 'EMP-002');
        $user = User::factory()->create();
        $this->membership($tenant, $user, $employee);

        $this->assertForeignKeyViolation(fn () => DB::table('employees')->where('id', $employee->id)->delete());
    }

    public function test_employee_private_cascades_when_employee_is_deleted(): void
    {
        $tenant = $this->tenant('Tenant Alpha');
        $employee = $this->employee($tenant, 'EMP-001');
        $private = EmployeePrivate::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
        ]);

        DB::table('employees')->where('id', $employee->id)->delete();

        $this->assertDatabaseMissing('employee_private', ['id' => $private->id]);
    }

    public function test_assignment_cannot_start_twice_for_same_employee_on_same_date(): void
    {
        $tenant = $this->tenant('Tenant Alpha');
        $employee = $this->employee($tenant, 'EMP-001');
        $org = $this->orgUnit($tenant, 'ENG');
        $job = JobPosition::factory()->create(['tenant_id' => $tenant->id, 'code' => 'SE']);

        EmploymentAssignment::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'org_unit_id' => $org->id,
            'job_position_id' => $job->id,
            'effective_from' => '2025-01-01',
        ]);

        $this->assertUniqueViolation(fn () => EmploymentAssignment::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'org_unit_id' => $org->id,
            'job_position_id' => $job->id,
            'effective_from' => '2025-01-01',
        ]), 'unq_assignments_employee_effective_from');
    }

    private function tenant(string $name): Tenant
    {
        return Tenant::factory()->create(['name' => $name]);
    }

    private function employee(Tenant $tenant, string $number): Employee
    {
        return Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => $number,
        ]);
    }

    private function orgUnit(Tenant $tenant, string $code): OrgUnit
    {
        return OrgUnit::factory()->create([
            'tenant_id' => $tenant->id,
            'code' => $code,
        ]);
    }

    private function membership(Tenant $tenant, User $user, ?Employee $employee = null): Membership
    {
        return Membership::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'employee_id' => $employee?->id,
            'status' => 'active',
        ]);
    }

    private function invitation(
        Tenant $tenant,
        Membership $membership,
        string $email,
        ?Membership $invitedBy = null,
        ?string $tokenHash = null,
    ): Invitation {
        return Invitation::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'membership_id' => $membership->id,
            'email' => $email,
            'token_hash' => $tokenHash ?? hash('sha256', 'synthetic:'.$tenant->id.':'.$email),
            'status' => 'invited',
            'expires_at' => now()->addHours(72),
            'invited_by_membership_id' => $invitedBy?->id,
        ]);
    }

    private function assertUniqueViolation(callable $callback, ?string $indexName = null): void
    {
        try {
            $callback();
        } catch (UniqueConstraintViolationException $exception) {
            if ($indexName !== null) {
                $this->assertStringContainsString($indexName, $exception->getMessage());
            }
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected a unique constraint violation.');
    }

    private function assertForeignKeyViolation(callable $callback): void
    {
        try {
            $callback();
        } catch (QueryException $exception) {
            $this->assertNotInstanceOf(UniqueConstraintViolationException::class, $exception);
            $this->assertSame('23000', (string) $exception->getCode());
            $this->assertStringContainsStringIgnoringCase('foreign key', $exception->getMessage());
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected a foreign key constraint violation.');
    }

    private function assertCheckViolation(callable $callback): void
    {
        try {
            $callback();
        } catch (QueryException $exception) {
            $this->assertNotInstanceOf(UniqueConstraintViolationException::class, $exception);
            $this->assertStringContainsStringIgnoringCase('check constraint', $exception->getMessage());
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected a CHECK constraint violation.');
    }
}
