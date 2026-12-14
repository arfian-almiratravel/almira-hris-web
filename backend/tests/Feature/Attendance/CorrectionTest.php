<?php

namespace Tests\Feature\Attendance;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalRequestContext;
use App\Domain\Approval\Exceptions\SelfApprovalException;
use App\Domain\Attendance\Exceptions\CorrectionLockedAtApprovalException;
use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class CorrectionTest extends AttendanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_correction_submit_requires_reason_and_is_atomic_with_approval_instance(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $manager] = $this->employeeAndManager('Tenant Correction Atomic');
        $this->attendanceRule($tenant);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $payload = [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'new_clock_out_at' => '2026-12-13T17:00',
            'reason' => 'Lupa clock in karena perangkat bermasalah.',
            'client_event_id' => (string) Str::uuid(),
        ];

        $this->post(route('attendance.corrections.store'), array_merge($payload, [
            'reason' => '',
        ]))->assertSessionHasErrors('reason');

        $this->assertSame(0, AttendanceCorrection::withoutGlobalScopes()->count());

        $response = $this->post(route('attendance.corrections.store'), $payload);
        $response->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(AttendanceCorrection::STATUS_SUBMITTED, $correction->status);
        $this->assertSame($employee->id, $correction->employee_id);
        $this->assertSame($employeeMembership->id, $correction->requested_by_membership_id);

        $instance = ApprovalInstance::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('approvable_type', 'attendance_correction')->firstOrFail();
        $this->assertSame($correction->id, $instance->approvable_id);
        $this->assertSame($manager->id, $instance->resolved_approver_membership_id);
        $this->assertSame(1, OutboxEvent::withoutGlobalScopes()->where('event_type', 'attendance.correction.submitted')->count());
    }

    public function test_locked_period_rejects_direct_correction_post(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership] = $this->employeeAndManager('Tenant Locked Correction', withManager: false);
        $this->attendanceRule($tenant, 'role', 'HR');
        $this->makeMember($tenant, 'HR');
        $this->makeLock($tenant, $this->makeMember($tenant, 'HR')[1], '2026-12-01');

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $response = $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Koreksi ke periode terkunci.',
            'client_event_id' => (string) Str::uuid(),
        ]);
        $response->assertStatus(409);

        $this->assertSame(0, AttendanceCorrection::withoutGlobalScopes()->count());
    }

    public function test_approved_correction_creates_new_event_and_original_is_immutable(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $manager] = $this->employeeAndManager('Tenant Correction Approve');
        $this->attendanceRule($tenant);

        $original = $this->makeEvent(
            $tenant,
            $employee,
            AttendanceEvent::TYPE_CLOCK_IN,
            '2026-12-13 00:30:00',
            '2026-12-13',
        );

        $originalOccurredAt = $original->occurred_at->toDateTimeString();

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'attendance_event_id' => $original->id,
            'correction_type' => AttendanceCorrection::TYPE_EDIT,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:05',
            'reason' => 'Jam masuk seharusnya 08:05.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();

        $this->decide($tenant, $manager, $correction, ApprovalEngine::DECISION_APPROVED, 'approve-corr-1');

        $correction->refresh();
        $this->assertSame(AttendanceCorrection::STATUS_APPLIED, $correction->status);

        $original->refresh();
        $this->assertSame($originalOccurredAt, $original->occurred_at->toDateTimeString());

        $newEvent = AttendanceEvent::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->where('source', AttendanceEvent::SOURCE_CORRECTION)
            ->firstOrFail();

        $this->assertSame($original->id, $newEvent->corrects_event_id);
        $this->assertSame('2026-12-13', $newEvent->work_date->toDateString());
        $this->assertSame('2026-12-13 01:05:00', $newEvent->occurred_at->toDateTimeString());
    }

    public function test_rejected_correction_changes_nothing_and_cancel_returns_to_draft(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $manager] = $this->employeeAndManager('Tenant Correction Reject');
        $this->attendanceRule($tenant);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Koreksi tambahan.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();

        $this->decide($tenant, $manager, $correction, ApprovalEngine::DECISION_REJECTED, 'reject-corr-1', 'Bukti tidak cukup.');

        $correction->refresh();
        $this->assertSame(AttendanceCorrection::STATUS_REJECTED, $correction->status);
        $this->assertSame(0, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('source', AttendanceEvent::SOURCE_CORRECTION)->count());
    }

    public function test_hr_cancel_returns_correction_to_draft_and_allows_edit(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership] = $this->employeeAndManager('Tenant Correction Cancel', withManager: false);
        $this->attendanceRule($tenant, 'role', 'HR');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Koreksi yang akan dibatalkan.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();

        $this->decide($tenant, $hrMembership, $correction, ApprovalEngine::DECISION_CANCELLED, 'cancel-corr-1', 'Dibatalkan untuk perbaikan.');

        $correction->refresh();
        $this->assertSame(AttendanceCorrection::STATUS_DRAFT, $correction->status);
        $this->assertSame(2, (int) $correction->version);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->patch(route('attendance.corrections.update', $correction), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:15',
            'reason' => 'Draft diperbaiki.',
            'client_event_id' => (string) Str::uuid(),
            'expected_version' => 2,
        ])->assertRedirect(route('attendance.corrections.show', $correction));

        $correction->refresh();
        $this->assertSame(AttendanceCorrection::STATUS_DRAFT, $correction->status);
        $this->assertSame(3, (int) $correction->version);
    }

    public function test_stale_version_is_409_and_cross_tenant_detail_is_404(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership] = $this->employeeAndManager('Tenant Correction Stale', withManager: false);
        $this->attendanceRule($tenant, 'role', 'HR');
        $this->makeMember($tenant, 'HR');

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Koreksi awal.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();

        // Submitted corrections are not editable (403), so force a draft first
        // via a direct fixture update for the stale-version path.
        TenantContext::runForTenant($tenant->id, function () use ($correction): void {
            $correction->forceFill(['status' => AttendanceCorrection::STATUS_DRAFT, 'version' => 2])->save();
        });

        $this->patch(route('attendance.corrections.update', $correction), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:05',
            'reason' => 'Versi lama.',
            'client_event_id' => (string) Str::uuid(),
            'expected_version' => 1,
        ])->assertStatus(409);

        $beta = $this->makeTenant('Tenant Correction Beta');
        $betaEmployee = $this->makeEmployee($beta, 'EMP-CORR-BETA', 'Beta Employee');
        $betaCorrection = TenantContext::runWithoutTenant(function () use ($beta, $betaEmployee): AttendanceCorrection {
            [$betaUser, $betaMembership] = $this->makeMember($beta, 'Employee', $betaEmployee);
            $row = new AttendanceCorrection;
            $row->forceFill([
                'tenant_id' => $beta->id,
                'employee_id' => $betaEmployee->id,
                'attendance_event_id' => null,
                'correction_type' => AttendanceCorrection::TYPE_ADD,
                'work_date' => '2026-12-13',
                'old_values' => null,
                'new_values' => ['clock_in' => '2026-12-13T01:00:00Z'],
                'reason' => 'Beta correction.',
                'status' => AttendanceCorrection::STATUS_DRAFT,
                'requested_by_membership_id' => $betaMembership->id,
                'approved_by_membership_id' => null,
                'version' => 1,
            ])->save();

            return $row;
        });

        $this->loginAs($employeeUser, $employeeMembership, $tenant);
        $this->get(route('attendance.corrections.show', $betaCorrection))->assertStatus(404);
    }

    public function test_applied_void_hides_original_from_list_clock_and_correction_form(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $manager] = $this->employeeAndManager('Tenant Correction Void View');
        $this->attendanceRule($tenant);
        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-13');
        $original = $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13');

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'attendance_event_id' => $original->id,
            'correction_type' => AttendanceCorrection::TYPE_VOID,
            'work_date' => '2026-12-13',
            'reason' => 'Event salah input.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();
        $this->decide($tenant, $manager, $correction, ApprovalEngine::DECISION_APPROVED, 'void-approve-1');

        $index = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $index->assertOk();
        $row = $index->viewData('table')['rows'][0];
        $this->assertSame('—', $row['cells']['actual']['text']);
        $this->assertSame('Tidak hadir', $row['cells']['status']['badge']['label']);

        $clock = $this->get(route('attendance.clock.show'));
        $clock->assertOk();
        $this->assertNull($clock->viewData('lastEvent'));
        $this->assertTrue($clock->viewData('can')['clock_in']);

        $form = $this->get(route('attendance.corrections.create'));
        $form->assertOk();
        $this->assertCount(0, $form->viewData('events'));
    }

    public function test_lock_after_submit_blocks_approval_and_creates_no_event(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $manager] = $this->employeeAndManager('Tenant Correction Lock After Submit');
        $this->attendanceRule($tenant);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Diajukan sebelum lock.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();
        $instance = ApprovalInstance::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('approvable_id', $correction->id)
            ->firstOrFail();

        $this->makeLock($tenant, $employeeMembership, '2026-12-01');

        $this->expectException(CorrectionLockedAtApprovalException::class);

        try {
            TenantContext::runForTenant($tenant->id, function () use ($instance, $manager): void {
                app(ApprovalEngine::class)->decide(
                    instance: $instance,
                    actor: $manager,
                    decision: ApprovalEngine::DECISION_APPROVED,
                    expectedVersion: 1,
                    idempotencyKey: 'lock-after-submit-1',
                    reason: null,
                    context: new ApprovalRequestContext(correlationId: 'lock-after-submit'),
                );
            }, $manager, 'Asia/Jakarta');
        } finally {
            $instance->refresh();
            $correction->refresh();

            $this->assertSame(ApprovalInstance::STATUS_PENDING, $instance->status);
            $this->assertSame(AttendanceCorrection::STATUS_SUBMITTED, $correction->status);
            $this->assertSame(0, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('source', AttendanceEvent::SOURCE_CORRECTION)->count());
            $this->assertSame(0, ApprovalDecision::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        }
    }

    public function test_hr_without_employee_missing_target_is_422_and_cross_tenant_target_is_404(): void
    {
        $tenant = $this->makeTenant('Tenant Correction Target');
        $other = $this->makeTenant('Tenant Correction Target Other');
        $otherEmployee = $this->makeEmployee($other, 'EMP-CORR-OTHER', 'Other Correction Target');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $this->attendanceRule($tenant, 'role', 'HR');
        $this->makeMember($tenant, 'HR');

        $this->loginAs($hrUser, $hrMembership, $tenant);

        $payload = [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'HR harus memilih karyawan.',
            'client_event_id' => (string) Str::uuid(),
        ];

        $this->post(route('attendance.corrections.store'), $payload)->assertStatus(422);
        $this->assertSame(0, AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());

        $this->post(route('attendance.corrections.store'), array_merge($payload, [
            'employee_id' => $otherEmployee->id,
        ]))->assertStatus(404);
    }

    public function test_self_approval_is_rejected_server_side(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $manager] = $this->employeeAndManager('Tenant Correction Self');
        $this->attendanceRule($tenant);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Self approval check.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $instance = ApprovalInstance::withoutGlobalScopes()->where('tenant_id', $correction->tenant_id)->where('approvable_id', $correction->id)->firstOrFail();

        TenantContext::runForTenant($tenant->id, function () use ($instance, $employeeMembership): void {
            $instance->forceFill(['resolved_approver_membership_id' => $employeeMembership->id])->save();
        });

        $this->expectException(SelfApprovalException::class);

        TenantContext::runForTenant($tenant->id, function () use ($instance, $employeeMembership): void {
            app(ApprovalEngine::class)->decide(
                instance: $instance,
                actor: $employeeMembership,
                decision: ApprovalEngine::DECISION_APPROVED,
                expectedVersion: 1,
                idempotencyKey: 'self-approval-1',
                reason: null,
                context: new ApprovalRequestContext(correlationId: 'self-corr'),
            );
        }, $employeeMembership, 'Asia/Jakarta');
    }

    /**
     * @return array{0:Tenant,1:Employee,2:User,3:Membership,4:Membership|null}
     */
    private function employeeAndManager(string $tenantName, bool $withManager = true): array
    {
        $tenant = $this->makeTenant($tenantName);
        $employee = $this->makeEmployee($tenant, 'EMP-CORR-1', 'Correction Employee');
        $managerEmployee = $this->makeEmployee($tenant, 'EMP-CORR-2', 'Manager Employee');
        $this->makeAssignment($tenant, $employee, $withManager ? $managerEmployee : null);
        $this->makeAssignment($tenant, $managerEmployee);

        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);
        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager', $managerEmployee);

        return [$tenant, $employee, $user, $membership, $withManager ? $managerMembership : null];
    }

    private function decide(
        Tenant $tenant,
        Membership $manager,
        AttendanceCorrection $correction,
        string $decision,
        string $key,
        ?string $reason = null,
    ): void {
        $instance = ApprovalInstance::withoutGlobalScopes()->where('tenant_id', $correction->tenant_id)->where('approvable_id', $correction->id)->firstOrFail();

        TenantContext::runForTenant($tenant->id, function () use ($instance, $manager, $decision, $key, $reason): void {
            $engine = app(ApprovalEngine::class);

            if ($decision === ApprovalEngine::DECISION_CANCELLED) {
                $engine->cancel(
                    instance: $instance,
                    actor: $manager,
                    expectedVersion: 1,
                    idempotencyKey: $key,
                    reason: (string) $reason,
                    context: new ApprovalRequestContext(correlationId: 'corr-'.$key),
                );

                return;
            }

            $engine->decide(
                instance: $instance,
                actor: $manager,
                decision: $decision,
                expectedVersion: 1,
                idempotencyKey: $key,
                reason: $reason,
                context: new ApprovalRequestContext(correlationId: 'corr-'.$key),
            );
        }, $manager, 'Asia/Jakarta');
    }
}
