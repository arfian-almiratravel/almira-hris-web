<?php

namespace Tests\Feature\Employee;

use App\Models\Employee;
use App\Models\Invitation;
use App\Models\TenantContext;
use App\Models\User;

/**
 * T11-integration E2E coverage for W02 (P02–P03) and W03 negative paths.
 *
 * Every test drives the production routes/controllers against real rows in
 * the test database (no fixture route, no preview controller). Existing
 * feature tests already cover the main happy paths, directory query
 * preservation, duplicate numbers, master CRUD, and optimistic locking; this
 * file fills the remaining gaps: per-step wizard validation UI/old input,
 * cross-tenant uniqueness, wizard conflicts/authorization, role-specific
 * masking, and conflict/ownership edges.
 */
class EmployeeEndToEndTest extends EmployeeTestCase
{
    public function test_wizard_step_validation_renders_error_summary_and_preserves_old_input(): void
    {
        $this->loginAdmin();

        $org = $this->orgUnit($this->tenant, ['name' => 'Unit Validasi', 'code' => 'VAL']);
        $job = $this->jobPosition($this->tenant, ['name' => 'Posisi Validasi', 'code' => 'PVAL']);

        // Step 1: required name, future birth date, invalid personal email and
        // an emergency contact name without its phone.
        $this->from(route('employees.create'))
            ->post(route('employees.create.step.store', 1), [
                'full_name' => '',
                'birth_date' => '2999-01-01',
                'birth_place' => 'Bandung "Utara" <script>alert(1)</script>',
                'address' => 'Jalan "A" <script>alert(2)</script>',
                'personal_email' => 'bukan-email',
                'emergency_contact_name' => 'Kontak Tanpa Telepon',
            ])
            ->assertRedirect(route('employees.create'));

        $stepOne = $this->get(route('employees.create'));
        $stepOne->assertOk()
            ->assertViewHas('errors', function (array $errors): bool {
                foreach (['full_name', 'birth_date', 'personal_email', 'emergency_contact_phone'] as $field) {
                    if (! isset($errors[$field])) {
                        return false;
                    }
                }

                return true;
            })
            ->assertSee('Periksa kembali isian Anda')
            ->assertSee('data-error-summary', false)
            ->assertSee('Nama lengkap wajib diisi.')
            ->assertSee('Tanggal lahir wajib dan tidak boleh di masa depan.')
            ->assertSee('Format email pribadi tidak valid.')
            ->assertSee('Telepon kontak darurat wajib jika nama diisi.')
            ->assertSee('Bandung &quot;Utara&quot; &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee('Jalan &quot;A&quot; &lt;script&gt;alert(2)&lt;/script&gt;', false)
            ->assertDontSee('Bandung "Utara" <script>alert(1)</script>', false)
            ->assertDontSee('Jalan "A" <script>alert(2)</script>', false)
            ->assertSee('value="bukan-email"', false)
            ->assertSee('value="Kontak Tanpa Telepon"', false);

        $this->assertSame(0, TenantContext::runWithoutTenant(fn (): int => Employee::query()->count()));

        // Complete step 1 successfully, then fail step 2.
        $this->post(route('employees.create.step.store', 1), $this->personalPayload())
            ->assertRedirect(route('employees.create.step', 2));

        // Step 3 cannot be opened before step 2 is complete.
        $this->get(route('employees.create.step', 4))
            ->assertRedirect(route('employees.create.step', 2))
            ->assertSessionHas('warning', 'Lengkapi langkah sebelumnya terlebih dahulu.');

        $this->from(route('employees.create.step', 2))
            ->post(route('employees.create.step.store', 2), [
                'employee_number' => 'bad number!',
                'join_date' => '',
                'status' => 'unknown',
                'org_unit_id' => '',
                'job_position_id' => '',
                'effective_from' => '',
            ])
            ->assertRedirect(route('employees.create.step', 2));

        $stepTwo = $this->get(route('employees.create.step', 2));
        $stepTwo->assertOk()
            ->assertViewHas('errors', function (array $errors): bool {
                foreach (['employee_number', 'join_date', 'status', 'org_unit_id', 'job_position_id', 'effective_from'] as $field) {
                    if (! isset($errors[$field])) {
                        return false;
                    }
                }

                return true;
            })
            ->assertSee('Periksa kembali isian Anda')
            ->assertSee('Nomor karyawan hanya boleh huruf besar, angka, titik, garis bawah, atau tanda hubung.')
            ->assertSee('Tanggal bergabung wajib diisi.')
            ->assertSee('Status karyawan tidak valid.')
            ->assertSee('Unit organisasi wajib dipilih.')
            ->assertSee('Jabatan wajib dipilih.')
            ->assertSee('value="bad number!"', false);

        $draft = session('employees.create.draft.'.$this->adminMembership->id);
        $this->assertIsString($draft);

        // Save step 2, then fail step 3 with an invalid login email.
        $this->post(route('employees.create.step.store', 2), $this->employmentPayload($org->id, $job->id, employeeNumber: 'EMP-VALIDASI'))
            ->assertRedirect(route('employees.create.step', 3));

        $this->from(route('employees.create.step', 3))
            ->post(route('employees.create.step.store', 3), [
                'login_email' => 'bukan-email',
                'invite_now' => '1',
            ])
            ->assertRedirect(route('employees.create.step', 3));

        $stepThree = $this->get(route('employees.create.step', 3));
        $stepThree->assertOk()
            ->assertViewHas('errors', fn (array $errors): bool => isset($errors['login_email']))
            ->assertSee('Periksa kembali isian Anda')
            ->assertSee('Email login belum dapat digunakan.')
            ->assertSee('Email login wajib dan valid.')
            ->assertSee('value="bukan-email"', false);
        $this->assertSame('Ayu Wizard', $stepThree->viewData('old')['full_name'] ?? null);
        $this->assertSame('EMP-VALIDASI', $stepThree->viewData('old')['employee_number'] ?? null);

        TenantContext::runWithoutTenant(function (): void {
            $this->assertSame(0, Employee::query()->count());
            $this->assertSame(0, User::query()->where('email', 'bukan-email')->count());
        });
    }

    public function test_unchecking_invite_now_on_failed_step_three_is_preserved(): void
    {
        $this->loginAdmin();

        $org = $this->orgUnit($this->tenant);
        $job = $this->jobPosition($this->tenant);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload())
            ->assertRedirect(route('employees.create.step', 2));
        $this->post(route('employees.create.step.store', 2), $this->employmentPayload(
            $org->id,
            $job->id,
            employeeNumber: 'EMP-CHECKBOX',
        ))->assertRedirect(route('employees.create.step', 3));

        // Save step 3 with invite_now=true into the draft.
        $this->post(route('employees.create.step.store', 3), [
            'login_email' => 'checkbox.flow@example.invalid',
            'invite_now' => '1',
            'role' => 'Employee',
        ])->assertRedirect(route('employees.create.step', 4));

        $checked = $this->get(route('employees.create.step', 3));
        $checked->assertOk();
        $this->assertMatchesRegularExpression('/id="invite_now"[^>]*\bchecked\b/s', (string) $checked->getContent());

        // Go back to step 3, uncheck invite_now, and fail validation: the view
        // must not revive the draft's earlier invite_now=true.
        $this->from(route('employees.create.step', 3))
            ->post(route('employees.create.step.store', 3), [
                'login_email' => 'bukan-email',
                'role' => 'Employee',
            ])
            ->assertRedirect(route('employees.create.step', 3));

        $unchecked = $this->get(route('employees.create.step', 3));
        $unchecked->assertOk()
            ->assertViewHas('old', fn (array $old): bool => ($old['invite_now'] ?? null) === false)
            ->assertSee('Periksa kembali isian Anda');

        $this->assertDoesNotMatchRegularExpression(
            '/id="invite_now"[^>]*\bchecked\b/s',
            (string) $unchecked->getContent(),
        );

        TenantContext::runWithoutTenant(function (): void {
            $this->assertSame(0, Employee::query()->where('employee_number', 'EMP-CHECKBOX')->count());
        });
    }

