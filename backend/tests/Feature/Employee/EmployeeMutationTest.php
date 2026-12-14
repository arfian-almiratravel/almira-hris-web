<?php

namespace Tests\Feature\Employee;

use App\Domain\Employee\EmployeeMutationService;
use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\Invitation;
use App\Models\TenantContext;
use Illuminate\Validation\ValidationException;

class EmployeeMutationTest extends EmployeeTestCase
{
    private function updatePayload(Employee $employee, array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Updated Name',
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
            'org_unit_id' => $this->orgUnit($this->tenant)->id,
            'job_position_id' => $this->jobPosition($this->tenant)->id,
            'job_level_id' => null,
            'grade_id' => null,
            'manager_employee_id' => null,
            'end_date' => null,
            'version' => (int) $employee->version,
            'reason' => null,
        ], $overrides);
    }

    public function test_update_uses_optimistic_lock_and_writes_private_fields(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-UPD', 'full_name' => 'Old Name']);
        $this->assignment($employee);

        $this->patch(route('employees.update', $employee), $this->updatePayload($employee))
            ->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(function () use ($employee): void {
            $fresh = Employee::query()->whereKey($employee->id)->firstOrFail();
            $this->assertSame('Updated Name', $fresh->full_name);
            $this->assertSame(2, (int) $fresh->version);
            $this->assertDatabaseHas('employee_private', [
                'employee_id' => $employee->id,
                'birth_place' => 'Bandung',
            ]);
        });

        // A stale version is rejected with 409 and does not overwrite data.
        $stalePayload = $this->updatePayload($employee, ['version' => 1, 'full_name' => 'Stale Overwrite']);
        $stale = $this->patch(route('employees.update', $employee), $stalePayload);
        $stale->assertStatus(409);

        TenantContext::runWithoutTenant(function () use ($employee): void {
            $this->assertSame('Updated Name', Employee::query()->whereKey($employee->id)->value('full_name'));
        });
    }

    public function test_status_change_requires_reason(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-REASON']);

        $this->from(route('employees.edit', $employee))
            ->patch(route('employees.update', $employee), $this->updatePayload($employee, ['status' => 'inactive']))
            ->assertRedirect(route('employees.edit', $employee))
            ->assertSessionHasErrors('reason');

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame('active', Employee::query()->whereKey($employee->id)->value('status')),
        );
    }

    public function test_archive_sets_terminated_end_date_and_closes_the_active_assignment(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-ARCH']);
        $assignment = $this->assignment($employee);

        $this->post(route('employees.archive', $employee), [
            'reason' => 'Resignation',
            'effective_date' => $this->today(),
            'version' => 1,
            'confirm' => '1',
        ])->assertRedirect(route('employees.index'));

        TenantContext::runWithoutTenant(function () use ($employee, $assignment): void {
            $fresh = Employee::query()->whereKey($employee->id)->firstOrFail();
            $this->assertSame('terminated', $fresh->status);
            $this->assertSame($this->today(), $fresh->end_date?->toDateString());
            $this->assertSame(2, (int) $fresh->version);
            $this->assertSame(
                $this->today(),
                EmploymentAssignment::query()->whereKey($assignment->id)->firstOrFail()->effective_to?->toDateString(),
            );
        });
    }

    public function test_self_archive_is_rejected_server_side(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-SELF']);
        $this->assignment($employee);

        $this->adminMembership->forceFill(['employee_id' => $employee->id])->save();

        $this->post(route('employees.archive', $employee), [
            'reason' => 'Self',
            'effective_date' => $this->today(),
            'version' => 1,
            'confirm' => '1',
        ])->assertForbidden();

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame('active', Employee::query()->whereKey($employee->id)->value('status')),
        );
    }

    public function test_transfer_closes_old_assignment_and_creates_snapshotted_assignment(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-TRANSFER']);
        $old = $this->assignment($employee, ['effective_from' => '2020-01-01', 'org_unit_name' => 'Old Unit']);
        $newOrg = $this->orgUnit($this->tenant, ['name' => 'New Unit', 'code' => 'NEW']);
        $newJob = $this->jobPosition($this->tenant, ['name' => 'New Job', 'code' => 'NEWJOB']);

        $this->post(route('employees.assignments.store', $employee), [
            'version' => 1,
            'effective_from' => $this->tomorrow(),
            'effective_to' => null,
            'org_unit_id' => $newOrg->id,
            'job_position_id' => $newJob->id,
            'job_level_id' => null,
            'grade_id' => null,
            'manager_employee_id' => null,
            'reason' => 'Rotation',
        ])->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(function () use ($employee, $old): void {
            $this->assertSame(
                $this->today(),
                EmploymentAssignment::query()->whereKey($old->id)->firstOrFail()->effective_to?->toDateString(),
            );

            $new = EmploymentAssignment::query()
                ->where('employee_id', $employee->id)
                ->whereDate('effective_from', $this->tomorrow())
                ->firstOrFail();

            $this->assertSame('New Unit', $new->org_unit_name);
            $this->assertSame('New Job', $new->job_position_name);
            $this->assertSame(2, (int) Employee::query()->whereKey($employee->id)->value('version'));

            $audit = AuditEvent::query()->where('action', 'employee.assignment.create')->firstOrFail();
            $this->assertContains('reason', $audit->changed_fields ?? []);
            $this->assertNotContains('Rotation', $audit->changed_fields ?? []);
        });

        // Stale version and same-day duplicate transfer are conflicts.
        $this->post(route('employees.assignments.store', $employee), [
            'version' => 1,
            'effective_from' => $this->tomorrow(),
            'org_unit_id' => $newOrg->id,
            'job_position_id' => $newJob->id,
            'reason' => 'Stale',
        ])->assertStatus(409);

        $this->post(route('employees.assignments.store', $employee), [
            'version' => 2,
            'effective_from' => $this->tomorrow(),
            'org_unit_id' => $newOrg->id,
            'job_position_id' => $newJob->id,
            'reason' => 'Overlap',
        ])->assertStatus(409);
    }

    public function test_assignment_is_atomic_when_a_reference_is_invalid(): void
    {
        $this->loginAdmin();
        $tenant = $this->tenant;
        $employee = $this->employee($tenant, ['employee_number' => 'EMP-ATOMIC']);
        $old = $this->assignment($employee);
        $beta = $this->makeTenant('Tenant Beta');
        $betaOrg = $this->orgUnit($beta);

        TenantContext::set($tenant->id, $this->adminMembership, 'Asia/Jakarta');

        try {
            app(EmployeeMutationService::class)->assign($employee, [
                'version' => 1,
                'effective_from' => $this->tomorrow(),
                'effective_to' => null,
                'org_unit_id' => $betaOrg->id,
                'job_position_id' => $this->jobPosition($tenant)->id,
                'job_level_id' => null,
                'grade_id' => null,
                'manager_employee_id' => null,
                'reason' => 'Cross tenant',
            ], $this->adminMembership);
            $this->fail('Cross-tenant assignment should fail.');
        } catch (ValidationException) {
            // expected: tenant-scoped reference validation fails before writes
        } finally {
            TenantContext::clear();
        }

        TenantContext::runWithoutTenant(function () use ($old): void {
            $this->assertNull(
                EmploymentAssignment::query()->whereKey($old->id)->firstOrFail()->effective_to,
            );
        });
    }

    public function test_invitation_create_resend_and_revoke(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-INV']);
        [$user, $membership] = $this->makeMember($this->tenant, 'Employee', $employee, 'invited');

        $this->post(route('employees.invitations.store', $employee), [
            'email' => $user->email,
        ])->assertRedirect(route('employees.show', $employee));

        $invitation = TenantContext::runWithoutTenant(
            fn (): Invitation => Invitation::query()->where('membership_id', $membership->id)->firstOrFail(),
        );
        $firstHash = $invitation->token_hash;

        $this->post(route('employees.invitations.store', $employee), [
            'email' => $user->email,
            'resend' => '1',
        ])->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(function () use ($invitation, $firstHash): void {
            $refreshed = Invitation::query()->whereKey($invitation->id)->firstOrFail();
            $this->assertNotSame($firstHash, $refreshed->token_hash);
            $this->assertSame('invited', $refreshed->status);
        });

        $this->post(route('employees.invitations.revoke', ['employee' => $employee, 'invitation' => $invitation]))
            ->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame('revoked', Invitation::query()->whereKey($invitation->id)->value('status')),
        );
    }

    public function test_invite_to_active_membership_is_a_conflict(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-ACTIVEINV']);
        [$user] = $this->makeMember($this->tenant, 'Employee', $employee, 'active');

        $this->post(route('employees.invitations.store', $employee), [
            'email' => $user->email,
        ])->assertStatus(409);

        $this->assertSame(0, TenantContext::runWithoutTenant(fn (): int => Invitation::query()->count()));
    }

    public function test_manager_and_employee_cannot_mutate_employee_records(): void
    {
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-DENY']);
        $this->assignment($employee);

        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager', $employee);
        $this->loginAs($managerUser, $managerMembership, $this->tenant);

        $this->patch(route('employees.update', $employee), $this->updatePayload($employee))->assertForbidden();
        $this->post(route('employees.assignments.store', $employee), ['version' => 1])->assertForbidden();
        $this->post(route('employees.archive', $employee), ['version' => 1])->assertForbidden();

        $selfEmployee = $this->employee($this->tenant, ['employee_number' => 'EMP-DENY-SELF']);
        $this->assignment($selfEmployee);
        [$selfUser, $selfMembership] = $this->makeMember($this->tenant, 'Employee', $selfEmployee);
        $this->loginAs($selfUser, $selfMembership, $this->tenant);
        $this->patch(route('employees.update', $selfEmployee), $this->updatePayload($selfEmployee))->assertForbidden();
    }

    public function test_terminated_employee_cannot_be_edited_or_reassigned(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, [
            'employee_number' => 'EMP-TERM',
            'status' => 'terminated',
            'end_date' => $this->today(),
        ]);

        $this->patch(route('employees.update', $employee), $this->updatePayload($employee))->assertForbidden();
        $this->post(route('employees.assignments.store', $employee), ['version' => 1])->assertForbidden();
    }

    public function test_cross_tenant_or_absent_mutations_return_404(): void
    {
        $this->loginAdmin();
        $beta = $this->makeTenant('Tenant Beta');
        $betaEmployee = $this->employee($beta, ['employee_number' => 'BETA-MUT']);
        $absent = '01JQZ00000000000000000000';

        $this->patch(route('employees.update', $betaEmployee), [])->assertNotFound();
        $this->post(route('employees.archive', $betaEmployee), [])->assertNotFound();
        $this->post(route('employees.assignments.store', $betaEmployee), [])->assertNotFound();
        $this->post(route('employees.invitations.store', $betaEmployee), [])->assertNotFound();

        $this->patch(route('employees.update', $absent), [])->assertNotFound();

        $denied = TenantContext::runWithoutTenant(
            fn (): int => AuditEvent::query()->where('action', 'employee.access.denied')->count(),
        );
        $this->assertGreaterThanOrEqual(1, $denied);
    }

    public function test_assignment_rejects_archived_and_ineffective_masters(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-REFCHECK']);
        $this->assignment($employee);
        $job = $this->jobPosition($this->tenant);
        $tomorrow = $this->tomorrow();

        $archivedOrg = $this->orgUnit($this->tenant);
        $archivedOrg->forceFill(['archived_at' => now()])->save();
        $this->from(route('employees.show', $employee))
            ->post(route('employees.assignments.store', $employee), [
                'version' => 1,
                'effective_from' => $tomorrow,
                'org_unit_id' => $archivedOrg->id,
                'job_position_id' => $job->id,
                'reason' => 'Archived org',
            ])
            ->assertRedirect(route('employees.show', $employee))
            ->assertSessionHasErrors('org_unit_id');

        $futureOrg = $this->orgUnit($this->tenant, ['effective_from' => now('Asia/Jakarta')->addDays(30)->toDateString()]);
        $this->from(route('employees.show', $employee))
            ->post(route('employees.assignments.store', $employee), [
                'version' => 1,
                'effective_from' => $tomorrow,
                'org_unit_id' => $futureOrg->id,
                'job_position_id' => $job->id,
                'reason' => 'Ineffective org',
            ])
            ->assertSessionHasErrors('org_unit_id');

        $archivedJob = $this->jobPosition($this->tenant);
        $archivedJob->forceFill(['archived_at' => now()])->save();
        $this->from(route('employees.show', $employee))
            ->post(route('employees.assignments.store', $employee), [
                'version' => 1,
                'effective_from' => $tomorrow,
                'org_unit_id' => $this->orgUnit($this->tenant)->id,
                'job_position_id' => $archivedJob->id,
                'reason' => 'Archived job',
            ])
            ->assertSessionHasErrors('job_position_id');

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame(1, EmploymentAssignment::query()->where('employee_id', $employee->id)->count()),
        );
    }

    public function test_invitation_email_must_match_the_account_email(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-INVBIND']);
        [$user, $membership] = $this->makeMember($this->tenant, 'Employee', $employee, 'invited');

        $this->post(route('employees.invitations.store', $employee), [
            'email' => 'attacker@example.invalid',
        ])->assertStatus(409);

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame(0, Invitation::query()->where('membership_id', $membership->id)->count()),
        );

        $this->post(route('employees.invitations.store', $employee), [
            'email' => $user->email,
        ])->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(function () use ($membership, $user): void {
            $this->assertDatabaseHas('invitations', [
                'membership_id' => $membership->id,
                'email' => $user->email,
                'status' => 'invited',
            ]);
        });
    }

    public function test_validation_errors_are_exposed_to_detail_forms(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-FORMERR']);
        $this->assignment($employee);

        $this->from(route('employees.show', $employee))
            ->post(route('employees.archive', $employee), []);

        $archiveView = $this->get(route('employees.show', $employee));
        $archiveView->assertOk();
        $archiveErrors = $archiveView->viewData('forms')['archive']['errors'];
        $this->assertArrayHasKey('reason', $archiveErrors);
        $this->assertArrayHasKey('effective_date', $archiveErrors);
        $this->assertArrayHasKey('confirm', $archiveErrors);

        $this->from(route('employees.show', $employee))
            ->post(route('employees.assignments.store', $employee), []);

        $assignmentView = $this->get(route('employees.show', $employee));
        $assignmentErrors = $assignmentView->viewData('forms')['assignment']['errors'];
        $this->assertArrayHasKey('version', $assignmentErrors);
        $this->assertArrayHasKey('effective_from', $assignmentErrors);

        $this->from(route('employees.show', $employee))
            ->post(route('employees.invitations.store', $employee), ['email' => 'not-an-email']);

        $inviteView = $this->get(route('employees.show', $employee));
        $this->assertArrayHasKey('email', $inviteView->viewData('forms')['invite']['errors']);
    }

    public function test_membership_model_relation_points_to_the_employee(): void
    {
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-REL']);
        [$user, $membership] = $this->makeMember($this->tenant, 'Employee', $employee);

        $this->assertSame($employee->id, $membership->employee_id);
        $this->assertTrue($membership->user->is($user));
    }
}
