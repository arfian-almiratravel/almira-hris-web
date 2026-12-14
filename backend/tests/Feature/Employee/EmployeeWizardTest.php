<?php

namespace Tests\Feature\Employee;

use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\Invitation;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OutboxEvent;
use App\Models\TenantContext;
use App\Models\User;

class EmployeeWizardTest extends EmployeeTestCase
{
    public function test_wizard_requires_each_step_and_commits_atomically_with_explicit_invitation(): void
    {
        $this->loginAdmin();

        $org = $this->orgUnit($this->tenant, ['name' => 'People Ops', 'code' => 'OPS']);
        $job = $this->jobPosition($this->tenant, ['name' => 'HR Specialist', 'code' => 'HRS']);
        $level = $this->jobLevel($this->tenant, ['name' => 'Senior', 'code' => 'SEN']);
        $grade = $this->grade($this->tenant, ['name' => 'Grade 5', 'code' => 'G5']);

        // Cannot jump ahead before step 1 is complete.
        $this->get(route('employees.create.step', 3))
            ->assertRedirect(route('employees.create'));

        $this->post(route('employees.create.step.store', 1), $this->personalPayload())
            ->assertRedirect(route('employees.create.step', 2));

        $this->post(route('employees.create.step.store', 2), $this->employmentPayload($org->id, $job->id, $level->id, $grade->id))
            ->assertRedirect(route('employees.create.step', 3));

        $this->post(route('employees.create.step.store', 3), [
            'login_email' => 'ayu.wizard@example.invalid',
            'invite_now' => '1',
            'role' => 'Employee',
        ])->assertRedirect(route('employees.create.step', 4));

        $review = $this->get(route('employees.create.step', 4));
        $review->assertOk();
        $review->assertViewIs('employees.create');
        $this->assertNotNull($review->viewData('review'));
        $this->assertTrue($review->viewData('draft')['review_ready']);

        $token = (string) $review->viewData('commitToken');

        $commit = $this->post(route('employees.store'), [
            'commit_token' => $token,
            'confirm' => '1',
        ]);

        $commit->assertRedirect();

        $employee = TenantContext::runWithoutTenant(
            fn (): Employee => Employee::query()->where('employee_number', 'EMP-WIZ-1')->firstOrFail(),
        );

        $commit->assertRedirect(route('employees.show', $employee));

        TenantContext::runWithoutTenant(function () use ($employee): void {
            $this->assertDatabaseHas('employees', [
                'id' => $employee->id,
                'tenant_id' => $this->tenant->id,
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('employee_private', ['employee_id' => $employee->id]);
            $this->assertDatabaseHas('employment_assignments', [
                'employee_id' => $employee->id,
                'org_unit_name' => 'People Ops',
                'job_position_name' => 'HR Specialist',
                'job_level_name' => 'Senior',
                'grade_name' => 'Grade 5',
            ]);

            $membership = Membership::query()
                ->where('tenant_id', $this->tenant->id)
                ->where('employee_id', $employee->id)
                ->firstOrFail();

            $this->assertSame('invited', $membership->status);
            $this->assertSame(['Employee'], $membership->getRoleNames()->all());
            $this->assertDatabaseHas('users', ['id' => $membership->user_id, 'email' => 'ayu.wizard@example.invalid']);
            $this->assertDatabaseHas('invitations', [
                'membership_id' => $membership->id,
                'status' => 'invited',
                'email' => 'ayu.wizard@example.invalid',
            ]);

            $audit = AuditEvent::query()->where('action', 'employee.create')->firstOrFail();
            $this->assertSame('employee', $audit->entity_type);
            $this->assertNotContains('nik', $audit->changed_fields ?? []);
            $this->assertNotContains('email', $audit->changed_fields ?? []);

            $this->assertTrue(OutboxEvent::query()->where('event_type', 'employee.invitation.created')->exists());
        });

        // Replaying the same commit token is idempotent: no second employee.
        $this->post(route('employees.store'), [
            'commit_token' => $token,
            'confirm' => '1',
        ])->assertRedirect();

        $this->assertSame(1, TenantContext::runWithoutTenant(
            fn (): int => Employee::query()->where('employee_number', 'EMP-WIZ-1')->count(),
        ));
    }

    public function test_step_one_and_two_validation_errors_stay_on_the_step_without_records(): void
    {
        $this->loginAdmin();

        $this->from(route('employees.create'))
            ->post(route('employees.create.step.store', 1), ['birth_date' => '2999-01-01'])
            ->assertRedirect(route('employees.create'))
            ->assertSessionHasErrors(['full_name', 'birth_date']);

        $this->assertSame(0, TenantContext::runWithoutTenant(fn (): int => Employee::query()->count()));
    }

    public function test_duplicate_employee_number_is_rejected_per_tenant(): void
    {
        $this->loginAdmin();

        $existing = $this->employee($this->tenant, ['employee_number' => 'EMP-DUP']);
        $org = $this->orgUnit($this->tenant);
        $job = $this->jobPosition($this->tenant);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload());
        $this->from(route('employees.create.step', 2))
            ->post(route('employees.create.step.store', 2), $this->employmentPayload($org->id, $job->id, employeeNumber: 'EMP-DUP'))
            ->assertRedirect(route('employees.create.step', 2))
            ->assertSessionHasErrors('employee_number');

        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => Employee::query()->count()));
        $this->assertSame('EMP-DUP', $existing->employee_number);
    }

    public function test_employee_number_is_case_insensitively_unique(): void
    {
        $this->loginAdmin();

        $this->employee($this->tenant, ['employee_number' => 'EMP-CASE']);
        $org = $this->orgUnit($this->tenant);
        $job = $this->jobPosition($this->tenant);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload());
        $this->from(route('employees.create.step', 2))
            ->post(route('employees.create.step.store', 2), $this->employmentPayload($org->id, $job->id, employeeNumber: 'emp-case'))
            ->assertSessionHasErrors('employee_number');
    }

    public function test_login_email_conflicts_and_existing_global_user_reuse(): void
    {
        $this->loginAdmin();

        [$existingUser] = $this->makeMember($this->tenant, 'Employee', null, 'invited');
        $org = $this->orgUnit($this->tenant);
        $job = $this->jobPosition($this->tenant);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload(['full_name' => 'Conflict Person']));
        $this->post(route('employees.create.step.store', 2), $this->employmentPayload($org->id, $job->id, employeeNumber: 'EMP-CONFLICT'));

        // Same tenant membership already exists -> 302 + login_email error.
        $this->from(route('employees.create.step', 3))
            ->post(route('employees.create.step.store', 3), [
                'login_email' => $existingUser->email,
                'invite_now' => '0',
            ])
            ->assertRedirect(route('employees.create.step', 3))
            ->assertSessionHasErrors('login_email');

        $this->assertSame(0, TenantContext::runWithoutTenant(
            fn (): int => Employee::query()->where('employee_number', 'EMP-CONFLICT')->count(),
        ));

        // Reuse a global user that has no membership in this tenant.
        $globalUser = User::factory()->create(['email' => 'reuse.me@example.invalid']);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload(['full_name' => 'Reuse Person']));
        $this->post(route('employees.create.step.store', 2), $this->employmentPayload($org->id, $job->id, employeeNumber: 'EMP-REUSE'));
        $this->post(route('employees.create.step.store', 3), [
            'login_email' => $globalUser->email,
            'invite_now' => '0',
        ])->assertRedirect(route('employees.create.step', 4));

        $review = $this->get(route('employees.create.step', 4));
        $token = (string) $review->viewData('commitToken');

        $this->post(route('employees.store'), ['commit_token' => $token, 'confirm' => '1'])->assertRedirect();

        TenantContext::runWithoutTenant(function () use ($globalUser): void {
            $this->assertSame(1, User::query()->where('email', $globalUser->email)->count());
            $this->assertDatabaseHas('memberships', [
                'tenant_id' => $this->tenant->id,
                'user_id' => $globalUser->id,
                'status' => 'invited',
            ]);
            $this->assertDatabaseMissing('invitations', ['email' => $globalUser->email]);
        });
    }

    public function test_invite_is_never_automatic_when_invite_now_is_false(): void
    {
        $this->loginAdmin();

        $org = $this->orgUnit($this->tenant);
        $job = $this->jobPosition($this->tenant);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload());
        $this->post(route('employees.create.step.store', 2), $this->employmentPayload($org->id, $job->id, employeeNumber: 'EMP-NOINV'));
        $this->post(route('employees.create.step.store', 3), [
            'login_email' => 'no.invite@example.invalid',
            'invite_now' => '0',
        ]);

        $review = $this->get(route('employees.create.step', 4));
        $token = (string) $review->viewData('commitToken');

        $this->post(route('employees.store'), ['commit_token' => $token, 'confirm' => '1'])->assertRedirect();

        TenantContext::runWithoutTenant(function (): void {
            $employee = Employee::query()->where('employee_number', 'EMP-NOINV')->firstOrFail();
            $membership = Membership::query()->where('employee_id', $employee->id)->firstOrFail();

            $this->assertSame('invited', $membership->status);
            $this->assertSame(0, Invitation::query()->where('membership_id', $membership->id)->count());
        });
    }

    public function test_commit_rolls_back_when_a_referenced_master_was_archived_after_step_two(): void
    {
        $this->loginAdmin();

        $org = $this->orgUnit($this->tenant);
        $job = $this->jobPosition($this->tenant);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload());
        $this->post(route('employees.create.step.store', 2), $this->employmentPayload($org->id, $job->id, employeeNumber: 'EMP-ROLLBACK'));

        TenantContext::runWithoutTenant(fn () => JobPosition::query()->whereKey($job->id)->firstOrFail()->forceFill([
            'archived_at' => now(),
        ])->save());

        $this->post(route('employees.create.step.store', 3), [
            'login_email' => 'rollback@example.invalid',
            'invite_now' => '0',
        ]);

        $review = $this->get(route('employees.create.step', 4));
        $token = (string) $review->viewData('commitToken');

        $this->from(route('employees.create.step', 4))
            ->post(route('employees.store'), ['commit_token' => $token, 'confirm' => '1'])
            ->assertRedirect(route('employees.create.step', 2))
            ->assertSessionHasErrors('job_position_id');

        TenantContext::runWithoutTenant(function (): void {
            $this->assertDatabaseMissing('employees', ['employee_number' => 'EMP-ROLLBACK']);
            $this->assertDatabaseMissing('users', ['email' => 'rollback@example.invalid']);
            $this->assertSame(0, EmployeePrivate::query()->count());
            $this->assertSame(0, EmploymentAssignment::query()->count());
        });
    }

    public function test_step_two_rejects_archived_or_ineffective_references(): void
    {
        $this->loginAdmin();

        $archivedOrg = $this->orgUnit($this->tenant);
        $archivedOrg->forceFill(['archived_at' => now()])->save();
        $job = $this->jobPosition($this->tenant);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload());

        $this->from(route('employees.create.step', 2))
            ->post(route('employees.create.step.store', 2), $this->employmentPayload($archivedOrg->id, $job->id, employeeNumber: 'EMP-STEP2'))
            ->assertRedirect(route('employees.create.step', 2))
            ->assertSessionHasErrors('org_unit_id');

        $futureOrg = $this->orgUnit($this->tenant, ['effective_from' => now('Asia/Jakarta')->addDays(30)->toDateString()]);

        $this->from(route('employees.create.step', 2))
            ->post(route('employees.create.step.store', 2), $this->employmentPayload($futureOrg->id, $job->id, employeeNumber: 'EMP-STEP2'))
            ->assertSessionHasErrors('org_unit_id');

        $archivedJob = $this->jobPosition($this->tenant);
        $archivedJob->forceFill(['archived_at' => now()])->save();

        $this->from(route('employees.create.step', 2))
            ->post(route('employees.create.step.store', 2), $this->employmentPayload($this->orgUnit($this->tenant)->id, $archivedJob->id, employeeNumber: 'EMP-STEP2'))
            ->assertSessionHasErrors('job_position_id');

        $this->assertSame(0, TenantContext::runWithoutTenant(
            fn (): int => Employee::query()->where('employee_number', 'EMP-STEP2')->count(),
        ));
    }

    public function test_cancel_deletes_the_encrypted_draft_only(): void
    {
        $this->loginAdmin();

        $this->post(route('employees.create.step.store', 1), $this->personalPayload());

        $this->assertNotNull(session('employees.create.draft.'.$this->adminMembership->id));

        $this->delete(route('employees.create.cancel'))
            ->assertRedirect(route('employees.index'));

        $this->assertNull(session('employees.create.draft.'.$this->adminMembership->id));
        $this->assertSame(0, TenantContext::runWithoutTenant(fn (): int => Employee::query()->count()));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function personalPayload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Ayu Wizard',
            'birth_date' => '1990-01-02',
            'birth_place' => 'Bandung',
            'gender' => 'female',
            'marital_status' => 'single',
            'religion' => 'islam',
            'nik' => '1234567890123456',
            'npwp' => '123456789012345',
            'phone' => '+62 812-0000-0001',
            'personal_email' => 'ayu.personal@example.invalid',
            'address' => 'Jalan Sintetis No. 1',
            'emergency_contact_name' => 'Sari Sintetis',
            'emergency_contact_phone' => '+62 812-0000-0002',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function employmentPayload(
        string $orgUnitId,
        string $jobPositionId,
        ?string $jobLevelId = null,
        ?string $gradeId = null,
        string $employeeNumber = 'EMP-WIZ-1',
    ): array {
        return [
            'employee_number' => $employeeNumber,
            'join_date' => '2025-01-06',
            'status' => 'active',
            'org_unit_id' => $orgUnitId,
            'job_position_id' => $jobPositionId,
            'job_level_id' => $jobLevelId,
            'grade_id' => $gradeId,
            'manager_employee_id' => null,
            'effective_from' => '2025-01-06',
            'effective_to' => null,
        ];
    }
}
