<?php

namespace Tests\Feature\Attendance;

use App\Models\AuditEvent;
use App\Models\PeriodLock;
use App\Models\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

class PeriodLockTest extends AttendanceTestCase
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

    public function test_lock_duplicate_409_unlock_requires_reason_and_is_idempotent(): void
    {
        $tenant = $this->makeTenant('Tenant Period Lock');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->post(route('attendance.period-locks.store'), [
            'period' => '2026-12',
            'confirm' => '1',
        ])->assertRedirect(route('attendance.period-locks.index'))
            ->assertSessionHas('status', 'Periode dikunci.');

        $lock = PeriodLock::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame('2026-12-01', $lock->period_start->toDateString());
        $this->assertSame('2026-12-31', $lock->period_end->toDateString());
        $this->assertSame(PeriodLock::STATUS_LOCKED, $lock->status);

        $this->post(route('attendance.period-locks.store'), [
            'period' => '2026-12',
            'confirm' => '1',
        ])->assertStatus(409);

        $this->post(route('attendance.period-locks.unlock', $lock), [
            'reason' => '',
            'confirm' => '1',
        ])->assertSessionHasErrors('reason');

        $this->post(route('attendance.period-locks.unlock', $lock), [
            'reason' => 'Koreksi darurat disetujui.',
            'confirm' => '1',
        ])->assertRedirect(route('attendance.period-locks.index'))
            ->assertSessionHas('status', 'Periode dibuka.');

        $lock->refresh();
        $this->assertSame(PeriodLock::STATUS_UNLOCKED, $lock->status);
        $this->assertSame('Koreksi darurat disetujui.', $lock->unlock_reason);

        $unlockAuditCount = AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.period_lock.unlock')->count();

        $this->post(route('attendance.period-locks.unlock', $lock), [
            'reason' => 'Kedua kali.',
            'confirm' => '1',
        ])->assertRedirect(route('attendance.period-locks.index'));

        $this->assertSame($unlockAuditCount, AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.period_lock.unlock')->count());
    }

    public function test_relock_reuses_the_same_row_and_manager_is_denied(): void
    {
        $tenant = $this->makeTenant('Tenant Relock');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager');

        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->post(route('attendance.period-locks.store'), ['period' => '2026-11', 'confirm' => '1']);
        $first = PeriodLock::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();

        $this->post(route('attendance.period-locks.unlock', $first), [
            'reason' => 'Dibuka sementara.',
            'confirm' => '1',
        ]);

        $this->post(route('attendance.period-locks.store'), ['period' => '2026-11', 'confirm' => '1']);

        $this->assertSame(1, PeriodLock::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $second = PeriodLock::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame($first->id, $second->id);
        $this->assertSame(PeriodLock::STATUS_LOCKED, $second->status);

        $this->loginAs($managerUser, $managerMembership, $tenant);
        $this->get(route('attendance.period-locks.index'))->assertStatus(403);
        $this->post(route('attendance.period-locks.store'), ['period' => '2026-10', 'confirm' => '1'])->assertStatus(403);
    }

    public function test_lock_is_tenant_scoped(): void
    {
        $alpha = $this->makeTenant('Tenant Lock Alpha');
        $beta = $this->makeTenant('Tenant Lock Beta');
        [$alphaUser, $alphaMembership] = $this->makeMember($alpha, 'HR');
        [, $betaMembership] = $this->makeMember($beta, 'HR');

        $betaLock = $this->makeLock($beta, $betaMembership, '2026-12-01');

        $this->loginAs($alphaUser, $alphaMembership, $alpha);

        $this->post(route('attendance.period-locks.unlock', $betaLock), [
            'reason' => 'Cross tenant attempt.',
            'confirm' => '1',
        ])->assertStatus(404);

        $this->assertSame(0, TenantContext::runForTenant($alpha->id, fn (): int => PeriodLock::withoutGlobalScopes()->where('tenant_id', $alpha->id)->count()));
    }
}
