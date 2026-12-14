<?php

namespace Tests\Feature\Attendance;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalRequestContext;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\PeriodLock;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * End-to-end T13 integration through the production web routes.
 *
 * Fixtures are seeded directly, then every assertion below goes through the
 * controller + presenter + Blade stack. That proves the production screens use
 * real database state (not preview fixtures) for clock, list/KPI, correction
 * lifecycle, lock/unlock, duplicate retry, and overnight work dates.
 */
class AttendanceE2ETest extends AttendanceTestCase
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

    public function test_clock_and_correction_lifecycle_renders_real_pending_applied_and_audit(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $managerMembership] = $this->employeeAndManager('Tenant T13 E2E Lifecycle');
        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-13');
        $this->attendanceRule($tenant);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $clockInPage = $this->get(route('attendance.clock.show'));
        $clockInPage->assertOk()->assertViewIs('attendance.clock');
        $this->assertSame($employee->id, $clockInPage->viewData('employee')['id']);
        $this->assertTrue($clockInPage->viewData('can')['clock_in']);
        $this->assertNotSame('', $clockInPage->viewData('clientEventId'));

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect(route('attendance.index'));

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_OUT,
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect(route('attendance.index'));

        $list = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $list->assertOk()->assertSee($employee->full_name);

        $rows = $list->viewData('table')['rows'];
        $this->assertCount(1, $rows);
        $this->assertSame('Terlambat', $rows[0]['cells']['status']['badge']['label']);
        $this->assertSame('Tidak ada', $rows[0]['cells']['correction']['badge']['label']);
        $this->assertSame(1, $list->viewData('kpi')['total']);
        $this->assertSame(1, $list->viewData('kpi')['late']);

        $form = $this->get(route('attendance.corrections.create', ['work_date' => '2026-12-13']));
        $form->assertOk()->assertViewIs('attendance.corrections.create')->assertSee($employee->full_name);
        $this->assertCount(2, $form->viewData('events'));
        $this->assertFalse($form->viewData('locked'));

        $original = AttendanceEvent::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->where('event_type', AttendanceEvent::TYPE_CLOCK_IN)
            ->firstOrFail();
        $originalOccurredAt = $original->occurred_at->toDateTimeString();

        $this->post(route('attendance.corrections.store'), [
            'attendance_event_id' => $original->id,
            'correction_type' => AttendanceCorrection::TYPE_EDIT,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Clock in seharusnya 08:00.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();

        $pending = $this->get(route('attendance.corrections.show', $correction));
        $pending->assertOk()
            ->assertViewIs('attendance.corrections.show')
            ->assertSee('Diajukan')
            ->assertSee('Menunggu approval');
        $this->assertSame(AttendanceCorrection::STATUS_SUBMITTED, $pending->viewData('correction')['status']);
        $this->assertSame(1, AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.correction.submit')->count());

        // Advance the clock so the applied correction event is definitively the
        // latest event for the work date (created_at is the tie-breaker).
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 11:00:00', 'Asia/Jakarta'));

        $this->approve($tenant, $managerMembership, $correction, 'e2e-approve-1');

        $applied = $this->get(route('attendance.corrections.show', $correction->id));
        $applied->assertOk()
            ->assertSee('Diterapkan')
            ->assertSee('Koreksi diterapkan');
        $this->assertSame(AttendanceCorrection::STATUS_APPLIED, $applied->viewData('correction')['status']);
        $this->assertSame(1, AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.correction.applied')->count());

        $original->refresh();
        $this->assertSame($originalOccurredAt, $original->occurred_at->toDateTimeString());

        $corrected = AttendanceEvent::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->where('source', AttendanceEvent::SOURCE_CORRECTION)
            ->firstOrFail();
        $this->assertSame($original->id, $corrected->corrects_event_id);

        $afterApproval = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $afterApproval->assertOk();
        $row = $afterApproval->viewData('table')['rows'][0];
        $this->assertSame('08:00 / 10:00', $row['cells']['actual']['text']);
        $this->assertSame('Tepat waktu', $row['cells']['status']['badge']['label']);
        $this->assertSame('Diterapkan', $row['cells']['correction']['badge']['label']);
        $this->assertSame('Correction', $row['cells']['source']['text']);
    }

    public function test_rejected_correction_renders_rejected_state_without_creating_an_event(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $managerMembership] = $this->employeeAndManager('Tenant T13 E2E Reject');
        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-13');
        $this->attendanceRule($tenant);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect(route('attendance.index'));

        $original = AttendanceEvent::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('employee_id', $employee->id)
            ->firstOrFail();

        $this->post(route('attendance.corrections.store'), [
            'attendance_event_id' => $original->id,
            'correction_type' => AttendanceCorrection::TYPE_EDIT,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Koreksi yang akan ditolak.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();

        $this->decide($tenant, $managerMembership, $correction, ApprovalEngine::DECISION_REJECTED, 'e2e-reject-1', 'Bukti tidak cukup.');

        $detail = $this->get(route('attendance.corrections.show', $correction->id));
        $detail->assertOk()
            ->assertSee('Ditolak')
            ->assertSee('Koreksi ditolak');
        $this->assertSame(AttendanceCorrection::STATUS_REJECTED, $detail->viewData('correction')['status']);
        $this->assertSame(1, AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.correction.rejected')->count());

        $list = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $list->assertOk();
        $row = $list->viewData('table')['rows'][0];
        $this->assertSame('Ditolak', $row['cells']['correction']['badge']['label']);
        $this->assertSame(0, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('source', AttendanceEvent::SOURCE_CORRECTION)->count());
    }

    public function test_period_lock_blocks_correction_and_unlock_restores_real_form(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership, $managerMembership] = $this->employeeAndManager('Tenant T13 E2E Lock');
        $this->attendanceRule($tenant);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->post(route('attendance.period-locks.store'), [
            'period' => '2026-12',
            'confirm' => '1',
        ])->assertRedirect(route('attendance.period-locks.index'));

        $locks = $this->get(route('attendance.period-locks.index'));
        $locks->assertOk()->assertSee('Terkunci');
        $this->assertSame('warning', $locks->viewData('table')['rows'][0]['cells']['status']['badge']['status']);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $list = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $list->assertOk()->assertSee('data-period-lock', false);
        $this->assertSame('locked', $list->viewData('periodLock')['status']);

        $lockedForm = $this->get(route('attendance.corrections.create', ['work_date' => '2026-12-13']));
        $lockedForm->assertOk()
            ->assertSee('data-correction-locked', false)
            ->assertSee('disabled aria-disabled="true"', false);
        $this->assertTrue($lockedForm->viewData('locked'));

        $lockedAttempt = $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Koreksi ke periode terkunci.',
            'client_event_id' => (string) Str::uuid(),
        ]);
        $lockedAttempt->assertStatus(409);
        // Employees cannot open the period-lock screen (403), so the retry link
        // must fall back to the attendance list.
        $this->assertSame(route('attendance.index'), $lockedAttempt->viewData('pageError')['retryHref']);

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $hrLockedAttempt = $this->post(route('attendance.corrections.store'), [
            'employee_id' => $employee->id,
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Koreksi on-behalf ke periode terkunci.',
            'client_event_id' => (string) Str::uuid(),
        ]);
        $hrLockedAttempt->assertStatus(409);
        $this->assertSame(route('attendance.period-locks.index'), $hrLockedAttempt->viewData('pageError')['retryHref']);

        $this->assertSame(0, AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());

        $lock = TenantContext::runForTenant($tenant->id, fn () => PeriodLock::query()->firstOrFail(), $hrMembership, 'Asia/Jakarta');

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->post(route('attendance.period-locks.unlock', $lock), [
            'reason' => 'Koreksi darurat disetujui.',
            'confirm' => '1',
        ])->assertRedirect(route('attendance.period-locks.index'));

        $lock->refresh();
        $this->assertSame(PeriodLock::STATUS_UNLOCKED, $lock->status);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $unlockedList = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $unlockedList->assertOk()->assertDontSee('data-period-lock', false);
        $this->assertSame('unlocked', $unlockedList->viewData('periodLock')['status']);

        $unlockedForm = $this->get(route('attendance.corrections.create', ['work_date' => '2026-12-13']));
        $unlockedForm->assertOk()
            ->assertDontSee('data-correction-locked', false)
            ->assertDontSee('disabled aria-disabled="true"', false);
        $this->assertFalse($unlockedForm->viewData('locked'));

        $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Periode sudah dibuka.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();
        $this->assertSame(AttendanceCorrection::STATUS_SUBMITTED, $correction->status);
        $this->assertSame(1, ApprovalInstance::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('approvable_id', $correction->id)->count());
    }

    public function test_correction_detail_renders_lock_branch_only_while_period_is_locked(): void
    {
        [$tenant, $employee, $employeeUser, $employeeMembership] = $this->employeeAndManager('Tenant T13 E2E Detail Lock');
        $this->attendanceRule($tenant);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Koreksi sebelum periode dikunci.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->post(route('attendance.period-locks.store'), [
            'period' => '2026-12',
            'confirm' => '1',
        ])->assertRedirect(route('attendance.period-locks.index'));

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $lockedDetail = $this->get(route('attendance.corrections.show', $correction));
        $lockedDetail->assertOk()
            ->assertViewIs('attendance.corrections.show')
            ->assertSee('data-correction-lock', false);
        $this->assertSame('locked', $lockedDetail->viewData('lock')['status']);

        $lock = TenantContext::runForTenant($tenant->id, fn () => PeriodLock::query()->firstOrFail(), $hrMembership, 'Asia/Jakarta');

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->post(route('attendance.period-locks.unlock', $lock), [
            'reason' => 'Detail perlu diperiksa ulang.',
            'confirm' => '1',
        ])->assertRedirect(route('attendance.period-locks.index'));

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $unlockedDetail = $this->get(route('attendance.corrections.show', $correction));
        $unlockedDetail->assertOk()
            ->assertViewIs('attendance.corrections.show')
            ->assertDontSee('data-correction-lock', false);
        $this->assertSame(PeriodLock::STATUS_UNLOCKED, $unlockedDetail->viewData('lock')['status']);
    }

    public function test_duplicate_clock_retry_renders_one_overnight_row_with_previous_work_date(): void
    {
        $tenant = $this->makeTenant('Tenant T13 E2E Overnight');
        $employee = $this->makeEmployee($tenant, 'EMP-E2E-9', 'Overnight E2E Employee');
        $this->makeAssignment($tenant, $employee);

        $shift = $this->makeShift($tenant, [
            'name' => 'Shift malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'spans_next_day' => true,
            'break_minutes' => 60,
        ]);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-12');

        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);
        $this->loginAs($user, $membership, $tenant);

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 01:00:00', 'Asia/Jakarta'));

        $clientId = (string) Str::uuid();

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => $clientId,
        ])->assertRedirect(route('attendance.index'));

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => $clientId,
        ])->assertRedirect(route('attendance.index'));

        $this->assertSame(1, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());

        $list = $this->get(route('attendance.index', ['date_from' => '2026-12-12', 'date_to' => '2026-12-12']));
        $list->assertOk()->assertSee($employee->full_name);

        $rows = $list->viewData('table')['rows'];
        $this->assertCount(1, $rows);
        $this->assertSame('12-12-2026', $rows[0]['cells']['work_date']['text']);
        $this->assertStringContainsString('lintas hari', $rows[0]['cells']['shift']['meta']);
        $this->assertSame('Belum lengkap', $rows[0]['cells']['status']['badge']['label']);
        $this->assertSame(1, $list->viewData('kpi')['total']);
        $this->assertSame(1, $list->viewData('kpi')['incomplete']);

        $clock = $this->get(route('attendance.clock.show', ['work_date' => '2026-12-12']));
        $clock->assertOk();
        $this->assertSame('2026-12-12', $clock->viewData('work_date'));
        $this->assertSame('clock_in', $clock->viewData('lastEvent')['event_type']);
        $this->assertTrue($clock->viewData('can')['clock_out']);
    }

    public function test_schedule_and_shift_screens_render_database_rows_read_only(): void
    {
        $tenant = $this->makeTenant('Tenant T13 E2E Schedule');
        $employee = $this->makeEmployee($tenant, 'EMP-E2E-3', 'Schedule E2E Employee');
        $this->makeAssignment($tenant, $employee);
        $shift = $this->makeShift($tenant, [
            'name' => 'Shift malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'spans_next_day' => true,
            'break_minutes' => 45,
        ]);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-13');

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($hrUser, $hrMembership, $tenant);

        $schedule = $this->get(route('attendance.schedule', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $schedule->assertOk()
            ->assertViewIs('attendance.schedule')
            ->assertSee('data-schedule-readonly', false)
            ->assertSee($employee->full_name);

        $scheduleRows = $schedule->viewData('table')['rows'];
        $this->assertCount(1, $scheduleRows);
        $this->assertSame('Shift malam', $scheduleRows[0]['cells']['shift']['text']);
        $this->assertStringContainsString('lintas hari', $scheduleRows[0]['cells']['shift']['meta']);
        $this->assertSame('22:00', $scheduleRows[0]['cells']['scheduled_in']['text']);
        $this->assertSame('06:00', $scheduleRows[0]['cells']['scheduled_out']['text']);

        $shifts = $this->get(route('attendance.shifts'));
        $shifts->assertOk()
            ->assertViewIs('attendance.shifts')
            ->assertSee('Read-only')
            ->assertSee('Shift malam');

        $shiftRows = $shifts->viewData('shifts')['rows'];
        $this->assertCount(1, $shiftRows);
        $this->assertSame('Shift malam', $shiftRows[0]['cells']['name']['text']);
        $this->assertSame('1', $shiftRows[0]['cells']['usage_count']['text']);
        $this->assertSame('45', $shiftRows[0]['cells']['break_minutes']['text']);
    }

    /**
     * @return array{0:Tenant,1:Employee,2:User,3:Membership,4:Membership}
     */
    private function employeeAndManager(string $tenantName): array
    {
        $tenant = $this->makeTenant($tenantName);
        $employee = $this->makeEmployee($tenant, 'EMP-E2E-1', 'E2E Employee');
        $managerEmployee = $this->makeEmployee($tenant, 'EMP-E2E-2', 'E2E Manager');
        $this->makeAssignment($tenant, $employee, $managerEmployee);
        $this->makeAssignment($tenant, $managerEmployee);

        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);
        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager', $managerEmployee);

        return [$tenant, $employee, $user, $membership, $managerMembership];
    }

    private function approve(Tenant $tenant, Membership $manager, AttendanceCorrection $correction, string $key): void
    {
        $this->decide($tenant, $manager, $correction, ApprovalEngine::DECISION_APPROVED, $key, null);
    }

    private function decide(
        Tenant $tenant,
        Membership $manager,
        AttendanceCorrection $correction,
        string $decision,
        string $key,
        ?string $reason,
    ): void {
        $instance = ApprovalInstance::withoutGlobalScopes()
            ->where('tenant_id', $correction->tenant_id)
            ->where('approvable_id', $correction->id)
            ->firstOrFail();

        TenantContext::runForTenant($tenant->id, function () use ($instance, $manager, $decision, $key, $reason): void {
            app(ApprovalEngine::class)->decide(
                instance: $instance,
                actor: $manager,
                decision: $decision,
                expectedVersion: 1,
                idempotencyKey: $key,
                reason: $reason,
                context: new ApprovalRequestContext(correlationId: 'e2e-'.$key),
            );
        }, $manager, 'Asia/Jakarta');
    }
}