    public function test_wizard_review_summary_requires_confirmation_and_flashes_success(): void
    {
        $this->loginAdmin();

        $org = $this->orgUnit($this->tenant, ['name' => 'People Ops', 'code' => 'OPS']);
        $job = $this->jobPosition($this->tenant, ['name' => 'HR Specialist', 'code' => 'HRS']);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload([
            'full_name' => 'Ringkasan Sintetis',
            'nik' => '3171012345678901',
            'npwp' => '0987654321098765',
        ]))->assertRedirect(route('employees.create.step', 2));

        $this->post(route('employees.create.step.store', 2), $this->employmentPayload(
            $org->id,
            $job->id,
            employeeNumber: 'EMP-REVIEW',
        ))->assertRedirect(route('employees.create.step', 3));

        $this->post(route('employees.create.step.store', 3), [
            'login_email' => 'review.sintetis@example.invalid',
            'invite_now' => '0',
        ])->assertRedirect(route('employees.create.step', 4));

        $review = $this->get(route('employees.create.step', 4));
        $review->assertOk()
            ->assertViewIs('employees.create')
            ->assertSee('Review &amp; simpan', false)
            ->assertSee('Ringkasan Sintetis')
            ->assertSee('People Ops')
            ->assertSee('HR Specialist')
            ->assertSee('02-01-1990')
            ->assertSee('review.sintetis@example.invalid')
            ->assertSee('3171012345678901');

