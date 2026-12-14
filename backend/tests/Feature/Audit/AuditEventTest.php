<?php

namespace Tests\Feature\Audit;

use App\Models\AuditEvent;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditScopeException;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use App\Services\Audit\Redactor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

class AuditEventTest extends AuditTestCase
{
    public function test_success_audit_is_discarded_when_the_domain_transaction_rolls_back(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $audit = app(AuditService::class);

        try {
            DB::transaction(function () use ($audit, $tenant, $membership): void {
                $audit->recordSuccess(new AuditContext(
                    action: 'leave.approve',
                    tenantId: $tenant->id,
                    actorMembershipId: $membership->id,
                    entityType: 'leave_request',
                    entityId: (string) Str::ulid(),
                ));

                throw new RuntimeException('domain failure');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, AuditEvent::withoutGlobalScopes()->count());
    }

    public function test_run_atomically_writes_denied_after_rollback_and_never_success(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $audit = app(AuditService::class);

        $context = new AuditContext(
            action: 'leave.approve',
            tenantId: $tenant->id,
            actorMembershipId: $membership->id,
            entityType: 'leave_request',
            entityId: (string) Str::ulid(),
            correlationId: (string) Str::ulid(),
        );

        try {
            $audit->runAtomically(static function (): void {
                throw new AuthorizationException('self approval');
            }, $context);
        } catch (AuthorizationException) {
            // expected
        }

        $rows = AuditEvent::withoutGlobalScopes()->get();

        $this->assertCount(1, $rows);
        $this->assertSame(AuditEvent::OUTCOME_DENIED, $rows->first()->outcome);
        $this->assertSame([], $rows->first()->changed_fields ?? []);
    }

    public function test_run_atomically_writes_success_inside_the_commit_with_only_safe_field_names(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $audit = app(AuditService::class);

        $result = $audit->runAtomically(
            static fn (): string => 'committed',
            new AuditContext(
                action: 'employee.update',
                tenantId: $tenant->id,
                actorMembershipId: $membership->id,
                entityType: 'employee',
                entityId: (string) Str::ulid(),
                changedFields: [
                    'full_name' => 'Synthetic',
                    'status' => 'active',
                    'password' => 'hunter2',
                    'nik' => '3200000000000001',
                    'npwp' => '09.999.999.9-999.000',
                    'token' => 'abc123',
                ],
            ),
        );

        $this->assertSame('committed', $result);

        $row = AuditEvent::withoutGlobalScopes()->sole();

        $this->assertSame(AuditEvent::OUTCOME_SUCCESS, $row->outcome);
        $this->assertSame(['full_name', 'status'], $row->changed_fields);
        $this->assertStringNotContainsString('hunter2', json_encode($row->getAttributes()) ?: '');
        $this->assertStringNotContainsString('3200000000000001', json_encode($row->getAttributes()) ?: '');
    }

    public function test_audit_events_are_append_only(): void
    {
        $tenant = $this->makeTenant();
        $event = app(AuditService::class)->recordSuccess(new AuditContext(
            action: 'org.create',
            tenantId: $tenant->id,
        ));

        $updateThrew = false;

        try {
            $event->forceFill(['action' => 'org.tamper'])->save();
        } catch (LogicException) {
            $updateThrew = true;
        }

        $this->assertTrue($updateThrew);

        $deleteThrew = false;

        try {
            $event->delete();
        } catch (LogicException) {
            $deleteThrew = true;
        }

        $this->assertTrue($deleteThrew);
        $this->assertSame(1, AuditEvent::withoutGlobalScopes()->count());
    }

    public function test_audit_reads_are_tenant_scoped(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');

        $audit = app(AuditService::class);
        $audit->recordSuccess(new AuditContext(action: 'leave.approve', tenantId: $alpha->id));
        $audit->recordSuccess(new AuditContext(action: 'leave.approve', tenantId: $beta->id));

        TenantContext::set($alpha->id);

        $this->assertSame(1, AuditEvent::query()->count());
        $this->assertSame($alpha->id, AuditEvent::query()->sole()->tenant_id);

        TenantContext::set($beta->id);

        $this->assertSame(1, AuditEvent::query()->count());
        $this->assertSame($beta->id, AuditEvent::query()->sole()->tenant_id);

        // Explicit forTenant() cannot escape the active context.
        $this->assertSame(0, AuditEvent::query()->forTenant($alpha->id)->count());
    }

    public function test_pre_auth_failure_is_recorded_without_tenant_actor_or_email(): void
    {
        $event = app(AuditService::class)->recordDenied(new AuditContext(
            action: 'auth.login',
            changedFields: ['email' => 'user@example.invalid', 'password' => 'hunter2'],
            ipAddress: '203.0.113.10',
            userAgent: 'synthetic-agent',
        ));

        $this->assertNull($event->tenant_id);
        $this->assertNull($event->actor_membership_id);
        $this->assertSame(AuditEvent::OUTCOME_DENIED, $event->outcome);
        $this->assertSame([], $event->changed_fields ?? []);
        $this->assertStringNotContainsString('user@example.invalid', json_encode($event->getAttributes()) ?: '');
    }

    public function test_correlation_id_is_generated_when_missing_and_preserved_when_given(): void
    {
        $tenant = $this->makeTenant();
        $audit = app(AuditService::class);

        $generated = $audit->recordSuccess(new AuditContext(action: 'a.one', tenantId: $tenant->id));

        $this->assertNotNull($generated->correlation_id);
        $this->assertSame(26, strlen((string) $generated->correlation_id));

        $correlation = (string) Str::ulid();
        $given = $audit->recordSuccess(new AuditContext(
            action: 'a.two',
            tenantId: $tenant->id,
            correlationId: $correlation,
        ));

        $this->assertSame($correlation, $given->correlation_id);
    }

    public function test_redactor_keeps_safe_audit_field_names_only(): void
    {
        $redactor = app(Redactor::class);

        $fields = $redactor->changedFields([
            'status' => 'active',
            'password' => 'hunter2',
            'nik' => '3200000000000001',
            'npwp' => '09.999.999.9-999.000',
            'access_token' => 'abc123',
            'full_name' => 'Synthetic Person',
        ]);

        $this->assertSame(['status', 'full_name'], $fields);
    }

    public function test_redactor_scrubs_sensitive_values_from_arrays_and_messages(): void
    {
        $redactor = app(Redactor::class);

        $clean = $redactor->redact([
            'password' => 'hunter2',
            'nik' => '3200000000000001',
            'nested' => ['token' => 'abc123', 'status' => 'active'],
        ]);

        $encoded = json_encode($clean) ?: '';

        $this->assertStringNotContainsString('hunter2', $encoded);
        $this->assertStringNotContainsString('3200000000000001', $encoded);
        $this->assertStringNotContainsString('abc123', $encoded);
        $this->assertSame('active', $clean['nested']['status']);
        $this->assertSame('[redacted]', $clean['password']);

        $message = $redactor->redactMessage('login failed password=hunter2 token: abc123 nik=998877');

        $this->assertStringNotContainsString('hunter2', $message);
        $this->assertStringNotContainsString('abc123', $message);
        $this->assertStringNotContainsString('998877', $message);
        $this->assertStringContainsString('[redacted]', $message);
    }

    public function test_audit_access_policy_is_admin_and_auditor_only(): void
    {
        $tenant = $this->makeTenant();

        [$adminUser, $adminMembership] = $this->makeMember($tenant, 'Admin');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        [$auditorUser, $auditorMembership] = $this->makeMember($tenant, 'Auditor');

        TenantContext::set($tenant->id, $adminMembership);
        $this->assertTrue($adminUser->can('viewAny', AuditEvent::class));

        TenantContext::set($tenant->id, $hrMembership);
        $this->assertFalse($hrUser->can('viewAny', AuditEvent::class));

        TenantContext::set($tenant->id, $auditorMembership);
        $this->assertTrue($auditorUser->can('viewAny', AuditEvent::class));
    }

    public function test_record_rejects_a_tenant_that_does_not_match_the_active_context(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');

        TenantContext::set($alpha->id);
        $audit = app(AuditService::class);

        try {
            $audit->recordSuccess(new AuditContext(action: 'leave.approve', tenantId: $beta->id));
            $this->fail('Cross-tenant audit write must be rejected.');
        } catch (AuditScopeException) {
            // expected
        }

        // A tenant-bound row may not be written as pre-auth while a tenant is active.
        try {
            $audit->recordSuccess(new AuditContext(action: 'auth.login', tenantId: null));
            $this->fail('Pre-auth audit under an active tenant must be rejected.');
        } catch (AuditScopeException) {
            // expected
        }

        $this->assertSame(0, AuditEvent::withoutGlobalScopes()->count());
    }

    public function test_record_allows_trusted_system_writes_outside_a_request_context(): void
    {
        $tenant = $this->makeTenant();

        // CLI/seeder-style trusted path: no enforced request context.
        $event = app(AuditService::class)->recordSuccess(new AuditContext(
            action: 'system.bootstrap',
            tenantId: $tenant->id,
        ));

        $this->assertSame($tenant->id, $event->tenant_id);
    }

    public function test_denied_inside_an_outer_transaction_refuses_instead_of_being_swallowed(): void
    {
        $tenant = $this->makeTenant();
        $audit = app(AuditService::class);

        DB::beginTransaction();

        $thrown = false;

        try {
            $audit->recordDenied(new AuditContext(action: 'leave.approve', tenantId: $tenant->id));
        } catch (AuditTransactionSafetyException) {
            $thrown = true;
        } finally {
            DB::rollBack();
        }

        $this->assertTrue($thrown);
        $this->assertSame(0, AuditEvent::withoutGlobalScopes()->count());
    }
}
