<?php

namespace Tests\Integration\Audit;

use App\Jobs\PublishOutboxEventJob;
use App\Models\IdempotencyRecord;
use App\Models\Membership;
use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use App\Services\Outbox\IdempotencyConflictException;
use App\Services\Outbox\IdempotencyService;
use App\Services\Outbox\OutboxHandlerRegistry;
use App\Services\Outbox\OutboxService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Proves T10 transactional guarantees on real MySQL/InnoDB: after-commit
 * dispatch, rollback discard, atomic claim across two connections, crash after
 * a non-transactional effect, stale-lease recovery, and the idempotency unique
 * constraint. Run against `almira_test` only.
 */
class OutboxMySqlTest extends AuditMySqlTestCase
{
    private const EFFECTS = 't10_effects';

    protected function setUp(): void
    {
        parent::setUp();

        OutboxHandlerRegistry::flush();
        Queue::fake();

        config(['database.connections.mysql_race' => config('database.connections.mysql')]);
        DB::purge('mysql_race');

        Schema::dropIfExists(self::EFFECTS);
        Schema::create(self::EFFECTS, static function (Blueprint $table): void {
            $table->char('event_id', 26)->primary();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::EFFECTS);
        OutboxHandlerRegistry::flush();

        parent::tearDown();
    }

    private function tenant(): Tenant
    {
        return Tenant::factory()->create([
            'name' => 'Tenant Alpha',
            'timezone' => 'Asia/Jakarta',
            'status' => 'active',
        ]);
    }

    public function test_commit_persists_and_dispatches_but_rollback_discards(): void
    {
        $tenant = $this->tenant();
        $outbox = app(OutboxService::class);

        DB::transaction(function () use ($outbox, $tenant): void {
            $outbox->enqueue($tenant->id, 'leave.approved', ['leave_request_id' => (string) Str::ulid()]);
        });

        $this->assertSame(1, OutboxEvent::withoutGlobalScopes()->count());
        Queue::assertPushed(PublishOutboxEventJob::class);

        try {
            DB::transaction(function () use ($outbox, $tenant): void {
                $outbox->enqueue($tenant->id, 'leave.approved', ['leave_request_id' => (string) Str::ulid()]);

                throw new RuntimeException('domain failure');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(1, OutboxEvent::withoutGlobalScopes()->count());
        Queue::assertPushed(PublishOutboxEventJob::class, 1);
    }

    public function test_two_connections_cannot_claim_the_same_pending_event(): void
    {
        $tenant = $this->tenant();
        $outbox = app(OutboxService::class);

        $calls = 0;
        OutboxHandlerRegistry::register('leave.approved', static function () use (&$calls): void {
            $calls++;
        });

        $event = $outbox->enqueue($tenant->id, 'leave.approved', []);

        $race = DB::connection('mysql_race');
        $race->beginTransaction();
        $race->table('outbox_events')->where('id', $event->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        $lockTimedOut = false;

        try {
            $outbox->publish($event->id, $tenant->id);
        } catch (QueryException) {
            $lockTimedOut = true;
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertTrue($lockTimedOut);
        $this->assertSame(0, $calls);
        $this->assertSame(OutboxEvent::STATUS_PENDING, $event->refresh()->status);

        // Once the competing lock is released only one claim/effect runs.
        $this->assertTrue($outbox->publish($event->id, $tenant->id));
        $this->assertSame(1, $calls);
    }

    public function test_crash_after_external_effect_does_not_duplicate_on_retry(): void
    {
        $tenant = $this->tenant();
        $outbox = app(OutboxService::class);

        $attempts = 0;

        OutboxHandlerRegistry::register('t10.effect', static function (OutboxEvent $event) use (&$attempts): void {
            $attempts++;

            // Simulate a committed external effect on a separate connection.
            // It is deliberately outside the outbox transaction.
            DB::connection('mysql_race')->table(self::EFFECTS)->insertOrIgnore(['event_id' => $event->id]);

            if ($attempts === 1) {
                throw new RuntimeException('worker crashed after external effect');
            }
        });

        $event = $outbox->enqueue($tenant->id, 't10.effect', []);

        try {
            $outbox->publish($event->id, $tenant->id);
            $this->fail('The first attempt should simulate a crash.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(1, DB::table(self::EFFECTS)->count());

        $event->refresh();
        $this->assertSame(OutboxEvent::STATUS_PENDING, $event->status);
        $this->assertTrue($event->available_at->isFuture());

        OutboxEvent::withoutGlobalScopes()->whereKey($event->id)->update([
            'available_at' => now()->subSecond(),
        ]);

        $this->assertTrue($outbox->publish($event->id, $tenant->id));

        // Idempotent handler keyed by event id: still exactly one effect.
        $this->assertSame(1, DB::table(self::EFFECTS)->count());
        $this->assertSame(2, $attempts);
        $this->assertSame(OutboxEvent::STATUS_PUBLISHED, $event->refresh()->status);
    }

    public function test_stale_processing_event_is_recovered_once(): void
    {
        $tenant = $this->tenant();
        $outbox = app(OutboxService::class);

        OutboxHandlerRegistry::register('t10.effect', static function (OutboxEvent $event): void {
            DB::connection('mysql_race')->table(self::EFFECTS)->insertOrIgnore(['event_id' => $event->id]);
        });

        $event = $outbox->enqueue($tenant->id, 't10.effect', []);

        OutboxEvent::withoutGlobalScopes()->whereKey($event->id)->update([
            'status' => OutboxEvent::STATUS_PROCESSING,
            'attempts' => 1,
            'available_at' => now()->subSecond(),
        ]);

        $this->assertTrue($outbox->publish($event->id, $tenant->id));

        $this->assertSame(1, DB::table(self::EFFECTS)->count());
        $event->refresh();
        $this->assertSame(OutboxEvent::STATUS_PUBLISHED, $event->status);
        $this->assertSame(2, $event->attempts);
    }

    public function test_idempotency_unique_constraint_and_conflict(): void
    {
        $tenant = $this->tenant();
        TenantContext::set($tenant->id);

        $user = User::factory()->create();

        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $service = app(IdempotencyService::class);
        $hash = $service->requestHash(['quantity' => 2]);

        $first = DB::transaction(
            static fn (): array => $service->begin($tenant->id, $membership->id, 'leave.submit', 'key-1', $hash),
        );
        $this->assertFalse($first['replayed']);
        $this->assertSame(1, IdempotencyRecord::withoutGlobalScopes()->count());
        $this->assertSame(1, IdempotencyRecord::query()->count());

        $replay = DB::transaction(
            static fn (): array => $service->begin($tenant->id, $membership->id, 'leave.submit', 'key-1', $hash),
        );
        $this->assertTrue($replay['replayed']);

        $this->assertSame(1, IdempotencyRecord::withoutGlobalScopes()->count());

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
}
