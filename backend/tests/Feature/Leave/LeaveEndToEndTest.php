<?php

namespace Tests\Feature\Leave;

use App\Domain\Leave\LeaveQuantity;
use App\Models\ApprovalInstance;
use App\Models\ApprovalRule;
use App\Models\Employee;
use App\Models\FileObject;
use App\Models\LeaveAccount;
use App\Models\LeaveLedger;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * T14 integration: the leave screens and mutations must run against the real
 * database and domain services, never preview/mock data.
 *
 * Every flow below starts from a synthetic fixture row, drives the production
 * HTTP routes, and asserts the resulting ledger/approval/view output.
 */
class LeaveEndToEndTest extends LeaveTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_full_draft_submit_approve_cancel_flow_uses_real_db_and_ledger_once(): void
    {
        [$tenant, $employee, $user, $membership, $policy, $managerUser, $managerMembership] = $this->fixture();

        $this->loginAs($user, $membership, $tenant);

        // List and create screens render the real policy, employee and balance.
        // The balance is read through its data hook, not a loose number match.
        $indexHtml = $this->get(route('leave.index'))
            ->assertOk()
            ->assertSee('Cuti Tahunan', false)
            ->assertSee('data-balance-value="ledger"', false)
            ->getContent();
        $this->assertSame('12', $this->balanceCardValue($indexHtml, 'ledger'));

        $this->get(route('leave.create'))
            ->assertOk()
            ->assertSee('Cuti Tahunan', false)
            ->assertSee($employee->employee_number, false)
            ->assertSee('Simpan draft', false);

        // Draft create goes through the controller/service and stores the
        // attachment privately with a clean scan.
        $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-22', [
            'attachments' => [$this->fakePdf('surat-e2e.pdf')],
        ]))->assertRedirect();

        $request = LeaveRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->firstOrFail();

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->status);
        $this->assertSame('3.00', $request->quantity);

        $file = FileObject::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('owner_type', 'leave_request')
            ->where('owner_id', $request->id)
            ->firstOrFail();
        $this->assertSame(FileObject::SCAN_CLEAN, $file->scan_status);

        // The list is a query over the saved DB row, not static preview data.
        $this->get(route('leave.index'))
            ->assertOk()
            ->assertSee('Draf', false)
            ->assertSee('20-12-2026–22-12-2026', false)
            ->assertSee('Cuti Tahunan', false);

        // Draft/detail/edit screens are populated from the saved row, not a fixture.
        $editHtml = $this->get(route('leave.edit', $request))
            ->assertOk()
            ->assertSee('Edit draft cuti', false)
            ->assertSee('Keperluan keluarga.', false)
            ->assertSee('surat-e2e.pdf', false)
            ->getContent();

        // Every draft field the edit form needs is pre-filled from the row.
        $this->assertSame('2026-12-20', $this->inputValue($editHtml, 'start_date'));
        $this->assertSame('2026-12-22', $this->inputValue($editHtml, 'end_date'));
        $this->assertSame($policy->id, $this->selectedOption($editHtml, 'leave_policy_id'));
        $this->assertSame(LeaveRequest::DURATION_FULL_DAY, $this->selectedOption($editHtml, 'duration_type'));
        $this->assertNull($this->selectedOption($editHtml, 'half_day_period'));
        $this->assertSame('', $this->inputValue($editHtml, 'start_time'));
        $this->assertSame('', $this->inputValue($editHtml, 'end_time'));

        $draftHtml = $this->get(route('leave.show', $request))
            ->assertOk()
            ->assertSee('Draf', false)
            ->assertSee('Keperluan keluarga.', false)
            ->assertSee('surat-e2e.pdf', false)
            ->assertSee('Kirim pengajuan', false)
            ->getContent();
        $this->assertStringContainsString(
            route('leave.attachments.download', [$request, $file->id]),
            $draftHtml,
        );

        $this->post(route('leave.submit', $request), [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->status);
        $this->assertSame(2, $request->version);
        $this->assertSame(0, DB::table('leave_ledger')->where('leave_request_id', $request->id)->count());

        $instance = ApprovalInstance::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('approvable_type', 'leave_request')
            ->where('approvable_id', $request->id)
            ->firstOrFail();
        $this->assertSame($managerMembership->id, $instance->resolved_approver_membership_id);
        $this->assertSame(ApprovalInstance::STATUS_PENDING, $instance->status);

        // The requester detail timeline is fed by the real T12 approval instance.
        $this->get(route('leave.show', $request))
            ->assertOk()
            ->assertSee('Menunggu persetujuan', false)
            ->assertSee($managerUser->name, false);

        // The resolved manager approves through the production approval route.
        $this->loginAs($managerUser, $managerMembership, $tenant);

        $this->get(route('approvals.show', $instance))->assertOk();

        $this->post(route('approvals.approve', $instance), [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Disetujui untuk periode ini.',
        ])->assertRedirect();

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->status);

        $this->assertSame(
            1,
            LeaveLedger::withoutGlobalScopes()
                ->where('leave_request_id', $request->id)
                ->where('source_type', LeaveLedger::SOURCE_APPROVAL)
                ->count(),
        );
        $this->assertSame(
            '-3.00',
            LeaveLedger::withoutGlobalScopes()
                ->where('leave_request_id', $request->id)
                ->where('source_type', LeaveLedger::SOURCE_APPROVAL)
                ->value('delta'),
        );

        $this->loginAs($user, $membership, $tenant);

        $approvedHtml = $this->get(route('leave.show', $request))->assertOk()->getContent();
        $this->assertStringContainsString('Disetujui', $approvedHtml);
        $this->assertSame('9', $this->snapshotBalance($approvedHtml, 'Saldo ledger'));

        // Employee cancels before the leave starts: one compensating reversal.
        $cancelKey = (string) Str::uuid();
        $cancelPayload = [
            'reason' => 'Rencana perjalanan dibatalkan.',
            'expected_version' => $request->version,
            'confirm' => '1',
            'idempotency_key' => $cancelKey,
        ];

        $this->post(route('leave.cancel', $request), $cancelPayload)->assertRedirect();
        $request->refresh();

        $this->assertSame(LeaveRequest::STATUS_REVERSED, $request->status);
        $this->assertSame(
            1,
            LeaveLedger::withoutGlobalScopes()
                ->where('leave_request_id', $request->id)
                ->where('source_type', LeaveLedger::SOURCE_REVERSAL)
                ->count(),
        );
        $this->assertSame(
            2,
            LeaveLedger::withoutGlobalScopes()->where('leave_request_id', $request->id)->count(),
        );

        $reversal = LeaveLedger::withoutGlobalScopes()
            ->where('leave_request_id', $request->id)
            ->where('source_type', LeaveLedger::SOURCE_REVERSAL)
            ->firstOrFail();

        // Replaying the same key keeps one reversal; a new key is a 409.
        $this->post(route('leave.cancel', $request), $cancelPayload)->assertRedirect();
        $this->assertSame(
            1,
            LeaveLedger::withoutGlobalScopes()
                ->where('leave_request_id', $request->id)
                ->where('source_type', LeaveLedger::SOURCE_REVERSAL)
                ->count(),
        );

        $this->post(route('leave.cancel', $request), array_merge($cancelPayload, [
            'idempotency_key' => (string) Str::uuid(),
        ]))->assertStatus(409);

        $reversedHtml = $this->get(route('leave.show', $request))->assertOk()->getContent();
        $this->assertStringContainsString('Dibalik', $reversedHtml);
        $this->assertStringContainsString('Reversal saldo', $reversedHtml);
        $this->assertStringContainsString($reversal->id, $reversedHtml);
        $this->assertStringContainsString('Rencana perjalanan dibatalkan.', $reversedHtml);
        $this->assertSame('12', $this->snapshotBalance($reversedHtml, 'Saldo ledger'));
    }

    public function test_submit_conflicts_render_real_balance_and_overlap_messages(): void
    {
        // Insufficient balance: the 409 page is produced by the real service.
        $tenant = $this->makeTenant('Tenant T14 E2E Balance');
        [$employee, $user, $membership] = $this->makeEmployeeMember($tenant, 'EMP-E2E-LOW', 'E2E Low Balance');
        [$managerEmployee] = $this->makeEmployeeMember($tenant, 'EMP-E2E-MGR', 'E2E Balance Manager', 'Manager');
        $this->assignManager($tenant, $employee, $managerEmployee);
        $this->leaveRule($tenant);

        $policy = $this->makePolicy($tenant, ['default_grant' => '1.00']);
        $this->makeAccount($tenant, $employee, $policy, ['opening_balance' => '1.00', 'balance_cache' => '1.00']);

        $request = $this->draftFor($tenant, $employee, $policy, $membership);

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertStatus(409)
            ->assertSee('Saldo cuti tidak mencukupi', false);

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->refresh()->status);
        $this->assertSame(0, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $request->id)->count());
        $this->assertSame(0, DB::table('leave_ledger')->where('leave_request_id', $request->id)->count());

        // Overlap: an active request for the same employee blocks submit.
        $overlapTenant = $this->makeTenant('Tenant T14 E2E Overlap');
        [$overlapEmployee, $overlapUser, $overlapMembership] = $this->makeEmployeeMember(
            $overlapTenant,
            'EMP-E2E-OVR',
            'E2E Overlap Employee',
        );
        [$overlapManager] = $this->makeEmployeeMember(
            $overlapTenant,
            'EMP-E2E-OVR-MGR',
            'E2E Overlap Manager',
            'Manager',
        );
        $this->assignManager($overlapTenant, $overlapEmployee, $overlapManager);
        $this->leaveRule($overlapTenant);

        $overlapPolicy = $this->makePolicy($overlapTenant);
        $overlapAccount = $this->makeAccount($overlapTenant, $overlapEmployee, $overlapPolicy);

        $this->makeRequest($overlapTenant, $overlapEmployee, $overlapPolicy, $overlapAccount, $overlapMembership, $overlapMembership, [
            'status' => LeaveRequest::STATUS_APPROVED,
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-23',
            'quantity' => '3.00',
        ]);

        $overlapDraft = $this->draftFor(
            $overlapTenant,
            $overlapEmployee,
            $overlapPolicy,
            $overlapMembership,
            '2026-12-20',
            '2026-12-22',
        );

        $this->loginAs($overlapUser, $overlapMembership, $overlapTenant);

        $this->post(route('leave.submit', $overlapDraft), $this->submitPayload($overlapDraft))
            ->assertStatus(409)
            ->assertSee('Tanggal bertumpuk', false);

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $overlapDraft->refresh()->status);
    }

    public function test_invalid_and_oversized_attachments_are_rejected_before_a_draft_is_created(): void
    {
        [$tenant, , $user, $membership, $policy] = $this->fixture();

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'attachments' => [UploadedFile::fake()->create('malware.exe', 5)],
        ]))->assertSessionHasErrors('attachments.0');

        $this->assertSame(0, LeaveRequest::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(0, FileObject::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());

        $this->post(route('leave.store'), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'attachments' => [UploadedFile::fake()->create('terlalu-besar.pdf', 10241)],
        ]))->assertSessionHasErrors('attachments.0');

        $this->assertSame(0, LeaveRequest::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(0, FileObject::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_pending_scan_is_shown_disabled_and_blocks_submit(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->fixture();
        $request = $this->draftFor($tenant, $employee, $policy, $membership);
        $pending = $this->makeAttachment($tenant, $request, FileObject::SCAN_PENDING, 'menunggu-scan.pdf');

        $this->loginAs($user, $membership, $tenant);

        $this->get(route('leave.show', $request))
            ->assertOk()
            ->assertSee('Menunggu pemindaian', false)
            ->assertDontSee(route('leave.attachments.download', [$request, $pending]), false);

        $this->post(route('leave.submit', $request), $this->submitPayload($request))
            ->assertStatus(409)
            ->assertSee('Semua lampiran harus lolos pemindaian', false);

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->refresh()->status);
        $this->assertSame(0, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $request->id)->count());
    }

    public function test_cross_tenant_and_unrelated_employee_mutations_are_rejected(): void
    {
        [$tenant, $employeeA, $userA, $membershipA, $policy] = $this->fixture();
        [$employeeB, , $membershipB] = $this->makeEmployeeMember($tenant, 'EMP-E2E-B', 'E2E Karyawan B');
        $accountB = $this->makeAccount($tenant, $employeeB, $policy);
        $requestB = $this->makeRequest($tenant, $employeeB, $policy, $accountB, $membershipB, $membershipB);

        [$foreignTenant, $foreignRequest] = $this->foreignDraft();

        $this->loginAs($userA, $membershipA, $tenant);

        // Same tenant but not the requester: 403, no writes.
        $this->patch(route('leave.update', $requestB), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'expected_version' => 1,
        ]))->assertStatus(403);
        $this->post(route('leave.submit', $requestB), $this->submitPayload($requestB))->assertStatus(403);
        $this->post(route('leave.cancel', $requestB), [
            'reason' => 'Tidak berhak.',
            'expected_version' => 1,
            'confirm' => '1',
        ])->assertStatus(403);

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $requestB->refresh()->status);
        $this->assertSame(0, ApprovalInstance::withoutGlobalScopes()->where('approvable_id', $requestB->id)->count());
        $this->assertNotSame($employeeA->id, $requestB->employee_id);

        // Foreign tenant ids are not found through the tenant-scoped lookup.
        $this->patch(route('leave.update', $foreignRequest), $this->draftPayload($policy, '2026-12-20', '2026-12-21', [
            'expected_version' => 1,
        ]))->assertNotFound();
        $this->post(route('leave.submit', $foreignRequest), $this->submitPayload($foreignRequest))->assertNotFound();
        $this->post(route('leave.cancel', $foreignRequest), [
            'reason' => 'Lintas tenant.',
            'expected_version' => 1,
            'confirm' => '1',
        ])->assertNotFound();

        $this->assertSame(LeaveRequest::STATUS_DRAFT, $foreignRequest->refresh()->status);
        $this->assertNotSame($tenant->id, $foreignTenant->id);
    }

    public function test_http_self_approval_is_denied_and_writes_no_ledger(): void
    {
        $tenant = $this->makeTenant('Tenant T14 E2E Self');
        [$employee, $user, $membership] = $this->makeEmployeeMember(
            $tenant,
            'EMP-E2E-SELF',
            'E2E Self Approver',
            'Manager',
        );
        $this->leaveRule($tenant);
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);

        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
            'status' => LeaveRequest::STATUS_AWAITING,
            'submitted_at' => now(),
        ]);

        $instance = $this->approvalInstanceFor($tenant, $request, $membership);

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('approvals.approve', $instance), [
            'expected_version' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Menyetujui pengajuan sendiri.',
        ])
            ->assertStatus(403)
            ->assertSee('Self-approval', false);

        $this->assertSame(LeaveRequest::STATUS_AWAITING, $request->refresh()->status);
        $this->assertSame(0, DB::table('leave_ledger')->where('leave_request_id', $request->id)->count());
        $this->assertSame(0, DB::table('approval_decisions')->where('approval_instance_id', $instance->id)->count());
    }

    public function test_edit_form_prefills_half_day_and_hour_draft_fields(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->fixture();
        $account = $this->accountFor($tenant, $employee, $policy);

        $halfDay = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
            'start_date' => '2026-12-24',
            'end_date' => '2026-12-24',
            'duration_type' => LeaveRequest::DURATION_HALF_DAY,
            'half_day_period' => 'AM',
            'start_time' => '09:00:00',
            'end_time' => null,
            'quantity' => '0.50',
            'reason' => 'Kontrol dokter pagi.',
        ]);

        $hour = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
            'start_date' => '2026-12-28',
            'end_date' => '2026-12-28',
            'duration_type' => LeaveRequest::DURATION_HOUR,
            'half_day_period' => null,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'quantity' => '1.00',
            'reason' => 'Urusan administrasi.',
        ]);

        $this->loginAs($user, $membership, $tenant);

        // Half-day draft: dates, policy, duration, AM session and start time.
        $halfDayHtml = $this->get(route('leave.edit', $halfDay))
            ->assertOk()
            ->assertSee('Kontrol dokter pagi.', false)
            ->getContent();
        $this->assertSame('2026-12-24', $this->inputValue($halfDayHtml, 'start_date'));
        $this->assertSame('2026-12-24', $this->inputValue($halfDayHtml, 'end_date'));
        $this->assertSame($policy->id, $this->selectedOption($halfDayHtml, 'leave_policy_id'));
        $this->assertSame(LeaveRequest::DURATION_HALF_DAY, $this->selectedOption($halfDayHtml, 'duration_type'));
        $this->assertSame('AM', $this->selectedOption($halfDayHtml, 'half_day_period'));
        $this->assertSame('09:00', $this->inputValue($halfDayHtml, 'start_time'));
        $this->assertSame('', $this->inputValue($halfDayHtml, 'end_time'));

        // Hour draft: start/end times survive the DB round-trip as H:i.
        $hourHtml = $this->get(route('leave.edit', $hour))
            ->assertOk()
            ->assertSee('Urusan administrasi.', false)
            ->getContent();
        $this->assertSame('2026-12-28', $this->inputValue($hourHtml, 'start_date'));
        $this->assertSame('2026-12-28', $this->inputValue($hourHtml, 'end_date'));
        $this->assertSame($policy->id, $this->selectedOption($hourHtml, 'leave_policy_id'));
        $this->assertSame(LeaveRequest::DURATION_HOUR, $this->selectedOption($hourHtml, 'duration_type'));
        $this->assertNull($this->selectedOption($hourHtml, 'half_day_period'));
        $this->assertSame('09:00', $this->inputValue($hourHtml, 'start_time'));
        $this->assertSame('17:00', $this->inputValue($hourHtml, 'end_time'));
    }

    public function test_failed_patch_keeps_submitted_values_and_a_valid_patch_persists_them(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->fixture();
        $request = $this->draftFor($tenant, $employee, $policy, $membership);

        $this->loginAs($user, $membership, $tenant);

        // end_time before start_time fails validation: nothing is persisted.
        $invalid = $this->draftPayload($policy, '2026-12-28', '2026-12-29', [
            'draft_id' => $request->id,
            'expected_version' => 1,
            'duration_type' => LeaveRequest::DURATION_HOUR,
            'start_time' => '17:00',
            'end_time' => '09:00',
            'reason' => 'Nilai submit yang belum tersimpan.',
        ]);

        $this->from(route('leave.edit', $request))
            ->patch(route('leave.update', $request), $invalid)
            ->assertRedirect(route('leave.edit', $request))
            ->assertSessionHasErrors('end_time');

        $request->refresh();
        $this->assertSame('2026-12-20', $request->start_date->toDateString());
        $this->assertSame('2026-12-22', $request->end_date->toDateString());
        $this->assertSame(LeaveRequest::DURATION_FULL_DAY, $request->duration_type);
        $this->assertSame('Keperluan keluarga.', $request->reason);
        $this->assertSame(1, $request->version);

        // The redirect-back form shows the rejected submission, not the DB row.
        $formHtml = $this->get(route('leave.edit', $request))->assertOk()->getContent();
        $this->assertSame('2026-12-28', $this->inputValue($formHtml, 'start_date'));
        $this->assertSame('2026-12-29', $this->inputValue($formHtml, 'end_date'));
        $this->assertSame(LeaveRequest::DURATION_HOUR, $this->selectedOption($formHtml, 'duration_type'));
        $this->assertSame('17:00', $this->inputValue($formHtml, 'start_time'));
        $this->assertSame('09:00', $this->inputValue($formHtml, 'end_time'));
        $this->assertStringContainsString('Nilai submit yang belum tersimpan.', $formHtml);

        // The re-rendered form keeps the DB version for the retry and carries
        // the draft identity marker used to scope old input.
        $this->assertSame('1', $this->inputValue($formHtml, 'expected_version'));
        $this->assertSame($request->id, $this->inputValue($formHtml, 'draft_id'));

        // A corrected PATCH persists the submitted values.
        $valid = $this->draftPayload($policy, '2026-12-28', '2026-12-29', [
            'expected_version' => 1,
            'reason' => 'Rentang tanggal yang valid.',
        ]);

        $this->patch(route('leave.update', $request), $valid)
            ->assertRedirect(route('leave.show', $request));

        $request->refresh();
        $this->assertSame('2026-12-28', $request->start_date->toDateString());
        $this->assertSame('2026-12-29', $request->end_date->toDateString());
        $this->assertSame('2.00', $request->quantity);
        $this->assertSame('Rentang tanggal yang valid.', $request->reason);
        $this->assertSame(2, $request->version);
    }

    public function test_failed_submit_validation_keeps_edit_fields_prefilled_from_db(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->fixture();
        $request = $this->draftFor($tenant, $employee, $policy, $membership);

        $this->loginAs($user, $membership, $tenant);

        // The submit form posts only `expected_version` + `idempotency_key`, so
        // the flashed old input has no `draft_id`/`action`. It must not be
        // treated as draft-form prefill.
        $this->from(route('leave.edit', $request))
            ->post(route('leave.submit', $request), [
                'expected_version' => 0,
                'idempotency_key' => 'not-a-uuid',
            ])
            ->assertRedirect(route('leave.edit', $request))
            ->assertSessionHasErrors(['expected_version', 'idempotency_key']);

        $request->refresh();
        $this->assertSame(LeaveRequest::STATUS_DRAFT, $request->status);
        $this->assertSame(1, $request->version);

        $html = $this->get(route('leave.edit', $request))->assertOk()->getContent();

        // Every persisted field stays populated; a failed SUBMIT must not blank
        // the draft it refers to.
        $this->assertSame('2026-12-20', $this->inputValue($html, 'start_date'));
        $this->assertSame('2026-12-22', $this->inputValue($html, 'end_date'));
        $this->assertSame($policy->id, $this->selectedOption($html, 'leave_policy_id'));
        $this->assertSame(LeaveRequest::DURATION_FULL_DAY, $this->selectedOption($html, 'duration_type'));
        $this->assertSame(LeaveRequest::TYPE_LEAVE, $this->selectedOption($html, 'request_type'));
        $this->assertStringContainsString('Keperluan keluarga.', $html);
        $this->assertSame('1', $this->inputValue($html, 'expected_version'));
    }

    public function test_failed_patch_for_one_v1_draft_does_not_poison_another_v1_draft(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->fixture();

        $draftA = $this->draftFor($tenant, $employee, $policy, $membership, '2026-12-20', '2026-12-22');
        $draftB = $this->draftFor($tenant, $employee, $policy, $membership, '2027-01-10', '2027-01-12');

        // Both drafts start at version 1: `expected_version` alone cannot tell
        // them apart, which is exactly the poisoning scenario.
        $this->assertSame(1, $draftA->version);
        $this->assertSame(1, $draftB->version);

        $this->loginAs($user, $membership, $tenant);

        $this->from(route('leave.edit', $draftA))
            ->patch(route('leave.update', $draftA), $this->draftPayload($policy, '2026-12-30', '2026-12-31', [
                'draft_id' => $draftA->id,
                'expected_version' => 1,
                'duration_type' => LeaveRequest::DURATION_HOUR,
                'start_time' => '17:00',
                'end_time' => '09:00',
                'reason' => 'Nilai draf A yang gagal.',
            ]))
            ->assertRedirect(route('leave.edit', $draftA))
            ->assertSessionHasErrors('end_time');

        // Editing draft B (also v1) must read B's row, not A's old input/errors.
        $html = $this->get(route('leave.edit', $draftB))->assertOk()->getContent();

        $this->assertSame('2027-01-10', $this->inputValue($html, 'start_date'));
        $this->assertSame('2027-01-12', $this->inputValue($html, 'end_date'));
        $this->assertSame(LeaveRequest::DURATION_FULL_DAY, $this->selectedOption($html, 'duration_type'));
        $this->assertStringContainsString('Keperluan keluarga.', $html);
        $this->assertStringNotContainsString('Nilai draf A yang gagal.', $html);
        $this->assertStringNotContainsString('17:00', $html);
    }

    public function test_edit_ignores_stale_old_input_from_another_form(): void
    {
        [$tenant, $employee, $user, $membership, $policy] = $this->fixture();
        $request = $this->draftFor($tenant, $employee, $policy, $membership);

        $this->loginAs($user, $membership, $tenant);

        // Simulate a failed create-form POST: session old input exists but has
        // the create form's `action` and no `draft_id`, so it must not override
        // the row being edited.
        $this->withSession(['_old_input' => [
            'leave_policy_id' => $policy->id,
            'start_date' => '2027-01-05',
            'end_date' => '2027-01-06',
            'duration_type' => LeaveRequest::DURATION_FULL_DAY,
            'request_type' => LeaveRequest::TYPE_LEAVE,
            'reason' => 'Input dari form lain.',
            'action' => 'draft',
        ]]);

        $html = $this->get(route('leave.edit', $request))->assertOk()->getContent();

        $this->assertSame('2026-12-20', $this->inputValue($html, 'start_date'));
        $this->assertSame('2026-12-22', $this->inputValue($html, 'end_date'));
        $this->assertStringContainsString('Keperluan keluarga.', $html);
        $this->assertStringNotContainsString('Input dari form lain.', $html);
    }

    /**
     * Read the rendered `value` attribute of a named input.
     */
    private function inputValue(string $html, string $name): ?string
    {
        if (preg_match('/<input\b[^>]*\bname="'.preg_quote($name, '/').'"[^>]*>/s', $html, $input) !== 1) {
            return null;
        }

        return preg_match('/\bvalue="([^"]*)"/', $input[0], $value) === 1
            ? html_entity_decode($value[1])
            : null;
    }

    /**
     * Return the selected option value of a named select, or null if none.
     */
    private function selectedOption(string $html, string $selectName): ?string
    {
        if (preg_match('/<select\b[^>]*\bname="'.preg_quote($selectName, '/').'"[^>]*>(.*?)<\/select>/s', $html, $select) !== 1) {
            return null;
        }

        return preg_match('/<option\b[^>]*\bvalue="([^"]*)"[^>]*\bselected\b/', $select[1], $option) === 1
            ? html_entity_decode($option[1])
            : null;
    }

    /**
     * Read a balance value from the list screen's `data-balance-value` hook.
     */
    private function balanceCardValue(string $html, string $key): ?string
    {
        if (preg_match('/<dd\b[^>]*\bdata-balance-value="'.preg_quote($key, '/').'"[^>]*>(.*?)<\/dd>/s', $html, $match) !== 1) {
            return null;
        }

        return trim(html_entity_decode(strip_tags($match[1])));
    }

    /**
     * Read a labelled balance value from the detail screen's snapshot section.
     */
    private function snapshotBalance(string $html, string $label): ?string
    {
        if (preg_match('/<section\b[^>]*\bdata-leave-balance-snapshot\b.*?<\/section>/s', $html, $section) !== 1) {
            return null;
        }

        if (preg_match('/<dt[^>]*>'.preg_quote($label, '/').'<\/dt>\s*<dd[^>]*>(.*?)<\/dd>/s', $section[0], $match) !== 1) {
            return null;
        }

        return trim(html_entity_decode(strip_tags($match[1])));
    }

    /**
     * @return array{0: Tenant, 1: Employee, 2: User, 3: Membership, 4: LeavePolicy, 5: User, 6: Membership}
     */
    private function fixture(): array
    {
        $tenant = $this->makeTenant('Tenant T14 E2E Flow');
        [$employee, $user, $membership] = $this->makeEmployeeMember($tenant, 'EMP-E2E', 'E2E Employee');
        [$managerEmployee, $managerUser, $managerMembership] = $this->makeEmployeeMember(
            $tenant,
            'EMP-E2E-MGR',
            'E2E Manager',
            'Manager',
        );

        $this->assignManager($tenant, $employee, $managerEmployee);
        $this->leaveRule($tenant);

        $policy = $this->makePolicy($tenant);
        $this->makeAccount($tenant, $employee, $policy);

        return [$tenant, $employee, $user, $membership, $policy, $managerUser, $managerMembership];
    }

    /**
     * @return array{0: Tenant, 1: LeaveRequest}
     */
    private function foreignDraft(): array
    {
        $tenant = $this->makeTenant('Tenant T14 E2E Foreign');
        [$employee, , $membership] = $this->makeEmployeeMember($tenant, 'EMP-E2E-F', 'E2E Foreign Employee');
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);

        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership);

        return [$tenant, $request];
    }

    private function draftFor(
        Tenant $tenant,
        Employee $employee,
        LeavePolicy $policy,
        Membership $membership,
        string $start = '2026-12-20',
        string $end = '2026-12-22',
    ): LeaveRequest {
        $account = LeaveAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->where('leave_policy_id', $policy->id)
            ->first()
            ?? $this->makeAccount($tenant, $employee, $policy);

        return $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
            'start_date' => $start,
            'end_date' => $end,
            'quantity' => LeaveQuantity::fromMinor(
                LeaveQuantity::compute(LeaveRequest::DURATION_FULL_DAY, $start, $end),
            ),
        ]);
    }

    private function approvalInstanceFor(
        Tenant $tenant,
        LeaveRequest $request,
        Membership $approver,
    ): ApprovalInstance {
        $rule = ApprovalRule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('feature', 'leave')
            ->firstOrFail();

        return TenantContext::runWithoutTenant(function () use ($tenant, $request, $approver, $rule): ApprovalInstance {
            $instance = new ApprovalInstance;
            $instance->forceFill([
                'tenant_id' => $tenant->id,
                'approvable_type' => 'leave_request',
                'approvable_id' => $request->id,
                'approval_rule_id' => $rule->id,
                'approval_rule_version' => 1,
                'step_sequence' => 1,
                'resolved_approver_membership_id' => $approver->id,
                'resolved_from' => 'manager',
                'status' => ApprovalInstance::STATUS_PENDING,
                'version' => 1,
            ])->save();

            return $instance;
        });
    }
}
