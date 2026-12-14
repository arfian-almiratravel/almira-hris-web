<?php

namespace Tests\Feature\Approval;

use App\Domain\Approval\DelegationService;
use App\Domain\Approval\Exceptions\DelegationConflictException;
use App\Models\Delegation;
use App\Models\TenantContext;
use Tests\Feature\Approval\Support\ApprovalTestCase;

class DelegationServiceTest extends ApprovalTestCase
{
    public function test_create_enforces_self_feature_active_and_single_active_invariants(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegation Service');
        [, $delegator] = $this->makeMember($tenant, 'Manager');
        [, $delegate] = $this->makeMember($tenant, 'Manager');
        [, $inactiveDelegate] = $this->makeMember($tenant, 'Manager', null, 'inactive');

        $service = app(DelegationService::class);

        $created = TenantContext::runForTenant($tenant->id, fn (): Delegation => $service->create(
            $delegator,
            $delegate,
            'leave',
            now(),
            now()->addDay(),
        ));

        $this->assertSame(Delegation::STATUS_ACTIVE, $created->status);
        $this->assertSame($tenant->id, $created->tenant_id);

        foreach ([
            fn () => $service->create($delegator, $delegator, 'leave', now(), now()->addDay()),
            fn () => $service->create($delegator, $delegate, 'payroll', now(), now()->addDay()),
            fn () => $service->create($delegator, $inactiveDelegate, 'leave', now(), now()->addDay()),
            fn () => $service->create($delegator, $delegate, 'leave', now(), now()->addDay()),
            fn () => $service->create($delegator, $delegate, 'leave', now()->addDay(), now()->subDay()),
        ] as $callback) {
            try {
                TenantContext::runForTenant($tenant->id, $callback);
                $this->fail('Expected a delegation conflict.');
            } catch (DelegationConflictException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_cross_tenant_delegate_is_rejected(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha Delegation');
        $beta = $this->makeTenant('Tenant Beta Delegation');
        [, $delegator] = $this->makeMember($alpha, 'Manager');
        [, $delegate] = $this->makeMember($beta, 'Manager');

        $this->expectException(DelegationConflictException::class);

        TenantContext::runForTenant($alpha->id, fn (): Delegation => app(DelegationService::class)->create(
            $delegator,
            $delegate,
            'leave',
            now(),
            now()->addDay(),
        ));
    }

    public function test_expired_active_row_is_closed_before_creating_a_new_delegation(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegation Expire');
        [, $delegator] = $this->makeMember($tenant, 'Manager');
        [, $delegate] = $this->makeMember($tenant, 'Manager');

        $this->delegation($tenant, $delegator, $delegate, 'leave', [
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDay(),
        ]);

        $created = TenantContext::runForTenant($tenant->id, fn (): Delegation => app(DelegationService::class)->create(
            $delegator,
            $delegate,
            'leave',
            now(),
            now()->addDay(),
        ));

        $this->assertSame(Delegation::STATUS_ACTIVE, $created->status);
        $this->assertSame(2, TenantContext::runForTenant(
            $tenant->id,
            static fn (): int => Delegation::query()->count(),
        ));
        $this->assertSame(1, TenantContext::runForTenant(
            $tenant->id,
            static fn (): int => Delegation::query()->where('status', Delegation::STATUS_ACTIVE)->count(),
        ));
    }

    public function test_revoke_is_idempotent_and_allows_a_new_delegation(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Delegation Revoke');
        [, $delegator] = $this->makeMember($tenant, 'Manager');
        [, $delegate] = $this->makeMember($tenant, 'Manager');

        $service = app(DelegationService::class);

        $delegation = TenantContext::runForTenant($tenant->id, fn (): Delegation => $service->create(
            $delegator,
            $delegate,
            'leave',
            now(),
            now()->addDay(),
        ));

        $revoked = TenantContext::runForTenant($tenant->id, fn (): Delegation => $service->revoke($delegation, $delegator));
        $this->assertSame(Delegation::STATUS_REVOKED, $revoked->status);

        $again = TenantContext::runForTenant($tenant->id, fn (): Delegation => $service->revoke($revoked, $delegator));
        $this->assertSame(Delegation::STATUS_REVOKED, $again->status);

        $next = TenantContext::runForTenant($tenant->id, fn (): Delegation => $service->create(
            $delegator,
            $delegate,
            'leave',
            now()->addHour(),
            now()->addDay(),
        ));

        $this->assertSame(Delegation::STATUS_ACTIVE, $next->status);
        $this->assertNotSame($revoked->id, $next->id);
    }
}