        $sections = $review->viewData('review')['sections'];
        $labels = collect($sections)->flatMap(fn (array $section): array => collect($section['items'])->pluck('label')->all())->all();
        $this->assertContains('Nama lengkap', $labels);
        $this->assertContains('Nomor karyawan', $labels);
        $this->assertContains('Email login', $labels);

        $token = (string) $review->viewData('commitToken');

        // Commit without checking the confirmation box returns to step 4 with
        // the error summary and creates nothing.
        $this->from(route('employees.create.step', 4))
            ->post(route('employees.store'), ['commit_token' => $token])
            ->assertRedirect(route('employees.create.step', 4));

        $this->get(route('employees.create.step', 4))
            ->assertOk()
            ->assertViewHas('errors', fn (array $errors): bool => isset($errors['confirm']))
            ->assertSee('Periksa kembali isian Anda')
            ->assertSee('Konfirmasi wajib dicentang.');

        TenantContext::runWithoutTenant(function (): void {
            $this->assertSame(0, Employee::query()->where('employee_number', 'EMP-REVIEW')->count());
        });

        $commit = $this->post(route('employees.store'), [
            'commit_token' => $token,
            'confirm' => '1',
        ]);

        $employee = TenantContext::runWithoutTenant(
            fn (): Employee => Employee::query()->where('employee_number', 'EMP-REVIEW')->firstOrFail(),
        );

