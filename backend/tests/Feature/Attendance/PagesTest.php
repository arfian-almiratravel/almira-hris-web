<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class PagesTest extends AttendanceTestCase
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

    public function test_hr_can_render_every_attendance_screen_with_backend_data(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Pages');
        $employee = $this->makeEmployee($tenant, 'EMP-PAGE-1', 'Page Employee');
        $manager = $this->makeEmployee($tenant, 'EMP-PAGE-2', 'Page Manager');
        $this->makeAssignment($tenant, $employee, $manager);
        $this->makeAssignment($tenant, $manager);
        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-13');
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13');
        $this->attendanceRule($tenant);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->get(route('attendance.index'))->assertOk()->assertViewIs('attendance.index');
        $this->get(route('attendance.schedule'))->assertOk()->assertViewIs('attendance.schedule');
        $this->get(route('attendance.shifts'))->assertOk()->assertViewIs('attendance.shifts');
        $this->get(route('attendance.clock.show', ['employee_id' => $employee->id]))->assertOk()->assertViewIs('attendance.clock');
        $this->get(route('attendance.corrections.create', ['employee_id' => $employee->id]))->assertOk()->assertViewIs('attendance.corrections.create');
        $this->get(route('attendance.period-locks.index'))->assertOk()->assertViewIs('attendance.period-locks');

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->first();

        $this->assertNull($correction);
    }

    public function test_employee_clock_and_correction_pages_and_correction_detail_render(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Pages Employee');
        $employee = $this->makeEmployee($tenant, 'EMP-PAGE-3', 'Detail Employee');
        $manager = $this->makeEmployee($tenant, 'EMP-PAGE-4', 'Detail Manager');
        $this->makeAssignment($tenant, $employee, $manager);
        $this->makeAssignment($tenant, $manager);
        $this->attendanceRule($tenant);
        $this->makeMember($tenant, 'Manager', $manager);

        $original = $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13');

        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);
        $this->loginAs($user, $membership, $tenant);

        $this->get(route('attendance.clock.show'))->assertOk()->assertViewIs('attendance.clock');
        $this->get(route('attendance.corrections.create'))->assertOk()->assertViewIs('attendance.corrections.create');

        $this->post(route('attendance.corrections.store'), [
            'attendance_event_id' => $original->id,
            'correction_type' => AttendanceCorrection::TYPE_EDIT,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:05',
            'reason' => 'Detail page render.',
            'client_event_id' => (string) Str::uuid(),
        ])->assertRedirect();

        $correction = AttendanceCorrection::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();

        $this->get(route('attendance.corrections.show', $correction))
            ->assertOk()
            ->assertViewIs('attendance.corrections.show')
            ->assertSee('Detail koreksi');
    }
}
