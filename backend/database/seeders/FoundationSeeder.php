<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Grade;
use App\Models\Invitation;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\TenantSetting;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class FoundationSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Synthetic-only development password. Never use this value in production.
     */
    private const SYNTHETIC_PASSWORD = 'synthetic-password';

    public function run(): void
    {
        // Seeders are an explicit trusted system path: they intentionally span
        // tenants and must not inherit a request/job context.
        TenantContext::runWithoutTenant(function (): void {
            $this->seedFoundation();
        });
    }

    private function seedFoundation(): void
    {
        if (Role::query()->count() === 0) {
            $this->call(PermissionSeeder::class);
        }

        DB::transaction(function (): void {
            $alpha = $this->tenant('Tenant Alpha (Synthetic)');
            $beta = $this->tenant('Tenant Beta (Synthetic)');

            [$alphaEng, $alphaHr] = $this->alphaOrganization($alpha);
            $betaOps = $this->betaOrganization($beta);

            [$engManager, $engStaff, $unlinkedStaff, $invitedStaff] = $this->alphaEmployees($alpha);
            $betaStaff = $this->employee($beta, 'EMP-001', 'Dewi Lestari', '2024-06-01');

            $this->assignment($alpha, $engManager, $alphaEng, 'MGR', 'L2', 'G2', null);
            $this->assignment($alpha, $engStaff, $alphaEng, 'SE', 'L1', 'G1', $engManager);
            $this->assignment($alpha, $unlinkedStaff, $alphaEng, 'SE', 'L1', 'G1', $engManager);
            $this->assignment($alpha, $invitedStaff, $alphaHr, 'HRG', 'L1', 'G1', null);
            $this->assignment($beta, $betaStaff, $betaOps, 'OPS', 'L1', 'G1', null);

            $admin = $this->user('Admin Alpha', 'admin@example.invalid');
            $hr = $this->user('HR Alpha', 'hr@example.invalid');
            $manager = $this->user('Manager Alpha', 'manager@example.invalid');
            $employee = $this->user('Employee Alpha', 'employee@example.invalid');
            $auditor = $this->user('Auditor Alpha', 'auditor@example.invalid');
            $invited = $this->user('Invited Alpha', 'invited@example.invalid');

            $this->membership($alpha, $admin, null, 'active', 'Admin');
            $hrMembership = $this->membership($alpha, $hr, null, 'active', 'HR');
            $this->membership($alpha, $manager, $engManager, 'active', 'Manager');
            $this->membership($alpha, $employee, $engStaff, 'active', 'Employee');
            $this->membership($alpha, $auditor, null, 'active', 'Auditor');
            $invitedMembership = $this->membership($alpha, $invited, $invitedStaff, 'invited', 'Employee');

            // Same global user is allowed to hold memberships in multiple tenants
            // with different roles (A03). Here Alpha Admin is also Beta Auditor.
            $this->membership($beta, $admin, null, 'active', 'Auditor');

            $betaAdmin = $this->user('Admin Beta', 'admin.beta@example.invalid');
            $betaEmployee = $this->user('Employee Beta', 'employee.beta@example.invalid');
            $this->membership($beta, $betaAdmin, null, 'active', 'Admin');
            $this->membership($beta, $betaEmployee, $betaStaff, 'active', 'Employee');

            $this->invitation($alpha, $invitedMembership, $invited->email, $hrMembership);

            $this->updateOrCreateTrusted(
                TenantSetting::class,
                ['tenant_id' => $alpha->id, 'key' => 'annual_leave_default_days'],
                ['value' => 12],
            );
            $this->updateOrCreateTrusted(
                TenantSetting::class,
                ['tenant_id' => $beta->id, 'key' => 'annual_leave_default_days'],
                ['value' => 12],
            );
        });

        $this->command?->info(sprintf(
            'Foundation seed complete: %d tenants, %d users, %d employees, %d memberships, %d invitations, %d roles, %d permissions.',
            Tenant::query()->count(),
            User::query()->count(),
            Employee::query()->count(),
            Membership::query()->count(),
            Invitation::query()->count(),
            Role::query()->count(),
            Permission::query()->count(),
        ));
    }

    private function tenant(string $name): Tenant
    {
        return Tenant::query()->firstOrCreate(
            ['name' => $name],
            ['timezone' => 'Asia/Jakarta', 'status' => 'active'],
        );
    }

    /**
     * @return array{0: OrgUnit, 1: OrgUnit}
     */
    private function alphaOrganization(Tenant $tenant): array
    {
        $hq = $this->orgUnit($tenant, 'branch', 'HQ', 'Head Office');
        $eng = $this->orgUnit($tenant, 'department', 'ENG', 'Engineering', $hq);
        $hr = $this->orgUnit($tenant, 'department', 'HR', 'People Operations', $hq);

        $this->jobPosition($tenant, 'MGR', 'Engineering Manager');
        $this->jobPosition($tenant, 'SE', 'Software Engineer');
        $this->jobPosition($tenant, 'HRG', 'HR Generalist');
        $this->jobLevel($tenant, 'L1', 'Junior', 1);
        $this->jobLevel($tenant, 'L2', 'Lead', 2);
        $this->grade($tenant, 'G1', 'Grade 1');
        $this->grade($tenant, 'G2', 'Grade 2');

        return [$eng, $hr];
    }

    private function betaOrganization(Tenant $tenant): OrgUnit
    {
        $hq = $this->orgUnit($tenant, 'branch', 'HQ', 'Branch Office');
        $ops = $this->orgUnit($tenant, 'department', 'OPS', 'Operations', $hq);

        $this->jobPosition($tenant, 'OPS', 'Operations Staff');
        $this->jobLevel($tenant, 'L1', 'Staff', 1);
        $this->grade($tenant, 'G1', 'Grade 1');

        return $ops;
    }

    /**
     * @return array{0: Employee, 1: Employee, 2: Employee, 3: Employee}
     */
    private function alphaEmployees(Tenant $tenant): array
    {
        // EMP-001 is also used by Tenant Beta on purpose: employee_number is
        // unique per tenant, not globally.
        $manager = $this->employee($tenant, 'EMP-001', 'Budi Santoso', '2020-01-06');
        $staff = $this->employee($tenant, 'EMP-002', 'Siti Aminah', '2022-03-01');
        $unlinked = $this->employee($tenant, 'EMP-003', 'Agus Pratama', '2023-07-17');
        $invited = $this->employee($tenant, 'EMP-004', 'Rina Wati', '2024-02-05');

        return [$manager, $staff, $unlinked, $invited];
    }

    private function orgUnit(Tenant $tenant, string $type, string $code, string $name, ?OrgUnit $parent = null): OrgUnit
    {
        return $this->firstOrCreateTrusted(
            OrgUnit::class,
            ['tenant_id' => $tenant->id, 'code' => $code],
            [
                'parent_id' => $parent?->id,
                'type' => $type,
                'name' => $name,
                'effective_from' => '2020-01-01',
            ],
        );
    }

    private function jobPosition(Tenant $tenant, string $code, string $name): JobPosition
    {
        return $this->firstOrCreateTrusted(
            JobPosition::class,
            ['tenant_id' => $tenant->id, 'code' => $code],
            ['name' => $name],
        );
    }

    private function jobLevel(Tenant $tenant, string $code, string $name, int $rank): JobLevel
    {
        return $this->firstOrCreateTrusted(
            JobLevel::class,
            ['tenant_id' => $tenant->id, 'code' => $code],
            ['name' => $name, 'rank' => $rank],
        );
    }

    private function grade(Tenant $tenant, string $code, string $name): Grade
    {
        return $this->firstOrCreateTrusted(
            Grade::class,
            ['tenant_id' => $tenant->id, 'code' => $code],
            ['name' => $name],
        );
    }

    private function employee(Tenant $tenant, string $number, string $name, string $joinDate): Employee
    {
        return $this->firstOrCreateTrusted(
            Employee::class,
            ['tenant_id' => $tenant->id, 'employee_number' => $number],
            [
                'full_name' => $name,
                'status' => 'active',
                'join_date' => $joinDate,
                'version' => 1,
            ],
        );
    }

    private function user(string $name, string $email): User
    {
        return User::query()->firstOrCreate(
            ['email' => strtolower($email)],
            [
                'name' => $name,
                'password' => Hash::make(self::SYNTHETIC_PASSWORD),
                'status' => 'active',
            ],
        );
    }

    private function membership(
        Tenant $tenant,
        User $user,
        ?Employee $employee,
        string $status,
        string $role,
    ): Membership {
        $membership = $this->updateOrCreateTrusted(
            Membership::class,
            ['tenant_id' => $tenant->id, 'user_id' => $user->id],
            [
                'employee_id' => $employee?->id,
                'status' => $status,
                'joined_at' => $status === 'active' ? now() : null,
            ],
        );

        $membership->syncRoles([$role]);

        return $membership;
    }

    private function assignment(
        Tenant $tenant,
        Employee $employee,
        OrgUnit $orgUnit,
        string $jobCode,
        string $levelCode,
        string $gradeCode,
        ?Employee $manager,
    ): EmploymentAssignment {
        $job = JobPosition::query()
            ->where('tenant_id', $tenant->id)
            ->where('code', $jobCode)
            ->firstOrFail();
        $level = JobLevel::query()
            ->where('tenant_id', $tenant->id)
            ->where('code', $levelCode)
            ->firstOrFail();
        $grade = Grade::query()
            ->where('tenant_id', $tenant->id)
            ->where('code', $gradeCode)
            ->firstOrFail();

        return $this->firstOrCreateTrusted(
            EmploymentAssignment::class,
            [
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'effective_from' => '2022-01-01',
            ],
            [
                'org_unit_id' => $orgUnit->id,
                'job_position_id' => $job->id,
                'job_level_id' => $level->id,
                'grade_id' => $grade->id,
                'manager_employee_id' => $manager?->id,
            ],
        );
    }

    private function invitation(
        Tenant $tenant,
        Membership $membership,
        string $email,
        ?Membership $invitedBy,
    ): Invitation {
        $email = strtolower($email);

        // Only one pending invitation per tenant/email. Superseded invitations
        // are revoked instead of deleted so the audit trail survives.
        Invitation::query()
            ->where('tenant_id', $tenant->id)
            ->where('email', $email)
            ->where('status', 'invited')
            ->where('membership_id', '!=', $membership->id)
            ->update(['status' => 'revoked']);

        return $this->updateOrCreateTrusted(
            Invitation::class,
            ['tenant_id' => $tenant->id, 'email' => $email],
            [
                'membership_id' => $membership->id,
                'token_hash' => hash('sha256', 'synthetic-invitation:'.$tenant->id.':'.$email),
                'status' => 'invited',
                'expires_at' => now()->addHours(72),
                'accepted_at' => null,
                'invited_by_membership_id' => $invitedBy?->id,
            ],
        );
    }

    /**
     * Trusted setup helper: tenant_id/version are intentionally not mass
     * assignable, so seeders set them explicitly with forceFill().
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @param  array<string, mixed>  $unique
     * @param  array<string, mixed>  $values
     * @return TModel
     */
    private function firstOrCreateTrusted(string $model, array $unique, array $values): Model
    {
        /** @var TModel|null $existing */
        $existing = $model::query()->where($unique)->first();

        if ($existing !== null) {
            return $existing;
        }

        /** @var TModel $instance */
        $instance = new $model;
        $instance->forceFill($unique + $values)->save();

        return $instance;
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @param  array<string, mixed>  $unique
     * @param  array<string, mixed>  $values
     * @return TModel
     */
    private function updateOrCreateTrusted(string $model, array $unique, array $values): Model
    {
        /** @var TModel|null $instance */
        $instance = $model::query()->where($unique)->first();

        if ($instance === null) {
            /** @var TModel $instance */
            $instance = new $model;
        }

        $instance->forceFill($unique + $values)->save();

        return $instance;
    }
}
