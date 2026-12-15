<?php

namespace Tests\Integration\Reports;

use App\Models\ReportExport;
use App\Models\TenantContext;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportFilters;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Real MySQL concurrency coverage for the T15 duplicate-export guard.
 *
 * These tests only run against `almira_test` (guard in MySqlTestCase). The
 * SQLite feature suite exercises the sequential replay path instead of forcing
 * a race the SQLite driver cannot reproduce.
 */
class ReportExportConcurrencyMySqlTest extends ReportMySqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.mysql_race' => config('database.connections.mysql')]);
        DB::purge('mysql_race');

        // Keep exports queued: with the sync queue the outbox publish job would
        // generate the file immediately and clear active_key before the replay.
        Queue::fake();

        // READ COMMITTED disables gap locks for non-matching rows, so the
        // committed conflicting row can be inserted between the service's
        // precheck and INSERT instead of blocking on a gap lock (1205).
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }

    public function test_active_key_unique_index_rejects_a_second_active_export(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $owner = $this->makeMember($tenant, 'HR');
        $filters = $this->attendanceFilters();
        $activeKey = ReportExportService::activeKey(
            $tenant->id,
            $owner->id,
            ReportExport::TYPE_ATTENDANCE,
            ReportFilters::hash(ReportExport::TYPE_ATTENDANCE, $filters),
        );

        TenantContext::runWithoutTenant(function () use ($tenant, $owner, $filters, $activeKey): void {
            DB::table('report_exports')->insert($this->exportRow($tenant->id, $owner->id, $filters, $activeKey, (string) Str::ulid()));
        });

        $this->expectException(QueryException::class);

        TenantContext::runWithoutTenant(function () use ($tenant, $owner, $filters, $activeKey): void {
            DB::table('report_exports')->insert($this->exportRow($tenant->id, $owner->id, $filters, $activeKey, (string) Str::ulid()));
        });
    }

    public function test_export_request_serializes_under_the_active_key_lock_and_replays(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $owner = $this->makeMember($tenant, 'HR');
        $filters = $this->attendanceFilters();
        $activeKey = ReportExportService::activeKey(
            $tenant->id,
            $owner->id,
            ReportExport::TYPE_ATTENDANCE,
            ReportFilters::hash(ReportExport::TYPE_ATTENDANCE, $filters),
        );

        $race = DB::connection('mysql_race');
        $race->beginTransaction();

        try {
            $race->table('report_exports')->insert($this->exportRow($tenant->id, $owner->id, $filters, $activeKey, (string) Str::ulid()));

            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

            TenantContext::runForTenant($tenant->id, function () use ($owner, $filters): void {
                app(ReportExportService::class)->request($owner, ReportExport::TYPE_ATTENDANCE, $filters);
            }, $owner, 'Asia/Jakarta');

            $this->fail('Expected the competing active export row to hold the unique lock.');
        } catch (QueryException) {
            // Loser: unique/lock contention rolled back, no duplicate row.
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame(0, ReportExport::withoutGlobalScopes()->where('active_key', $activeKey)->count());

        $first = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(ReportExportService::class)->request($owner, ReportExport::TYPE_ATTENDANCE, $filters),
            $owner,
            'Asia/Jakarta',
        );
        $second = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(ReportExportService::class)->request($owner, ReportExport::TYPE_ATTENDANCE, $filters),
            $owner,
            'Asia/Jakarta',
        );

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame($first['export']->id, $second['export']->id);
        $this->assertSame(1, ReportExport::withoutGlobalScopes()->where('active_key', $activeKey)->count());
        $this->assertSame(1, ReportExport::withoutGlobalScopes()->count());
    }

    public function test_unique_conflict_23000_returns_the_committed_active_export(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $owner = $this->makeMember($tenant, 'HR');
        $filters = $this->attendanceFilters();
        $activeKey = ReportExportService::activeKey(
            $tenant->id,
            $owner->id,
            ReportExport::TYPE_ATTENDANCE,
            ReportFilters::hash(ReportExport::TYPE_ATTENDANCE, $filters),
        );

        $row = $this->exportRow($tenant->id, $owner->id, $filters, $activeKey, (string) Str::ulid());
        $race = DB::connection('mysql_race');
        $inserted = false;

        // Insert + commit the conflicting row immediately *before* the service's
        // INSERT. All service SELECTs have already run, so the INSERT hits the
        // unique active_key (SQLSTATE 23000) and the service must recover by
        // returning the committed winner.
        DB::beforeExecuting(function (string $query) use (&$inserted, $race, $row): void {
            if ($inserted) {
                return;
            }

            $sql = strtolower(ltrim($query));

            if (str_starts_with($sql, 'insert into') && str_contains($sql, 'report_exports')) {
                $inserted = true;
                $race->table('report_exports')->insert($row);
            }
        });

        $outcome = TenantContext::runForTenant(
            $tenant->id,
            fn (): array => app(ReportExportService::class)->request($owner, ReportExport::TYPE_ATTENDANCE, $filters),
            $owner,
            'Asia/Jakarta',
        );

        $this->assertTrue($inserted);
        $this->assertTrue($outcome['replayed']);
        $this->assertSame($row['id'], $outcome['export']->id);
        $this->assertSame(1, ReportExport::withoutGlobalScopes()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceFilters(): array
    {
        return [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'org_unit_id' => null,
            'status' => null,
            'sort' => 'work_date',
            'direction' => 'desc',
            'per_page' => 25,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function exportRow(string $tenantId, string $ownerId, array $filters, string $activeKey, string $id): array
    {
        return [
            'id' => $id,
            'tenant_id' => $tenantId,
            'requested_by_membership_id' => $ownerId,
            'report_type' => ReportExport::TYPE_ATTENDANCE,
            'format' => ReportExport::FORMAT_CSV,
            'filters' => json_encode(ReportFilters::normalize(ReportExport::TYPE_ATTENDANCE, $filters), JSON_THROW_ON_ERROR),
            'filters_hash' => ReportFilters::hash(ReportExport::TYPE_ATTENDANCE, $filters),
            'active_key' => $activeKey,
            'requested_scope' => 'all',
            'requested_scope_hash' => 'all',
            'status' => ReportExport::STATUS_QUEUED,
            'attempts' => 0,
            'correlation_id' => null,
            'started_at' => null,
            'finished_at' => null,
            'expires_at' => null,
            'file_id' => null,
            'error_message' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
