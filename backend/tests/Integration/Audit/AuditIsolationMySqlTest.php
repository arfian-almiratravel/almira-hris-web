<?php

namespace Tests\Integration\Audit;

use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\Tenant;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proves that denied audit evidence written inside an outer request
 * transaction survives an outer rollback by using the isolated `audit`
 * connection (AC-P18-2). MySQL only: SQLite `:memory:` cannot share a schema
 * across connections, and the audit service refuses the write there instead.
 *
 * The outer transaction mutates an employee row (not the tenant row) so the
 * audit insert's tenant FK does not contend with the outer lock. This mirrors
 * the real case: a denied action on a domain row, not on the tenant itself.
 */
class AuditIsolationMySqlTest extends AuditMySqlTestCase
{
    public function test_denied_audit_survives_outer_rollback_via_isolated_connection(): void
    {
        $tenant = Tenant::factory()->create([
            'name' => 'Tenant Alpha',
            'timezone' => 'Asia/Jakarta',
            'status' => 'active',
        ]);

        $employee = Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => 'EMP-001',
            'full_name' => 'Original Name',
            'status' => 'active',
            'version' => 1,
        ]);

        $audit = app(AuditService::class);

        DB::beginTransaction();

        try {
            DB::table('employees')->where('id', $employee->id)->update(['full_name' => 'Changed In Outer Tx']);

            $audit->recordDenied(new AuditContext(
                action: 'leave.approve',
                tenantId: $tenant->id,
                entityType: 'leave_request',
                entityId: (string) Str::ulid(),
            ));

            DB::rollBack();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        // Domain change rolled back...
        $this->assertSame(
            'Original Name',
            DB::table('employees')->where('id', $employee->id)->value('full_name'),
        );

        // ...but the denied evidence persisted on the isolated connection.
        $this->assertSame(1, AuditEvent::withoutGlobalScopes()->count());

        $row = AuditEvent::withoutGlobalScopes()->sole();
        $this->assertSame(AuditEvent::OUTCOME_DENIED, $row->outcome);
        $this->assertSame($tenant->id, $row->tenant_id);
    }
}
