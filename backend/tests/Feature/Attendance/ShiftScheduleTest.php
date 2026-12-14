<?php

namespace Tests\Feature\Attendance;

use App\Domain\Attendance\ScheduleService;
use App\Domain\Attendance\ShiftService;
use App\Models\AuditEvent;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ShiftScheduleTest extends AttendanceTestCase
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

    public function test_shift_crud_computes_overnight_and_archives_without_delete(): void
    {
        $tenant = $this->makeTenant('Tenant Shift Master');
        $employee = $this->makeEmployee($tenant, 'EMP-SHF-1', 'Shift Employee');
        $this->makeAssignment($tenant, $employee);
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $shift = TenantContext::runForTenant($tenant->id, function () use ($hrMembership): Shift {
            return app(ShiftService::class)->create([
                'name' => 'Malam',
                'start_time' => '22:00',
                'end_time' => '06:00',
                'break_minutes' => 45,
                'effective_from' => '2026-01-01',
            ], $hrMembership);
        }, $hrMembership, 'Asia/Jakarta');

        $this->assertTrue($shift->spans_next_day);
        $this->assertSame(45, $shift->break_minutes);

        $day = TenantContext::runForTenant($tenant->id, fn (): Shift => app(ShiftService::class)->create([
            'name' => 'Siang',
            'start_time' => '08:00',
            'end_time' => '17:00',
            'break_minutes' => 60,
            'effective_from' => '2026-01-01',
        ], $hrMembership), $hrMembership, 'Asia/Jakarta');

        $this->assertFalse($day->spans_next_day);

        TenantContext::runForTenant($tenant->id, fn () => app(ShiftService::class)->archive($day, $hrMembership), $hrMembership, 'Asia/Jakarta');

        $day->refresh();
        $this->assertNotNull($day->archived_at);
        $this->assertSame(2, Shift::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(3, AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereIn('action', [
            'attendance.shift.create',
            'attendance.shift.archive',
        ])->count());
    }

    public function test_schedule_rejects_invalid_work_date_with_validation_exception(): void
    {
        $tenant = $this->makeTenant('Tenant Schedule Invalid Date');
        $employee = $this->makeEmployee($tenant, 'EMP-SCH-2', 'Invalid Date Employee');
        $this->makeAssignment($tenant, $employee);
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $shift = $this->makeShift($tenant);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tanggal kerja tidak valid');

        TenantContext::runForTenant(
            $tenant->id,
            fn () => app(ScheduleService::class)->assign($employee, $shift, '13-12-2026', $hrMembership),
            $hrMembership,
            'Asia/Jakarta',
        );
    }

    public function test_schedule_assignment_is_unique_per_employee_date_and_status_change_is_not_delete(): void
    {
        $tenant = $this->makeTenant('Tenant Schedule');
        $employee = $this->makeEmployee($tenant, 'EMP-SCH-1', 'Schedule Employee');
        $this->makeAssignment($tenant, $employee);
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $early = $this->makeShift($tenant, ['name' => 'Pagi']);
        $late = $this->makeShift($tenant, ['name' => 'Malam', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'spans_next_day' => true]);

        TenantContext::runForTenant($tenant->id, function () use ($employee, $early, $late, $hrMembership): void {
            $service = app(ScheduleService::class);
            $first = $service->assign($employee, $early, '2026-12-13', $hrMembership);
            $second = $service->assign($employee, $late, '2026-12-13', $hrMembership);

            $this->assertSame($first->id, $second->id);
            $this->assertSame($late->id, $second->shift_id);

            $service->changeStatus($second, ScheduleAssignment::STATUS_CANCELLED, $hrMembership);
        }, $hrMembership, 'Asia/Jakarta');

        $this->assertSame(1, ScheduleAssignment::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(
            ScheduleAssignment::STATUS_CANCELLED,
            ScheduleAssignment::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail()->status,
        );
    }
}
