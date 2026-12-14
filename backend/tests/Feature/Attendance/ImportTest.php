<?php

namespace Tests\Feature\Attendance;

use App\Domain\Attendance\AttendanceImportService;
use App\Models\AttendanceEvent;
use App\Models\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

class ImportTest extends AttendanceTestCase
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

    public function test_csv_import_records_source_reports_invalid_rows_and_is_idempotent_by_external_id(): void
    {
        $tenant = $this->makeTenant('Tenant Import');
        $employee = $this->makeEmployee($tenant, 'EMP-IMP-1', 'Import Employee');
        $this->makeAssignment($tenant, $employee);
        [, $hrMembership] = $this->makeMember($tenant, 'HR');

        $csv = implode("\n", [
            'employee_number,event_type,occurred_at,external_id,work_date',
            'EMP-IMP-1,clock_in,2026-12-13 08:00,EXT-1,',
            'EMP-IMP-1,clock_out,2026-12-13 17:00,EXT-2,',
            'EMP-UNKNOWN,clock_in,2026-12-13 08:00,EXT-3,',
            'EMP-IMP-1,clock_in,2026-12-13 09:00,,',
            'EMP-IMP-1,clock_in,2026-12-13 10:00,EXT-4,2026-13-40',
        ]);

        $first = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(AttendanceImportService::class)->import($csv, $hrMembership),
            $hrMembership,
            'Asia/Jakarta',
        );

        $this->assertSame(2, $first['imported']);
        $this->assertSame(0, $first['replayed']);
        $this->assertCount(3, $first['invalid']);

        $this->assertSame(2, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(AttendanceEvent::SOURCE_IMPORT, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail()->source);

        $second = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(AttendanceImportService::class)->import($csv, $hrMembership),
            $hrMembership,
            'Asia/Jakarta',
        );

        $this->assertSame(0, $second['imported']);
        $this->assertSame(2, $second['replayed']);
        $this->assertCount(3, $second['invalid']);
        $this->assertSame(2, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }
}
