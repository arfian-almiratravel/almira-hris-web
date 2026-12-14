<?php

namespace Tests\Feature\Audit;

use App\Jobs\PublishOutboxEventJob;
use App\Models\OutboxEvent;
use App\Models\TenantContext;
use App\Services\Outbox\OutboxHandlerRegistry;
use App\Services\Outbox\OutboxService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

class OutboxTest extends AuditTestCase
{
    public function test_outbox_is_written_in_transaction_and_dispatched_only_after_commit(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $outbox = app(OutboxService::class);
        $correlation = (string) Str::ulid();
        $eventId = null;

        DB::transaction(function () use ($outbox, $tenant, $correlation, &$eventId): void {
            $event = $outbox->enqueue(
                $tenant->id,
                'leave.approved',
                ['leave_request_id' => (string) Str::ulid()],
                correlationId: $correlation,
            );

            $eventId = $event->id;

            // Inside the transaction the publish job must not be queued yet.
            Queue::assertNotPushed(PublishOutboxEventJob::class);
            $this->assertSame(1, OutboxEvent::withoutGlobalScopes()->count());
        });

        Queue::assertPushed(
            PublishOutboxEventJob::class,
            static fn (PublishOutboxEventJob $job): bool => $job->outboxEventId === $eventId
                && $job->tenantId === $tenant->id
                && $job->correlationId === $correlation,
        );

        $this->assertSame(
            OutboxEvent::STATUS_PENDING,
            OutboxEvent::withoutGlobalScopes()->findOrFail($eventId)->status,
        );
    }

