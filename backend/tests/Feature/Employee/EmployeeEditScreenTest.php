<?php

namespace Tests\Feature\Employee;

use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\JobPosition;
use App\Models\Role;
use App\Models\TenantContext;
use App\Models\User;
use App\Policies\EmployeePolicy;

/**
 * T11-View-Gap: the dedicated employee edit screen.
 *
 * Verifies the edit route renders the form (not the detail page), keeps old
 * input/errors after a failed PATCH, enforces the optimistic version, and never
 * exposes payroll/salary fields.
 */
class EmployeeEditScreenTest extends EmployeeTestCase
{
    /**
     * Core/private update payload. Assignment fields are intentionally absent:
     * the edit screen never changes assignment (contract §2.5/§3.5).
     */
    private function corePayload(Employee $employee, array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Nama Core',
            'birth_date' => '1990-01-02',
            'employee_number' => $employee->employee_number,
            'join_date' => $employee->join_date?->toDateString() ?? '2020-01-01',
            'status' => 'active',
            'version' => (int) $employee->version,
            'reason' => null,
        ], $overrides);
    }

    private function editPayload(Employee $employee, EmploymentAssignment $assignment, array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Nama Diperbarui',
            'birth_date' => '1990-01-02',
            'birth_place' => 'Bandung',
            'gender' => 'female',
            'marital_status' => 'married',
            'religion' => 'islam',
            'nik' => '1234567890123456',
            'npwp' => '123456789012345',
            'phone' => '+62 812-0000-0011',
            'personal_email' => 'updated@example.invalid',
            'address' => 'Jalan Baru 2',
            'emergency_contact_name' => 'Kontak Baru',
            'emergency_contact_phone' => '+62 812-0000-0012',
            'employee_number' => $employee->employee_number,
            'join_date' => $employee->join_date?->toDateString() ?? '2020-01-01',
            'status' => 'active',
            'org_unit_id' => $assignment->org_unit_id,
            'job_position_id' => $assignment->job_position_id,
            'job_level_id' => null,
            'grade_id' => null,
            'manager_employee_id' => null,
            'version' => (int) $employee->version,
            'reason' => null,
        ], $overrides);
    }

    public function test_edit_screen_renders_form_with_contract_data_and_no_payroll_fields(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-EDIT', 'full_name' => 'Siti Edit']);
        $orgUnit = $this->orgUnit($this->tenant, ['code' => 'UJI', 'name' => 'Unit Uji Edit']);
        $this->assignment($employee, ['org_unit_id' => $orgUnit->id, 'org_unit_name' => $orgUnit->name]);
        $this->employeePrivate($employee, [
            'birth_date' => '1990-01-02',
            'birth_place' => 'Bandung',
            'nik_encrypted' => '1234567890123456',
            'npwp_encrypted' => '123456789012345',
        ]);
        $this->makeMember($this->tenant, 'Employee', $employee, 'active');

        $response = $this->get(route('employees.edit', $employee));

        $response->assertOk()
            ->assertViewIs('employees.edit')
            ->assertViewHas('employee')
            ->assertViewHas('version', 1)
            ->assertViewHas('currentAssignment')
            ->assertViewHas('optionSets')
            ->assertViewHas('statusOptions')
            ->assertViewHas('orgRefs')
            ->assertViewHas('forms')
            ->assertViewHas('view_private', true)
            ->assertViewHas('can', fn (array $can): bool => $can['update'] === true)
            ->assertSee('name="version"', false)
            ->assertSee('value="1"', false)
            ->assertSee('name="_method"', false)
            ->assertSee('value="PATCH"', false)
            ->assertSee('name="full_name"', false)
            ->assertSee('Siti Edit')
            ->assertSee('Unit Uji Edit')
            ->assertSee('Versi data:')
            ->assertSee('name="employee_number"', false)
            ->assertSee('name="status"', false)
            ->assertDontSee('salary', false)
            ->assertDontSee('payroll', false)
            ->assertDontSee('kompensasi', false)
            ->assertDontSee('nomor rekening', false);
    }

    public function test_edit_screen_exposes_private_values_and_read_only_assignment(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-PRIV']);
        $this->assignment($employee, ['org_unit_name' => 'Unit Operasi']);
        $this->employeePrivate($employee, [
            'birth_date' => '1988-07-09',
            'birth_place' => 'Surabaya',
            'nik_encrypted' => '1234567890123456',
            'npwp_encrypted' => '123456789012345',
            'phone' => '+62 811-2222-3333',
            'email' => 'private@example.invalid',
            'address' => 'Jalan Rahasia 9',
            'emergency_contact' => ['name' => 'Ibu Darurat', 'phone' => '+62 811-9999-0000'],
        ]);

        $response = $this->get(route('employees.edit', $employee));

        $response->assertOk()
            ->assertSee('value="1988-07-09"', false)
            ->assertSee('Surabaya')
            ->assertSee('1234567890123456')
            ->assertSee('private@example.invalid')
            ->assertSee('Jalan Rahasia 9')
            ->assertSee('Ibu Darurat')
            ->assertSee('Unit Operasi')
            ->assertSee('Baca-saja');

        // Assignment transfer is not part of this form.
        $response->assertDontSee('name="effective_from"', false);
    }

    public function test_update_from_edit_screen_persists_core_and_private_data(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-SAVE', 'full_name' => 'Nama Lama']);
        $assignment = $this->assignment($employee);

        $this->patch(route('employees.update', $employee), $this->editPayload($employee, $assignment))
            ->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(function () use ($employee): void {
            $fresh = Employee::query()->whereKey($employee->id)->firstOrFail();
            $this->assertSame('Nama Diperbarui', $fresh->full_name);
            $this->assertSame(2, (int) $fresh->version);
            $this->assertDatabaseHas('employee_private', [
                'employee_id' => $employee->id,
                'birth_place' => 'Bandung',
                'phone' => '+62 812-0000-0011',
            ]);
        });
    }

    public function test_failed_update_redirects_back_with_errors_and_preserved_input(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-INVALID']);
        $assignment = $this->assignment($employee);

        $this->from(route('employees.edit', $employee))
            ->patch(route('employees.update', $employee), $this->editPayload($employee, $assignment, [
                'full_name' => 'Nama Tetap Terisi',
                'birth_date' => '2999-01-01',
            ]))
            ->assertRedirect(route('employees.edit', $employee));

        $view = $this->get(route('employees.edit', $employee));

        $view->assertOk();
        $this->assertArrayHasKey('birth_date', $view->viewData('errors'));
        $this->assertSame('Nama Tetap Terisi', $view->viewData('old')['full_name'] ?? null);
        $view->assertSee('value="Nama Tetap Terisi"', false);
        $view->assertSee('Periksa formulir karyawan');
    }

    public function test_stale_version_is_rejected_with_409_and_does_not_overwrite(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-STALE', 'full_name' => 'Nama Asli']);
        $assignment = $this->assignment($employee);

        $this->patch(route('employees.update', $employee), $this->editPayload($employee, $assignment, [
            'version' => 99,
            'full_name' => 'Timpa Paksa',
        ]))->assertStatus(409);

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame('Nama Asli', Employee::query()->whereKey($employee->id)->value('full_name')),
        );
    }

    public function test_edit_screen_is_forbidden_for_manager_employee_and_self(): void
    {
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-DENY-EDIT']);
        $managerEmployee = $this->employee($this->tenant, ['employee_number' => 'EMP-DENY-MGR']);
        $this->assignment($employee, [], $managerEmployee);

        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager', $managerEmployee);
        $this->loginAs($managerUser, $managerMembership, $this->tenant);
        $this->get(route('employees.edit', $employee))->assertForbidden();

        [$selfUser, $selfMembership] = $this->makeMember($this->tenant, 'Employee', $employee);
        $this->loginAs($selfUser, $selfMembership, $this->tenant);
        $this->get(route('employees.edit', $employee))->assertForbidden();
    }

    public function test_edit_screen_is_404_for_cross_tenant_and_terminated_is_forbidden(): void
    {
        $this->loginAdmin();

        $beta = $this->makeTenant('Tenant Beta');
        $betaEmployee = $this->employee($beta, ['employee_number' => 'BETA-EDIT']);
        $this->get(route('employees.edit', $betaEmployee))->assertNotFound();

        $terminated = $this->employee($this->tenant, [
            'employee_number' => 'EMP-TERM-EDIT',
            'status' => 'terminated',
            'end_date' => $this->today(),
        ]);
        $this->get(route('employees.edit', $terminated))->assertForbidden();
    }

    public function test_patch_is_forbidden_for_manager_and_404_for_cross_tenant(): void
    {
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-PATCH-DENY']);
        $managerEmployee = $this->employee($this->tenant, ['employee_number' => 'EMP-PATCH-MGR']);
        $this->assignment($employee, [], $managerEmployee);

        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager', $managerEmployee);
        $this->loginAs($managerUser, $managerMembership, $this->tenant);
        $this->patch(route('employees.update', $employee), $this->corePayload($employee))
            ->assertForbidden();

        $this->loginAdmin();
        $beta = $this->makeTenant('Tenant Beta');
        $betaEmployee = $this->employee($beta, ['employee_number' => 'BETA-PATCH']);

        $this->patch(route('employees.update', $betaEmployee), $this->corePayload($betaEmployee))
            ->assertNotFound();
    }

    public function test_no_assignment_employee_can_be_edited_without_assignment_fields(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-NOASSIGN', 'full_name' => 'Tanpa Assignment']);

        $this->get(route('employees.edit', $employee))
            ->assertOk()
            ->assertViewHas('currentAssignment', null)
            ->assertSee('Belum ada assignment aktif');

        $this->patch(route('employees.update', $employee), $this->corePayload($employee, [
            'full_name' => 'Tanpa Assignment Diperbarui',
        ]))->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame(
                'Tanpa Assignment Diperbarui',
                Employee::query()->whereKey($employee->id)->value('full_name'),
            ),
        );
    }

    public function test_edit_succeeds_when_the_current_job_master_is_archived(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-ARCHIVED-MASTER']);
        $assignment = $this->assignment($employee);

        TenantContext::runWithoutTenant(function () use ($assignment): void {
            $job = JobPosition::query()->whereKey($assignment->job_position_id)->firstOrFail();
            $job->forceFill(['archived_at' => now()])->save();
        });

        $this->get(route('employees.edit', $employee))->assertOk();

        $this->patch(route('employees.update', $employee), $this->corePayload($employee, [
            'full_name' => 'Edit Dengan Master Arsip',
        ]))->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame(
                'Edit Dengan Master Arsip',
                Employee::query()->whereKey($employee->id)->value('full_name'),
            ),
        );
    }

    public function test_terminated_race_is_rendered_as_409_not_500(): void
    {
        $employee = $this->employee($this->tenant, [
            'employee_number' => 'EMP-RACE',
            'status' => 'terminated',
            'end_date' => $this->today(),
        ]);

        // Simulate the GET edit -> concurrent archive window: authorization has
        // already passed but the mutation service now sees a terminated target.
        $this->app->instance(EmployeePolicy::class, new class extends EmployeePolicy
        {
            public function update(User $user, Employee $employee): bool
            {
                return true;
            }
        });

        $this->loginAdmin();

        $this->patch(route('employees.update', $employee), $this->corePayload($employee, [
            'reason' => 'Concurrent archive',
        ]))
            ->assertStatus(409)
            ->assertSee('Karyawan terminated tidak dapat diedit.');
    }

    public function test_edit_omits_private_fields_when_view_private_is_false(): void
    {
        $this->loginAdmin();

        $role = Role::findOrCreate('ManageOnly', 'web');
        $role->syncPermissions(['employee.directory.view', 'employee.detail.view', 'employee.manage']);

        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-NOPRIV']);
        $this->employeePrivate($employee, [
            'nik_encrypted' => '9999888877776666',
            'npwp_encrypted' => '888877776666555',
            'address' => 'Alamat Privat 99',
        ]);

        [$user, $membership] = $this->makeMember($this->tenant, 'ManageOnly');
        $this->loginAs($user, $membership, $this->tenant);

        $this->get(route('employees.edit', $employee))
            ->assertOk()
            ->assertViewHas('view_private', false)
            ->assertSee('Data pribadi tidak ditampilkan.')
            ->assertDontSee('9999888877776666')
            ->assertDontSee('Alamat Privat 99')
            ->assertDontSee('name="nik"', false)
            ->assertDontSee('name="birth_date"', false);
    }

    public function test_manage_only_role_cannot_overwrite_private_fields_via_patch(): void
    {
        $this->loginAdmin();

        $role = Role::findOrCreate('ManageOnlyPatch', 'web');
        $role->syncPermissions(['employee.directory.view', 'employee.detail.view', 'employee.manage']);

        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-PRIV-PATCH', 'full_name' => 'Nama Awal']);
        $this->employeePrivate($employee, [
            'nik_encrypted' => '1111222233334444',
            'npwp_encrypted' => '555566667777888',
            'phone' => '+62 811-0000-0001',
            'email' => 'asli@example.invalid',
            'address' => 'Alamat Asli 1',
            'birth_date' => '1990-01-02',
            'emergency_contact' => ['name' => 'Kontak Asli', 'phone' => '+62 811-0000-0002'],
        ]);

        [$user, $membership] = $this->makeMember($this->tenant, 'ManageOnlyPatch');
        $this->loginAs($user, $membership, $this->tenant);

        $payload = $this->corePayload($employee, [
            'full_name' => 'Nama Kepegawaian Baru',
            // Attempts below must be ignored: this role lacks employee.view.private.
            'nik' => '9999888877776666',
            'npwp' => '000011112222333',
            'phone' => '+62 899-9999-9999',
            'personal_email' => 'attacker@example.invalid',
            'address' => 'Alamat Ditimpa',
            'birth_date' => '2999-01-01',
            'emergency_contact_name' => 'Kontak Palsu',
            'emergency_contact_phone' => '+62 899-0000-0000',
        ]);

        $this->patch(route('employees.update', $employee), $payload)
            ->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(function () use ($employee): void {
            $fresh = Employee::query()->whereKey($employee->id)->firstOrFail();
            $this->assertSame('Nama Kepegawaian Baru', $fresh->full_name);
            $this->assertSame(2, (int) $fresh->version);

            $private = EmployeePrivate::query()->where('employee_id', $employee->id)->firstOrFail();
            $this->assertSame('1111222233334444', $private->nik_encrypted);
            $this->assertSame('555566667777888', $private->npwp_encrypted);
            $this->assertSame('+62 811-0000-0001', $private->phone);
            $this->assertSame('asli@example.invalid', $private->email);
            $this->assertSame('Alamat Asli 1', $private->address);
            $this->assertSame('1990-01-02', $private->birth_date?->toDateString());
            $this->assertSame('Kontak Asli', $private->emergency_contact['name'] ?? null);
        });
    }
}
