<?php

namespace Tests\Feature\Foundation;

use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ModelFoundationTest extends FoundationTestCase
{
    use RefreshDatabase;

    public function test_models_generate_ulid_primary_keys(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

        foreach ([$tenant, $user, $employee] as $model) {
            $this->assertSame(26, strlen((string) $model->getKey()));
            $this->assertTrue(Str::isUlid((string) $model->getKey()));
        }
    }

    public function test_employee_private_relationship_and_encrypted_fields_round_trip(): void
    {
        $tenant = Tenant::factory()->create();
        $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

        $private = EmployeePrivate::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'nik_encrypted' => '3174000000000001',
            'npwp_encrypted' => '09.123.456.7-001.000',
        ]);

        $raw = DB::table('employee_private')->where('id', $private->id)->first();
        $this->assertNotSame('3174000000000001', $raw->nik_encrypted);
        $this->assertNotSame('09.123.456.7-001.000', $raw->npwp_encrypted);

        $fresh = $private->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame('3174000000000001', $fresh->nik_encrypted);
        $this->assertSame('09.123.456.7-001.000', $fresh->npwp_encrypted);
        $this->assertTrue($fresh->employee->is($employee));
        $this->assertTrue($employee->privateProfile->is($fresh));
    }

    public function test_membership_can_hold_roles_and_resolve_user_and_employee(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'employee_id' => $employee->id,
        ]);

        $role = Role::findOrCreate('Manager', 'web');
        $membership->assignRole($role);

        $membership->refresh();
        $this->assertTrue($membership->hasRole('Manager'));
        $this->assertTrue($membership->user->is($user));
        $this->assertTrue($membership->employee->is($employee));

        $pivot = DB::table('model_has_roles')->where('model_id', $membership->id)->first();
        $this->assertNotNull($pivot);
        $this->assertSame(Membership::class, $pivot->model_type);
        $this->assertSame($role->id, $pivot->role_id);
        $this->assertTrue(Str::isUlid((string) $pivot->model_id));
        $this->assertTrue(Str::isUlid((string) $pivot->role_id));
    }

    public function test_user_email_is_normalized_to_lowercase(): void
    {
        $user = User::factory()->create(['email' => 'MixedCase@Example.Invalid']);

        $this->assertSame('mixedcase@example.invalid', $user->email);
    }

    public function test_employee_private_hides_sensitive_attributes_by_default(): void
    {
        $tenant = Tenant::factory()->create();
        $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
        $private = EmployeePrivate::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
        ]);

        $serialized = $private->toArray();

        foreach ([
            'nik_encrypted',
            'npwp_encrypted',
            'birth_date',
            'birth_place',
            'gender',
            'marital_status',
            'religion',
            'phone',
            'email',
            'address',
            'emergency_contact',
        ] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $serialized);
        }

        $this->assertArrayHasKey('employee_id', $serialized);
    }

    public function test_tenant_id_and_version_are_not_mass_assignable(): void
    {
        $tenant = Tenant::factory()->create();

        $employee = new Employee([
            'tenant_id' => $tenant->id,
            'version' => 99,
            'full_name' => 'Mass Assignment Probe',
        ]);

        $this->assertArrayNotHasKey('tenant_id', $employee->getAttributes());
        $this->assertArrayNotHasKey('version', $employee->getAttributes());
        $this->assertSame('Mass Assignment Probe', $employee->getAttributes()['full_name'] ?? null);

        $membership = new Membership([
            'tenant_id' => $tenant->id,
            'user_id' => User::factory()->create()->id,
        ]);

        $this->assertArrayNotHasKey('tenant_id', $membership->getAttributes());
    }

    public function test_invitation_email_is_normalized_to_lowercase(): void
    {
        $tenant = Tenant::factory()->create();
        $membership = Membership::factory()->create(['tenant_id' => $tenant->id]);
        $invitation = Invitation::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'membership_id' => $membership->id,
            'email' => 'MixedInvite@Example.Invalid',
            'token_hash' => hash('sha256', 'invitation-probe'),
            'status' => 'invited',
            'expires_at' => now()->addHours(72),
        ]);

        $this->assertSame('mixedinvite@example.invalid', $invitation->email);
    }

    public function test_employee_can_exist_without_user_and_user_without_employee(): void
    {
        $tenant = Tenant::factory()->create();

        $unlinked = Employee::factory()->create(['tenant_id' => $tenant->id]);
        $this->assertCount(0, $unlinked->memberships);

        $user = User::factory()->create();
        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'employee_id' => null,
        ]);

        $this->assertNull($membership->employee_id);
        $this->assertNull($membership->employee);
        $this->assertTrue($membership->user->is($user));
    }

    public function test_employment_assignment_exposes_manager_and_org_relations(): void
    {
        $tenant = Tenant::factory()->create();
        $manager = Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => 'EMP-101',
        ]);
        $staff = Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => 'EMP-102',
        ]);

        $assignment = EmploymentAssignment::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => $staff->id,
            'manager_employee_id' => $manager->id,
        ]);

        $this->assertTrue($assignment->employee->is($staff));
        $this->assertTrue($assignment->manager->is($manager));
        $this->assertSame($tenant->id, $assignment->orgUnit->getAttribute('tenant_id'));
        $this->assertTrue($staff->assignments->contains($assignment));
    }

    public function test_for_tenant_scope_helper_limits_rows(): void
    {
        $alpha = Tenant::factory()->create();
        $beta = Tenant::factory()->create();
        Employee::factory()->create(['tenant_id' => $alpha->id, 'employee_number' => 'EMP-001']);
        Employee::factory()->create(['tenant_id' => $beta->id, 'employee_number' => 'EMP-001']);

        $this->assertSame(1, Employee::query()->forTenant((string) $alpha->id)->count());
        $this->assertSame(1, Employee::query()->forTenant((string) $beta->id)->count());
    }
}