    public function test_rolled_back_transaction_leaves_no_outbox_row_and_no_job(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $outbox = app(OutboxService::class);

        try {
            DB::transaction(function () use ($outbox, $tenant): void {
                $outbox->enqueue($tenant->id, 'leave.approved', ['leave_request_id' => 'x']);

                throw new RuntimeException('domain failure');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, OutboxEvent::withoutGlobalScopes()->count());
        Queue::assertNothingPushed();
    }

    public function test_publish_is_idempotent_and_runs_the_effect_once(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $outbox = app(OutboxService::class);

        $calls = 0;
        OutboxHandlerRegistry::register('leave.approved', static function () use (&$calls): void {
            $calls++;
        });

        $event = $outbox->enqueue($tenant->id, 'leave.approved', []);

        $this->assertTrue($outbox->publish($event->id, $tenant->id));
        $this->assertFalse($outbox->publish($event->id, $tenant->id));

        $this->assertSame(1, $calls);
        $this->assertSame(OutboxEvent::STATUS_PUBLISHED, $event->refresh()->status);
        $this->assertNotNull($event->published_at);
    }

    public function test_failed_publish_redacts_error_and_can_retry_to_success(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $outbox = app(OutboxService::class);

        $calls = 0;
        OutboxHandlerRegistry::register('leave.approved', static function () use (&$calls): void {
            $calls++;

            if ($calls === 1) {
                throw new RuntimeException('token=super-secret-value boom');
            }
        });

        $event = $outbox->enqueue($tenant->id, 'leave.approved', []);

        try {
            $outbox->publish($event->id, $tenant->id);
            $this->fail('Expected first publish to fail.');
        } catch (RuntimeException) {
            // expected
        }

        $event->refresh();
        $this->assertSame(OutboxEvent::STATUS_PENDING, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertStringNotContainsString('super-secret-value', (string) $event->last_error);
        $this->assertStringContainsString('[redacted]', (string) $event->last_error);
        $this->assertTrue($event->available_at->isFuture());

        // Simulate the backoff window elapsing before the queue retry.
        OutboxEvent::withoutGlobalScopes()->whereKey($event->id)->update([
            'available_at' => now()->subSecond(),
        ]);

        $this->assertTrue($outbox->publish($event->id, $tenant->id));

        $event->refresh();
        $this->assertSame(OutboxEvent::STATUS_PUBLISHED, $event->status);
        $this->assertSame(2, $event->attempts);
        $this->assertSame(2, $calls);
    }

    public function test_active_lease_processing_event_is_not_reclaimed(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $outbox = app(OutboxService::class);

        $calls = 0;
        OutboxHandlerRegistry::register('leave.approved', static function () use (&$calls): void {
            $calls++;
        });

        $event = $outbox->enqueue($tenant->id, 'leave.approved', []);

        OutboxEvent::withoutGlobalScopes()->whereKey($event->id)->update([
            'status' => OutboxEvent::STATUS_PROCESSING,
            'attempts' => 1,
            'available_at' => now()->addSeconds(OutboxService::LEASE_SECONDS),
        ]);

        $this->assertFalse($outbox->publish($event->id, $tenant->id));
        $this->assertSame(0, $calls);
        $this->assertSame(OutboxEvent::STATUS_PROCESSING, $event->refresh()->status);
    }

    public function test_stale_processing_event_is_recovered_with_idempotent_handler(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $outbox = app(OutboxService::class);

        /** @var array<string, int> $effects */
        $effects = [];
        OutboxHandlerRegistry::register('leave.approved', static function (OutboxEvent $event) use (&$effects): void {
            // Idempotent, keyed by event id: a reclaimed stale lease must not
            // double-apply an external effect.
            $effects[$event->id] = ($effects[$event->id] ?? 0) + 1;
        });

        $event = $outbox->enqueue($tenant->id, 'leave.approved', []);

        // Simulate a worker that claimed the row and crashed: lease expired.
        OutboxEvent::withoutGlobalScopes()->whereKey($event->id)->update([
            'status' => OutboxEvent::STATUS_PROCESSING,
            'attempts' => 1,
            'available_at' => now()->subSecond(),
        ]);

        $this->assertTrue($outbox->publish($event->id, $tenant->id));
        $this->assertSame(1, $effects[$event->id] ?? 0);

        $event->refresh();
        $this->assertSame(OutboxEvent::STATUS_PUBLISHED, $event->status);
        $this->assertSame(2, $event->attempts);
    }

    public function test_tenant_a_job_cannot_publish_tenant_b_event(): void
    {
        Queue::fake();

        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $outbox = app(OutboxService::class);

        $event = $outbox->enqueue($beta->id, 'leave.approved', []);

        $job = new PublishOutboxEventJob($event->id, $alpha->id);
        $job->handle($outbox);

        $this->assertSame(OutboxEvent::STATUS_PENDING, $event->refresh()->status);
        $this->assertNull(TenantContext::tenantId());

        $jobB = new PublishOutboxEventJob($event->id, $beta->id);
        $jobB->handle($outbox);

        $this->assertSame(OutboxEvent::STATUS_PUBLISHED, $event->refresh()->status);
        $this->assertNull(TenantContext::tenantId());
    }

    public function test_job_without_tenant_context_refuses_to_publish(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $event = app(OutboxService::class)->enqueue($tenant->id, 'leave.approved', []);

        $job = new PublishOutboxEventJob($event->id, '');

        $this->expectException(RuntimeException::class);
        $job->handle(app(OutboxService::class));
    }

    public function test_dead_letter_marks_failed_with_redacted_error(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $event = app(OutboxService::class)->enqueue($tenant->id, 'leave.approved', []);

        $job = new PublishOutboxEventJob($event->id, $tenant->id);
        $job->failed(new RuntimeException('password=hunter2 worker crashed'));

        $event->refresh();
        $this->assertSame(OutboxEvent::STATUS_FAILED, $event->status);
        $this->assertStringNotContainsString('hunter2', (string) $event->last_error);
        $this->assertStringContainsString('[redacted]', (string) $event->last_error);
    }

    public function test_correlation_id_flows_to_the_handler_and_payload(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $outbox = app(OutboxService::class);
        $correlation = (string) Str::ulid();

        $seen = null;
        OutboxHandlerRegistry::register('leave.approved', static function (OutboxEvent $event, ?string $id) use (&$seen): void {
            $seen = [$event->id, $id];
        });

        $event = $outbox->enqueue($tenant->id, 'leave.approved', [], correlationId: $correlation);

        $this->assertTrue($outbox->publish($event->id, $tenant->id, $correlation));

        $this->assertSame([$event->id, $correlation], $seen);
        $this->assertSame($correlation, $event->refresh()->payload['correlation_id']);
    }

    public function test_outbox_payload_is_redacted(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant();
        $event = app(OutboxService::class)->enqueue($tenant->id, 'leave.approved', [
            'leave_request_id' => 'lr-1',
            'password' => 'hunter2',
            'employee' => ['nik' => '3200000000000001', 'name' => 'Synthetic'],
        ]);

        $payload = $event->refresh()->payload;
        $encoded = json_encode($payload) ?: '';

        $this->assertSame('lr-1', $payload['leave_request_id']);
        $this->assertStringNotContainsString('hunter2', $encoded);
        $this->assertStringNotContainsString('3200000000000001', $encoded);
        $this->assertSame('[redacted]', $payload['password']);
    }
}
