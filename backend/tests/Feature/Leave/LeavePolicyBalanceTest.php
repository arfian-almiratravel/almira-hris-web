<?php

namespace Tests\Feature\Leave;

use App\Domain\Leave\LeaveBalanceService;
use App\Domain\Leave\LeaveLedgerService;
use App\Domain\Leave\LeavePolicyCatalog;
use App\Models\LeaveLedger;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeavePolicyBalanceTest extends LeaveTestCase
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

    public function test_policy_catalog_uses_latest_effective_version_per_code(): void
    {
        $tenant = $this->makeTenant('Tenant T14 Policy');
        [$employee, , $membership] = $this->makeEmployeeMember($tenant, 'EMP-T14-1', 'Policy Employee');

        $annualV1 = $this->makePolicy($tenant, ['version' => 1, 'name' => 'Cuti Tahunan v1']);
        $this->makePolicy($tenant, ['version' => 2, 'name' => 'Cuti Tahunan v2', 'effective_from' => '2026-06-01']);
        $unlimited = $this->makePolicy($tenant, [
            'code' => 'UNPAID',
            'name' => 'Cuti Tanpa Upah',
            'balance_type' => LeavePolicy::BALANCE_UNLIMITED,
            'allow_negative' => true,
            'default_grant' => '0.00',
        ]);
        $anniversary = $this->makePolicy($tenant, [
            'code' => 'SICK',
            'name' => 'Cuti Sakit',
            'balance_type' => LeavePolicy::BALANCE_ANNIVERSARY,
            'default_grant' => '6.00',
        ]);

        $policies = TenantContext::runForTenant(
            $tenant->id,
            fn () => app(LeavePolicyCatalog::class)->activePolicies('2026-12-13'),
            $membership,
            'Asia/Jakarta',
        );

        $this->assertCount(3, $policies);
        $annual = $policies->firstWhere('code', 'ANNUAL');
        $this->assertSame(2, $annual->version);
        $this->assertSame('Cuti Tahunan v2', $annual->name);
        $this->assertTrue($policies->firstWhere('code', 'UNPAID')->isUnlimited());
        $this->assertSame(LeavePolicy::BALANCE_ANNIVERSARY, $policies->firstWhere('code', 'SICK')->balance_type);
        $this->assertNotSame($annualV1->id, $annual->id);
        $this->assertSame($unlimited->id, $policies->firstWhere('code', 'UNPAID')->id);
        $this->assertSame($anniversary->id, $policies->firstWhere('code', 'SICK')->id);
        $this->assertSame($employee->id, $membership->employee_id);
    }

    public function test_balance_is_ledger_authoritative_with_pending_requests(): void
    {
        $tenant = $this->makeTenant('Tenant T14 Balance');
        [$employee, , $membership] = $this->makeEmployeeMember($tenant, 'EMP-T14-2', 'Balance Employee');
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy, ['opening_balance' => '12.00', 'balance_cache' => '12.00']);

        $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
            'status' => LeaveRequest::STATUS_AWAITING,
            'quantity' => '2.00',
            'submitted_at' => '2026-12-10 00:00:00',
        ]);

        $balance = TenantContext::runForTenant($tenant->id, function () use ($account, $employee): array {
            DB::transaction(function () use ($account): void {
                app(LeaveLedgerService::class)->record(
                    account: $account,
                    request: null,
                    eventKey: 'leave.approval:seed',
                    deltaMinor: -400,
                    sourceType: LeaveLedger::SOURCE_APPROVAL,
                );
            });

            return app(LeaveBalanceService::class)->balancesFor($employee->id)[0];
        }, $membership, 'Asia/Jakarta');

        $this->assertSame('8.00', $balance['ledger_balance']);
        $this->assertSame('2.00', $balance['pending_quantity']);
        $this->assertSame('6.00', $balance['available_to_request']);
        $this->assertSame('4.00', $balance['used']);
        $this->assertFalse($balance['unlimited']);

        $account->refresh();
        $this->assertSame('8.00', $account->balance_cache);
    }

    public function test_unlimited_policy_does_not_show_fake_zero_balance_but_usage_is_ledger(): void
    {
        $tenant = $this->makeTenant('Tenant T14 Unlimited');
        [$employee, , $membership] = $this->makeEmployeeMember($tenant, 'EMP-T14-3', 'Unlimited Employee');
        $policy = $this->makePolicy($tenant, [
            'code' => 'UNPAID',
            'name' => 'Cuti Tanpa Upah',
            'balance_type' => LeavePolicy::BALANCE_UNLIMITED,
            'allow_negative' => true,
            'default_grant' => '0.00',
        ]);
        $account = $this->makeAccount($tenant, $employee, $policy, ['opening_balance' => '0.00', 'balance_cache' => '0.00']);

        $balance = TenantContext::runForTenant($tenant->id, function () use ($account, $employee): array {
            DB::transaction(function () use ($account): void {
                app(LeaveLedgerService::class)->record(
                    account: $account,
                    request: null,
                    eventKey: 'leave.approval:unlimited',
                    deltaMinor: -200,
                    sourceType: LeaveLedger::SOURCE_APPROVAL,
                );
            });

            return app(LeaveBalanceService::class)->balancesFor($employee->id)[0];
        }, $membership, 'Asia/Jakarta');

        $this->assertTrue($balance['unlimited']);
        $this->assertNull($balance['available_to_request']);
        $this->assertSame('-2.00', $balance['ledger_balance']);
        $this->assertSame('2.00', $balance['used']);
    }

    public function test_retry_with_same_event_key_does_not_double_post_ledger(): void
    {
        $tenant = $this->makeTenant('Tenant T14 Ledger Retry');
        [$employee, , $membership] = $this->makeEmployeeMember($tenant, 'EMP-T14-4', 'Retry Employee');
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);

        $ledgers = TenantContext::runForTenant($tenant->id, function () use ($account): array {
            $rows = [];

            DB::transaction(function () use ($account, &$rows): void {
                $service = app(LeaveLedgerService::class);
                $rows[] = $service->record($account, null, 'leave.approval:retry', -300, LeaveLedger::SOURCE_APPROVAL);
                $rows[] = $service->record($account, null, 'leave.approval:retry', -300, LeaveLedger::SOURCE_APPROVAL);
            });

            return $rows;
        }, $membership, 'Asia/Jakarta');

        $this->assertSame($ledgers[0]->id, $ledgers[1]->id);
        $this->assertSame(1, LeaveLedger::withoutGlobalScopes()->where('event_key', 'leave.approval:retry')->count());
        $this->assertSame('-3.00', LeaveLedger::withoutGlobalScopes()->where('event_key', 'leave.approval:retry')->value('delta'));
    }

    public function test_negative_balance_is_denied_by_default_and_allowed_only_when_policy_permits(): void
    {
        $tenant = $this->makeTenant('Tenant T14 Negative');
        [$employee, , $membership] = $this->makeEmployeeMember($tenant, 'EMP-T14-5', 'Negative Employee');
        $policy = $this->makePolicy($tenant, ['default_grant' => '1.00']);
        $account = $this->makeAccount($tenant, $employee, $policy, ['opening_balance' => '1.00', 'balance_cache' => '1.00']);

        TenantContext::runForTenant($tenant->id, function () use ($account, $policy): void {
            try {
                app(LeaveBalanceService::class)->assertSufficient($account, $policy, 200);
                $this->fail('Expected insufficient balance to be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('balance', $exception->errors());
            }
        }, $membership, 'Asia/Jakarta');

        $allowNegative = $this->makePolicy($tenant, [
            'code' => 'ANNUAL-NEG',
            'allow_negative' => true,
            'default_grant' => '1.00',
        ]);
        $negativeAccount = $this->makeAccount($tenant, $employee, $allowNegative, [
            'opening_balance' => '1.00',
            'balance_cache' => '1.00',
        ]);

        TenantContext::runForTenant($tenant->id, function () use ($negativeAccount, $allowNegative): void {
            app(LeaveBalanceService::class)->assertSufficient($negativeAccount, $allowNegative, 200);
        }, $membership, 'Asia/Jakarta');

        $this->assertTrue(true);
    }
}
