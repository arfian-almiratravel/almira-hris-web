<?php

namespace Tests\Feature\Attendance;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalRequestContext;
use App\Domain\Attendance\AttendanceCalendar;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\AuditEvent;
use App\Models\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class ClockTest extends AttendanceTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_web_clock_records_utc_event_with_tenant_work_date_and_audit(): void
    {
        $tenant = $this->makeTenant('Tenant Clock');
        $employee = $this->makeEmployee($tenant, 'EMP-CLK-1', 'Clock Employee');
        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);

        $this->loginAs($user, $membership, $tenant);

        $clientId = (string) Str::uuid();

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => $clientId,
        ])->assertRedirect(route('attendance.index'))
            ->assertSessionHas('status', 'Absensi tercatat.');

        $event = AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('client_event_id', $clientId)->firstOrFail();

        $this->assertSame($employee->id, $event->employee_id);
        $this->assertSame(AttendanceEvent::SOURCE_WEB, $event->source);
        $this->assertSame(AttendanceCalendar::localNow()->toDateString(), $event->work_date->toDateString());
        $this->assertSame('UTC', $event->occurred_at->timezoneName);
        $this->assertNotNull($event->source_ip);

        $audit = AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.clock')->firstOrFail();
        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($membership->id, $audit->actor_membership_id);
        $this->assertSame('success', $audit->outcome);
        $this->assertArrayNotHasKey('source_ip', $audit->changed_fields ?? []);
    }

    public function test_client_event_id_retry_is_idempotent_and_payload_change_is_409(): void
    {
        $tenant = $this->makeTenant('Tenant Idempotent');
        $employee = $this->makeEmployee($tenant, 'EMP-CLK-2', 'Idempotent Employee');
        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);

        $this->loginAs($user, $membership, $tenant);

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

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_OUT,
            'client_event_id' => $clientId,
        ])->assertStatus(409);

        $this->assertSame(1, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_clock_out_without_clock_in_is_422_and_double_clock_in_is_409(): void
    {
        $tenant = $this->makeTenant('Tenant Pairing');
        $employee = $this->makeEmployee($tenant, 'EMP-CLK-3', 'Pairing Employee');
        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_OUT,
            'client_event_id' => (string) Str::uuid(),
        ])->assertStatus(422);

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect(route('attendance.index'));

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertStatus(409);

        $this->assertSame(1, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_overnight_shift_clock_after_midnight_uses_previous_work_date(): void
    {
        $tenant = $this->makeTenant('Tenant Overnight');
        $employee = $this->makeEmployee($tenant, 'EMP-CLK-4', 'Overnight Employee');
        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);

        $shift = $this->makeShift($tenant, [
            'name' => 'Shift malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'spans_next_day' => true,
            'break_minutes' => 60,
        ]);

        $this->assignSchedule($tenant, $employee, $shift, '2026-12-12');

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 01:00:00', 'Asia/Jakarta'));
        $this->loginAs($user, $membership, $tenant);

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect(route('attendance.index'));

        $event = AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('employee_id', $employee->id)->firstOrFail();

        $this->assertSame('2026-12-12', $event->work_date->toDateString());
        $this->assertSame('2026-12-12', AttendanceCalendar::workDateForClock($employee->id, CarbonImmutable::now('UTC')));

        $start = AttendanceCalendar::shiftStartUtc($shift, '2026-12-12');
        $end = AttendanceCalendar::shiftEndUtc($shift, '2026-12-12');
        $this->assertSame(480, (int) $start->diffInMinutes($end));
    }

    public function test_hr_on_behalf_clock_is_manual_and_employee_cannot_clock_for_others(): void
    {
        $tenant = $this->makeTenant('Tenant On Behalf');
        $employee = $this->makeEmployee($tenant, 'EMP-CLK-5', 'Target Employee');
        $other = $this->makeEmployee($tenant, 'EMP-CLK-6', 'Other Employee');
        [$hr, $hrMembership] = $this->makeMember($tenant, 'HR');
        [$employeeUser, $employeeMembership] = $this->makeMember($tenant, 'Employee', $employee);

        $this->loginAs($hr, $hrMembership, $tenant);

        $this->post(route('attendance.clock.store'), [
            'employee_id' => $employee->id,
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect(route('attendance.index'));

        $event = AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame(AttendanceEvent::SOURCE_MANUAL, $event->source);

        $this->loginAs($employeeUser, $employeeMembership, $tenant);

        $this->post(route('attendance.clock.store'), [
            'employee_id' => $other->id,
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertStatus(403);
    }

    public function test_previous_overnight_tail_only_applies_before_shift_end(): void
    {
        $tenant = $this->makeTenant('Tenant Overnight Tail');
        $employee = $this->makeEmployee($tenant, 'EMP-CLK-9', 'Overnight Tail Employee');
        $shift = $this->makeShift($tenant, [
            'name' => 'Shift malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'spans_next_day' => true,
        ]);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-12');

        foreach (['05:59:59' => '2026-12-12', '10:00:00' => '2026-12-13', '21:00:00' => '2026-12-13'] as $time => $expected) {
            Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 '.$time, 'Asia/Jakarta'));
            $this->assertSame($expected, AttendanceCalendar::workDateForClock($employee->id, CarbonImmutable::now('UTC')));
        }
    }

    public function test_clock_after_approved_add_rejects_duplicate_clock_out(): void
    {
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

        $tenant = $this->makeTenant('Tenant Clock After Correction');
        $employee = $this->makeEmployee($tenant, 'EMP-CLK-10', 'Clock After Correction');
        $managerEmployee = $this->makeEmployee($tenant, 'EMP-CLK-11', 'Clock Correction Manager');
        $this->makeAssignment($tenant, $employee, $managerEmployee);
        $this->makeAssignment($tenant, $managerEmployee);
        $this->attendanceRule($tenant);
        [, $managerMembership] = $this->makeMember($tenant, 'Manager', $managerEmployee);

        $original = $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13');
        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);

        $this->loginAs($user, $membership, $tenant);

        $this->post(route('attendance.corrections.store'), [
            'attendance_event_id' => $original->id,
            'correction_type' => 'add',
            'work_date' => '2026-12-13',
            'new_clock_out_at' => '2026-12-13T17:00',
            'reason' => 'Clock out tertinggal.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();
        $instance = ApprovalInstance::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('approvable_id', $correction->id)
            ->firstOrFail();

        TenantContext::runForTenant($tenant->id, function () use ($instance, $managerMembership): void {
            app(ApprovalEngine::class)->decide(
                instance: $instance,
                actor: $managerMembership,
                decision: ApprovalEngine::DECISION_APPROVED,
                expectedVersion: 1,
                idempotencyKey: 'clock-after-correction-approve',
                reason: null,
                context: new ApprovalRequestContext(correlationId: 'clock-corr'),
            );
        }, $managerMembership, 'Asia/Jakarta');

        $before = AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count();

        $this->loginAs($user, $membership, $tenant);
        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_OUT,
            'client_event_id' => (string) Str::uuid(),
        ])->assertStatus(409);

        $this->assertSame($before, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_hr_without_employee_must_select_target_and_cross_tenant_target_is_404(): void
    {
        $tenant = $this->makeTenant('Tenant Clock Target');
        $other = $this->makeTenant('Tenant Clock Other');
        $otherEmployee = $this->makeEmployee($other, 'EMP-CLK-12', 'Other Tenant Target');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->post(route('attendance.clock.store'), [
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertStatus(422);

        $this->assertSame(0, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());

        $this->post(route('attendance.clock.store'), [
            'employee_id' => $otherEmployee->id,
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'client_event_id' => (string) Str::uuid(),
        ])->assertStatus(404);
    }

    public function test_auditor_is_denied_and_cross_tenant_data_is_not_visible(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha Clock');
        $beta = $this->makeTenant('Tenant Beta Clock');
        $alphaEmployee = $this->makeEmployee($alpha, 'EMP-CLK-7', 'Alpha Employee');
        $betaEmployee = $this->makeEmployee($beta, 'EMP-CLK-8', 'Beta Employee');
        [$auditor, $auditorMembership] = $this->makeMember($alpha, 'Auditor');

        $this->makeEvent($alpha, $alphaEmployee, AttendanceEvent::TYPE_CLOCK_IN, now()->toDateTimeString(), AttendanceCalendar::localNow()->toDateString());
        $this->makeEvent($beta, $betaEmployee, AttendanceEvent::TYPE_CLOCK_IN, now()->toDateTimeString(), AttendanceCalendar::localNow()->toDateString());

        $this->loginAs($auditor, $auditorMembership, $alpha);

        $this->get(route('attendance.index'))->assertStatus(403);
        $this->get(route('attendance.clock.show'))->assertStatus(403);

        $this->assertSame(1, TenantContext::runForTenant($alpha->id, fn (): int => AttendanceEvent::query()->count()));
        $this->assertSame(0, TenantContext::runForTenant($alpha->id, fn (): int => AttendanceEvent::query()->where('employee_id', $betaEmployee->id)->count()));
    }
}