        $commit->assertRedirect(route('employees.show', $employee))
            ->assertSessionHas('status', ['Karyawan berhasil dibuat.']);
    }

    public function test_employee_number_may_repeat_in_another_tenant(): void
    {
        $this->loginAdmin();
        $alphaEmployee = $this->employee($this->tenant, ['employee_number' => 'EMP-SHARED']);

        $beta = $this->makeTenant('Tenant Beta');
        [$betaAdmin, $betaMembership] = $this->makeMember($beta, 'Admin');
        $betaOrg = $this->orgUnit($beta, ['name' => 'Beta Unit', 'code' => 'BETA']);
        $betaJob = $this->jobPosition($beta, ['name' => 'Beta Job', 'code' => 'BJOB']);

        $this->loginAs($betaAdmin, $betaMembership, $beta);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload([
            'full_name' => 'Beta Person',
        ]))->assertRedirect(route('employees.create.step', 2));

        $this->post(route('employees.create.step.store', 2), $this->employmentPayload(
            $betaOrg->id,
            $betaJob->id,
            employeeNumber: 'EMP-SHARED',
        ))->assertRedirect(route('employees.create.step', 3));

        $this->post(route('employees.create.step.store', 3), [
            'login_email' => 'beta.person@example.invalid',
            'invite_now' => '0',
        ])->assertRedirect(route('employees.create.step', 4));

        $review = $this->get(route('employees.create.step', 4));
        $token = (string) $review->viewData('commitToken');

        $this->post(route('employees.store'), ['commit_token' => $token, 'confirm' => '1'])
            ->assertRedirect();

        TenantContext::runWithoutTenant(function () use ($alphaEmployee, $beta): void {
            $this->assertSame(1, Employee::query()->whereKey($alphaEmployee->id)->count());
            $this->assertSame(
                1,
                Employee::query()->where('tenant_id', $beta->id)->where('employee_number', 'EMP-SHARED')->count(),
            );
            $this->assertSame(2, Employee::query()->where('employee_number', 'EMP-SHARED')->count());
        });
    }

    public function test_wizard_account_conflicts_return_409_for_inactive_user_and_memberships(): void
    {
        $this->loginAdmin();

        $org = $this->orgUnit($this->tenant);
        $job = $this->jobPosition($this->tenant);

        $this->post(route('employees.create.step.store', 1), $this->personalPayload())
            ->assertRedirect(route('employees.create.step', 2));
        $this->post(route('employees.create.step.store', 2), $this->employmentPayload(
            $org->id,
            $job->id,
            employeeNumber: 'EMP-CONFLICT-409',
        ))->assertRedirect(route('employees.create.step', 3));

        [$inactiveUser] = $this->makeMember($this->tenant, 'Employee', null, 'invited', 'inactive');
        [$activeUser] = $this->makeMember($this->tenant, 'Employee', null, 'active');
        [$inactiveMembershipUser] = $this->makeMember($this->tenant, 'Employee', null, 'inactive');

        $this->post(route('employees.create.step.store', 3), [
            'login_email' => $inactiveUser->email,
            'invite_now' => '0',
        ])->assertStatus(409)->assertSee('Akun global nonaktif; aktifkan lewat T06.');

        $this->post(route('employees.create.step.store', 3), [
            'login_email' => $activeUser->email,
            'invite_now' => '0',
        ])->assertStatus(409)->assertSee('Karyawan sudah memiliki akun aktif.');

        $this->post(route('employees.create.step.store', 3), [
            'login_email' => $inactiveMembershipUser->email,
            'invite_now' => '0',
        ])->assertStatus(409)->assertSee('Membership nonaktif; aktifkan lewat T06.');

        // The draft is still on step 2 completion; nothing was committed.
        $this->get(route('employees.create.step', 3))->assertOk();
        TenantContext::runWithoutTenant(function (): void {
            $this->assertSame(0, Employee::query()->where('employee_number', 'EMP-CONFLICT-409')->count());
        });
    }

    public function test_manager_and_employee_are_denied_wizard_and_invitation_mutations(): void
    {
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-DENY-E2E']);
        $this->assignment($employee);
        [$user, $membership] = $this->makeMember($this->tenant, 'Employee', $employee, 'invited');
        $invitation = TenantContext::runWithoutTenant(fn (): Invitation => Invitation::factory()->create([
            'tenant_id' => $this->tenant->id,
            'membership_id' => $membership->id,
            'email' => $user->email,
            'status' => 'invited',
        ]));

        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager');
        $this->loginAs($managerUser, $managerMembership, $this->tenant);

        $this->get(route('employees.create'))->assertForbidden();
        $this->get(route('employees.create.step', 2))->assertForbidden();
        $this->post(route('employees.create.step.store', 1), $this->personalPayload())->assertForbidden();
        $this->post(route('employees.store'), ['commit_token' => 'x', 'confirm' => '1'])->assertForbidden();
        $this->delete(route('employees.create.cancel'))->assertForbidden();
        $this->post(route('employees.invitations.store', $employee), ['email' => $user->email])->assertForbidden();
        $this->post(route('employees.invitations.revoke', [
            'employee' => $employee,
            'invitation' => $invitation,
        ]))->assertForbidden();
        $this->get(route('employees.show', $employee))->assertForbidden();

        $selfEmployee = $this->employee($this->tenant, ['employee_number' => 'EMP-DENY-SELF-E2E']);
        [$employeeUser, $employeeMembership] = $this->makeMember($this->tenant, 'Employee', $selfEmployee);
        $this->loginAs($employeeUser, $employeeMembership, $this->tenant);

        $this->get(route('employees.create'))->assertForbidden();
        $this->post(route('employees.invitations.store', $employee), ['email' => $employeeUser->email])->assertForbidden();
        $this->post(route('employees.invitations.revoke', [
            'employee' => $employee,
            'invitation' => $invitation,
        ]))->assertForbidden();
        $this->get(route('employees.show', $selfEmployee))->assertOk();
        $this->get(route('employees.show', $employee))->assertForbidden();

        [$auditorUser, $auditorMembership] = $this->makeMember($this->tenant, 'Auditor');
        $this->loginAs($auditorUser, $auditorMembership, $this->tenant);
        $this->get(route('employees.show', $employee))->assertForbidden();
    }

    public function test_detail_and_directory_masking_by_role_with_no_payroll_fields(): void
    {
        $private = [
            'birth_date' => '1988-07-09',
            'birth_place' => 'Surabaya',
            'nik_encrypted' => '3171012345678901',
            'npwp_encrypted' => '0987654321098765',
            'phone' => '+62 811-5555-0001',
            'email' => 'pribadi.target@example.invalid',
            'address' => 'Jalan Privat Nomor 17',
            'emergency_contact' => ['name' => 'Kontak Sintetis', 'phone' => '+62 811-5555-0002'],
        ];

        $manager = $this->employee($this->tenant, ['employee_number' => 'EMP-MGR-MASK', 'full_name' => 'Manager Masking']);
        $target = $this->employee($this->tenant, ['employee_number' => 'EMP-TARGET-MASK', 'full_name' => 'Target Sensitif']);
        $unrelated = $this->employee($this->tenant, ['employee_number' => 'EMP-OTHER-MASK', 'full_name' => 'Orang Lain']);

        $this->assignment($manager);
        $this->assignment($target, [], $manager);
        $this->assignment($unrelated);
        $this->employeePrivate($target, $private);
        [$targetUser, $targetMembership] = $this->makeMember($this->tenant, 'Employee', $target, 'active');

        // HR sees the full private block and account, never payroll fields.
        [$hrUser, $hrMembership] = $this->makeMember($this->tenant, 'HR');
        $this->loginAs($hrUser, $hrMembership, $this->tenant);

        $hrView = $this->get(route('employees.show', $target));
        $hrView->assertOk();
        $hrDetail = $hrView->viewData('employee');
        $this->assertSame('3171012345678901', $hrDetail['private']['nik']['value']);
        $this->assertFalse($hrDetail['private']['nik']['masked']);
        $this->assertSame('0987654321098765', $hrDetail['private']['npwp']['value']);
        $this->assertSame('Jalan Privat Nomor 17', $hrDetail['private']['address']);
        $this->assertSame('Kontak Sintetis', $hrDetail['private']['emergency_contact']['name']);
        $this->assertSame($targetUser->email, $hrView->viewData('account')['login_email']);
        $hrView->assertSee('3171012345678901')
            ->assertSee('0987654321098765')
            ->assertSee('Jalan Privat Nomor 17')
            ->assertSee('Kontak Sintetis')
            ->assertDontSee('salary', false)
            ->assertDontSee('payroll', false)
            ->assertDontSee('nomor rekening', false)
            ->assertDontSee('kompensasi', false);
        $this->assertNoPayrollKeys($hrDetail);

        $hrDirectory = $this->get(route('employees.index'));
        $hrDirectory->assertOk()
            ->assertDontSee('3171012345678901')
            ->assertDontSee('0987654321098765')
            ->assertDontSee('Jalan Privat Nomor 17')
            ->assertDontSee('pribadi.target@example.invalid');

        // Manager sees chain of command data only; private key is absent.
        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager', $manager);
        $this->loginAs($managerUser, $managerMembership, $this->tenant);

        $managerView = $this->get(route('employees.show', $target));
        $managerView->assertOk();
        $managerDetail = $managerView->viewData('employee');
        $this->assertArrayNotHasKey('private', $managerDetail);
        $this->assertNull($managerView->viewData('account'));
        $this->assertFalse($managerView->viewData('can')['update']);
        $this->assertFalse($managerView->viewData('can')['archive']);
        $this->assertFalse($managerView->viewData('can')['assign']);
        $this->assertFalse($managerView->viewData('can')['invite']);
        $managerView->assertSee('Target Sensitif')
            ->assertSee('EMP-TARGET-MASK')
            ->assertDontSee('3171012345678901')
            ->assertDontSee('0987654321098765')
            ->assertDontSee('Jalan Privat Nomor 17')
            ->assertDontSee('Kontak Sintetis')
            ->assertDontSee('pribadi.target@example.invalid')
            ->assertDontSee($targetUser->email)
            ->assertDontSee('salary', false)
            ->assertDontSee('payroll', false);

        $managerDirectory = $this->get(route('employees.index'));
        $managerDirectory->assertOk()
            ->assertDontSee('3171012345678901')
            ->assertDontSee('pribadi.target@example.invalid')
            ->assertDontSee('Jalan Privat Nomor 17');

        $this->get(route('employees.show', $unrelated))->assertForbidden();

        // Employee self sees own safe private subset; NIK/NPWP masked only.
        $this->loginAs($targetUser, $targetMembership, $this->tenant);

        $selfView = $this->get(route('employees.show', $target));
        $selfView->assertOk();
        $selfPrivate = $selfView->viewData('employee')['private'];
        $this->assertTrue($selfPrivate['nik']['masked']);
        $this->assertTrue($selfPrivate['npwp']['masked']);
        $this->assertStringEndsWith('8901', $selfPrivate['nik']['value']);
        $this->assertStringEndsWith('8765', $selfPrivate['npwp']['value']);
        $this->assertNotSame('3171012345678901', $selfPrivate['nik']['value']);
        $this->assertNotSame('0987654321098765', $selfPrivate['npwp']['value']);
        $selfView->assertSee('Jalan Privat Nomor 17')
            ->assertSee('Kontak Sintetis')
            ->assertSee('pribadi.target@example.invalid')
            ->assertSee($targetUser->email)
            ->assertDontSee('3171012345678901')
            ->assertDontSee('0987654321098765')
            ->assertDontSee('salary', false)
            ->assertDontSee('payroll', false);

        $this->get(route('employees.show', $unrelated))->assertForbidden();
        $this->get(route('employees.show', $manager))->assertForbidden();
    }

    public function test_archive_rejects_stale_version_and_future_date_without_writing(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-ARCH-E2E']);
        $this->assignment($employee);

        // Stale version -> 409, status untouched.
        $this->post(route('employees.archive', $employee), [
            'reason' => 'Resignation',
            'effective_date' => $this->today(),
            'version' => 99,
            'confirm' => '1',
        ])->assertStatus(409);

        // Future date -> 302 back with field error.
        $this->from(route('employees.show', $employee))
            ->post(route('employees.archive', $employee), [
                'reason' => 'Resignation',
                'effective_date' => $this->tomorrow(),
                'version' => 1,
                'confirm' => '1',
            ])
            ->assertRedirect(route('employees.show', $employee))
            ->assertSessionHasErrors('effective_date');

        TenantContext::runWithoutTenant(function () use ($employee): void {
            $fresh = Employee::query()->whereKey($employee->id)->firstOrFail();
            $this->assertSame('active', $fresh->status);
            $this->assertSame(1, (int) $fresh->version);
            $this->assertNull($fresh->end_date);
        });

        // After archiving, the terminated target is read-only for all mutations.
        $this->post(route('employees.archive', $employee), [
            'reason' => 'Resignation',
            'effective_date' => $this->today(),
            'version' => 1,
            'confirm' => '1',
        ])->assertRedirect(route('employees.index'));

        $this->post(route('employees.archive', $employee), [
            'reason' => 'Again',
            'effective_date' => $this->today(),
            'version' => 2,
            'confirm' => '1',
        ])->assertForbidden();

        $this->post(route('employees.invitations.store', $employee), [
            'email' => 'terminated@example.invalid',
        ])->assertForbidden();
    }

    public function test_assignment_rejects_past_effective_date_and_self_manager(): void
    {
        $this->loginAdmin();
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-ASSIGN-E2E']);
        $this->assignment($employee);
        $org = $this->orgUnit($this->tenant);
        $job = $this->jobPosition($this->tenant);

        $this->from(route('employees.show', $employee))
            ->post(route('employees.assignments.store', $employee), [
                'version' => 1,
                'effective_from' => $this->yesterday(),
                'org_unit_id' => $org->id,
                'job_position_id' => $job->id,
                'reason' => 'Backdated',
            ])
            ->assertRedirect(route('employees.show', $employee))
            ->assertSessionHasErrors('effective_from');

        $this->from(route('employees.show', $employee))
            ->post(route('employees.assignments.store', $employee), [
                'version' => 1,
                'effective_from' => $this->tomorrow(),
                'org_unit_id' => $org->id,
                'job_position_id' => $job->id,
                'manager_employee_id' => $employee->id,
                'reason' => 'Self manager',
            ])
            ->assertRedirect(route('employees.show', $employee))
            ->assertSessionHasErrors('manager_employee_id');

        TenantContext::runWithoutTenant(function () use ($employee): void {
            $this->assertSame(1, (int) Employee::query()->whereKey($employee->id)->value('version'));
        });
    }

    public function test_invitation_revoke_enforces_ownership_tenant_and_single_active_conflict(): void
    {
        $this->loginAdmin();

        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-OWNER']);
        [$ownerUser, $ownerMembership] = $this->makeMember($this->tenant, 'Employee', $employee, 'invited');

        $otherEmployee = $this->employee($this->tenant, ['employee_number' => 'EMP-OTHER']);
        [$otherUser, $otherMembership] = $this->makeMember($this->tenant, 'Employee', $otherEmployee, 'invited');

        $beta = $this->makeTenant('Tenant Beta');
        $betaEmployee = $this->employee($beta, ['employee_number' => 'BETA-INV']);
        [$betaUser, $betaMembership] = $this->makeMember($beta, 'Employee', $betaEmployee, 'invited');

        $this->post(route('employees.invitations.store', $employee), [
            'email' => $ownerUser->email,
        ])->assertRedirect(route('employees.show', $employee));

        $ownerInvitation = TenantContext::runWithoutTenant(
            fn (): Invitation => Invitation::query()->where('membership_id', $ownerMembership->id)->firstOrFail(),
        );

        // Detail view never exposes the stored token hash.
        $this->get(route('employees.show', $employee))
            ->assertOk()
            ->assertDontSee($ownerInvitation->token_hash);

        $otherInvitation = TenantContext::runWithoutTenant(fn (): Invitation => Invitation::factory()->create([
            'tenant_id' => $this->tenant->id,
            'membership_id' => $otherMembership->id,
            'email' => $otherUser->email,
            'status' => 'invited',
        ]));
        $betaInvitation = TenantContext::runWithoutTenant(fn (): Invitation => Invitation::factory()->create([
            'tenant_id' => $beta->id,
            'membership_id' => $betaMembership->id,
            'email' => $betaUser->email,
            'status' => 'invited',
        ]));

        // Invitation of another employee in the same tenant -> 404.
        $this->post(route('employees.invitations.revoke', [
            'employee' => $employee,
            'invitation' => $otherInvitation,
        ]))->assertNotFound();

        // Cross-tenant invitation -> 404.
        $this->post(route('employees.invitations.revoke', [
            'employee' => $employee,
            'invitation' => $betaInvitation,
        ]))->assertNotFound();

        // Revoke own invitation succeeds once, then conflicts with 409.
        $this->post(route('employees.invitations.revoke', [
            'employee' => $employee,
            'invitation' => $ownerInvitation,
        ]))->assertRedirect(route('employees.show', $employee));

        $this->post(route('employees.invitations.revoke', [
            'employee' => $employee,
            'invitation' => $ownerInvitation,
        ]))->assertStatus(409)->assertSee('Undangan tidak aktif dan tidak dapat dicabut.');

        TenantContext::runWithoutTenant(function () use ($ownerInvitation, $otherInvitation, $betaInvitation): void {
            $this->assertSame('revoked', Invitation::query()->whereKey($ownerInvitation->id)->value('status'));
            $this->assertSame('invited', Invitation::query()->whereKey($otherInvitation->id)->value('status'));
            $this->assertSame('invited', Invitation::query()->whereKey($betaInvitation->id)->value('status'));
        });
    }

    /**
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
        string $employeeNumber = 'EMP-E2E-1',
    ): array {
        return [
            'employee_number' => $employeeNumber,
            'join_date' => '2025-01-06',
            'status' => 'active',
            'org_unit_id' => $orgUnitId,
            'job_position_id' => $jobPositionId,
            'job_level_id' => null,
            'grade_id' => null,
            'manager_employee_id' => null,
            'effective_from' => '2025-01-06',
            'effective_to' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertNoPayrollKeys(array $data): void
    {
        $forbidden = ['salary', 'compensation', 'payroll', 'bank', 'bank_account', 'tax'];

        array_walk_recursive($data, function (mixed $value, int|string $key) use ($forbidden): void {
            if (is_string($key)) {
                $this->assertNotContains(strtolower($key), $forbidden, "Unexpected payroll key: {$key}");
            }
        });
    }
}
