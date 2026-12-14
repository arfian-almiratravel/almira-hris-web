<?php

namespace Tests\Integration\Foundation;

use App\Models\Employee;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class FoundationSeederTest extends MySqlTestCase
{
    public function test_foundation_seeder_is_idempotent_and_creates_two_synthetic_tenants(): void
    {
        $this->seed();
        $first = $this->counts();

        $this->seed();
        $second = $this->counts();

        $this->assertSame($first, $second);
        $this->assertSame(2, $second['tenants']);
        $this->assertSame(8, $second['users']);
        $this->assertSame(5, $second['employees']);
        $this->assertSame(9, $second['memberships']);
        $this->assertSame(1, $second['invitations']);
        $this->assertSame(5, $second['roles']);
        // T12 adds approval.view / approval.act / approval.cancel.recovery to
        // the final R1 permission matrix seeded by PermissionSeeder.
        $this->assertSame(34, $second['permissions']);
        $this->assertSame(3, Permission::query()
            ->whereIn('name', ['approval.view', 'approval.act', 'approval.cancel.recovery'])
            ->count());
    }

    public function test_seeded_tenants_use_the_same_employee_number_without_conflict(): void
    {
        $this->seed();

        $this->assertSame(2, Employee::query()->where('employee_number', 'EMP-001')->count());
        $this->assertSame(2, Employee::query()->where('employee_number', 'EMP-001')->distinct('tenant_id')->count('tenant_id'));

        $alpha = Tenant::query()->where('name', 'Tenant Alpha (Synthetic)')->firstOrFail();
        $beta = Tenant::query()->where('name', 'Tenant Beta (Synthetic)')->firstOrFail();

        $this->assertNotSame($alpha->id, $beta->id);
        $this->assertSame('Asia/Jakarta', $alpha->timezone);
    }

    public function test_seeded_users_have_hashed_synthetic_passwords_only(): void
    {
        $this->seed();

        $user = User::query()->where('email', 'admin@example.invalid')->firstOrFail();

        $this->assertNotSame('synthetic-password', $user->password);
        $this->assertTrue(Hash::check('synthetic-password', $user->password));
    }

    public function test_seeded_roles_are_per_membership_and_invitation_is_pending(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@example.invalid')->firstOrFail();
        $memberships = Membership::query()->where('user_id', $admin->id)->with('roles')->get();

        $this->assertCount(2, $memberships);
        $this->assertTrue($memberships->contains(fn (Membership $membership) => $membership->hasRole('Admin')));
        $this->assertTrue($memberships->contains(fn (Membership $membership) => $membership->hasRole('Auditor')));

        $invited = Membership::query()->where('status', 'invited')->firstOrFail();
        $this->assertTrue($invited->hasRole('Employee'));
        $this->assertSame(1, Invitation::query()->where('membership_id', $invited->id)->where('status', 'invited')->count());
    }

    public function test_seeded_invitation_remains_single_and_pending_after_reseed(): void
    {
        $this->seed();
        $this->seed();

        $invited = Invitation::query()->where('status', 'invited')->get();

        $this->assertCount(1, $invited);
        $invitation = $invited->first();
        $this->assertSame(
            1,
            Invitation::query()
                ->where('tenant_id', $invitation->tenant_id)
                ->where('email', $invitation->email)
                ->count(),
        );
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return [
            'tenants' => Tenant::query()->count(),
            'users' => User::query()->count(),
            'employees' => Employee::query()->count(),
            'memberships' => Membership::query()->count(),
            'invitations' => Invitation::query()->count(),
            'roles' => Role::query()->count(),
            'permissions' => Permission::query()->count(),
        ];
    }
}
