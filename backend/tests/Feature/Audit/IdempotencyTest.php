<?php

namespace Tests\Feature\Audit;

use App\Models\IdempotencyRecord;
use App\Services\Outbox\IdempotencyConflictException;
use App\Services\Outbox\IdempotencyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

class IdempotencyTest extends AuditTestCase
{
    public function test_same_key_and_payload_replays_without_a_second_record(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $service = app(IdempotencyService::class);
        $hash = $service->requestHash(['leave_request' => 'lr-1', 'quantity' => 2]);

        $first = DB::transaction(
            static fn (): array => $service->begin($tenant->id, $membership->id, 'leave.submit', 'key-1', $hash),
        );

        $this->assertFalse($first['replayed']);

        $resultId = (string) Str::ulid();

        DB::transaction(static function () use ($service, $first, $resultId): void {
            $service->complete($first['record'], 'leave_request', $resultId);
        });

        $second = DB::transaction(
            static fn (): array => $service->begin($tenant->id, $membership->id, 'leave.submit', 'key-1', $hash),
        );

        $this->assertTrue($second['replayed']);
        $this->assertSame($first['record']->id, $second['record']->id);
        $this->assertSame('leave_request', $second['record']->result_type);
        $this->assertSame($resultId, $second['record']->result_id);
        $this->assertSame(1, IdempotencyRecord::withoutGlobalScopes()->count());
    }

    public function test_same_key_with_a_different_payload_conflicts(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $service = app(IdempotencyService::class);

        DB::transaction(static function () use ($service, $tenant, $membership): void {
            $service->begin(
                $tenant->id,
                $membership->id,
                'leave.submit',
                'key-1',
                $service->requestHash(['quantity' => 2]),
            );
        });

        $this->expectException(IdempotencyConflictException::class);

        DB::transaction(static function () use ($service, $tenant, $membership): void {
            $service->begin(
                $tenant->id,
                $membership->id,
                'leave.submit',
                'key-1',
                $service->requestHash(['quantity' => 3]),
            );
        });
    }

    public function test_different_keys_create_separate_records(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $service = app(IdempotencyService::class);
        $hash = $service->requestHash(['quantity' => 2]);

        DB::transaction(static function () use ($service, $tenant, $membership, $hash): void {
            $service->begin($tenant->id, $membership->id, 'leave.submit', 'key-1', $hash);
            $service->begin($tenant->id, $membership->id, 'leave.submit', 'key-2', $hash);
        });

        $this->assertSame(2, IdempotencyRecord::withoutGlobalScopes()->count());
    }

    public function test_the_same_key_is_scoped_per_tenant(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        [, $alphaMembership] = $this->makeMember($alpha);
        [, $betaMembership] = $this->makeMember($beta);

        $service = app(IdempotencyService::class);
        $hash = $service->requestHash(['quantity' => 2]);

        $first = DB::transaction(
            static fn (): array => $service->begin($alpha->id, $alphaMembership->id, 'leave.submit', 'shared-key', $hash),
        );
        $second = DB::transaction(
            static fn (): array => $service->begin($beta->id, $betaMembership->id, 'leave.submit', 'shared-key', $hash),
        );

        $this->assertFalse($first['replayed']);
        $this->assertFalse($second['replayed']);
        $this->assertNotSame($first['record']->id, $second['record']->id);
        $this->assertSame(2, IdempotencyRecord::withoutGlobalScopes()->count());
    }

    public function test_request_hash_is_stable_regardless_of_key_order(): void
    {
        $service = app(IdempotencyService::class);

        $a = $service->requestHash(['b' => 2, 'a' => 1]);
        $b = $service->requestHash(['a' => 1, 'b' => 2]);

        $this->assertSame($a, $b);
        $this->assertNotSame($a, $service->requestHash(['a' => 2, 'b' => 1]));
    }

    public function test_begin_refuses_to_run_outside_the_mutation_transaction(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $service = app(IdempotencyService::class);

        $this->expectException(LogicException::class);

        $service->begin(
            $tenant->id,
            $membership->id,
            'leave.submit',
            'key-1',
            $service->requestHash(['quantity' => 2]),
        );
    }

    public function test_failed_operation_does_not_permanently_consume_the_key(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $service = app(IdempotencyService::class);
        $hash = $service->requestHash(['quantity' => 2]);

        try {
            DB::transaction(static function () use ($service, $tenant, $membership, $hash): void {
                $service->begin($tenant->id, $membership->id, 'leave.submit', 'key-1', $hash);

                throw new RuntimeException('mutation failed');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, IdempotencyRecord::withoutGlobalScopes()->count());

        $retry = DB::transaction(
            static fn (): array => $service->begin($tenant->id, $membership->id, 'leave.submit', 'key-1', $hash),
        );

        $this->assertFalse($retry['replayed']);
        $this->assertSame(1, IdempotencyRecord::withoutGlobalScopes()->count());
    }

    public function test_execute_runs_the_mutation_once_and_replays_on_retry(): void
    {
        $tenant = $this->makeTenant();
        [, $membership] = $this->makeMember($tenant);

        $service = app(IdempotencyService::class);
        $runs = 0;

        $payload = ['quantity' => 2];

        $first = $service->execute(
            $tenant->id,
            $membership->id,
            'leave.submit',
            'key-1',
            $payload,
            static function () use (&$runs): string {
                $runs++;

                return 'leave-request-1';
            },
        );

        $second = $service->execute(
            $tenant->id,
            $membership->id,
            'leave.submit',
            'key-1',
            $payload,
            static function () use (&$runs): string {
                $runs++;

                return 'should-not-run';
            },
        );

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame(1, $runs);
        $this->assertSame(1, IdempotencyRecord::withoutGlobalScopes()->count());
    }
}
