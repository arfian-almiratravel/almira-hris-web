<?php

namespace App\Services\Outbox;

use App\Jobs\PublishOutboxEventJob;
use App\Models\OutboxEvent;
use App\Models\TenantContext;
use App\Services\Audit\Redactor;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Transactional outbox writer/publisher (A08, AC-P18-3/6, AC-X14).
 *
 * Delivery is **at-least-once** with an atomic claim + lease:
 *
 *  1. `claim()` opens a short transaction, locks the row `FOR UPDATE`, and only
 *     moves it forward when it is `pending` (available) or a **stale**
 *     `processing` row whose lease expired. It sets `processing`, increments
 *     `attempts`, and pushes `available_at` forward by the lease duration. The
 *     claim transaction commits before the handler runs, so a second worker
 *     (even on another connection) can never claim the same row.
 *  2. The handler runs inside its own `DB::transaction` together with the
 *     `published` status update. A DB-backed effect therefore commits/rolls
 *     back atomically with the event, so a crash after the effect but before
 *     commit cannot leave a duplicate.
 *  3. If the handler throws, the effect transaction rolls back, the row is
 *     released to `pending` with a backoff, and the exception is rethrown so
 *     the queue retries. A crash between claim and effect leaves a `processing`
 *     row that is recoverable once the lease expires.
 *
 * Handlers that perform a non-transactional (external) effect MUST be
 * idempotent keyed by the outbox event id: the lease recovery path may invoke
 * them again. `PublishOutboxEventJob` passes the event id to the handler.
 *
 * `enqueue()` must be called inside the domain transaction. It writes the row
 * and schedules publication through `DB::afterCommit()`, so a rollback removes
 * the row and never dispatches a job.
 */
final class OutboxService
{
    /** Lease window before a crashed `processing` row may be reclaimed. */
    public const LEASE_SECONDS = 60;

    /** Delay before a failed event is retried by a later worker. */
    public const RETRY_BACKOFF_SECONDS = 10;

    public function __construct(private readonly Redactor $redactor) {}

    /**
     * Write an outbox row in the current transaction and schedule its publish.
     *
     * @param  array<string, mixed>  $payload  Minimal, non-PII payload.
     */
    public function enqueue(
        string $tenantId,
        string $eventType,
        array $payload = [],
        ?DateTimeInterface $availableAt = null,
        ?string $correlationId = null,
    ): OutboxEvent {
        $cleanPayload = $this->redactor->redact($payload);

        if ($correlationId !== null && ! array_key_exists('correlation_id', $cleanPayload)) {
            $cleanPayload['correlation_id'] = $correlationId;
        }

        $event = new OutboxEvent;
        $event->forceFill([
            'tenant_id' => $tenantId,
            'event_type' => Str::limit($eventType, 80, ''),
            'payload' => $cleanPayload,
            'status' => OutboxEvent::STATUS_PENDING,
            'available_at' => $availableAt ?? now(),
            'attempts' => 0,
            'created_at' => now(),
        ]);
        $event->save();

        $this->schedulePublish($event->id, $tenantId, $correlationId);

        return $event;
    }

    /**
     * Atomically claim and publish one event for a trusted tenant.
     *
     * Returns true only when this call transitioned the event to `published`.
     */
    public function publish(string $eventId, string $tenantId, ?string $correlationId = null): bool
    {
        return TenantContext::runForTenant($tenantId, function () use ($eventId, $tenantId, $correlationId): bool {
            $event = $this->claim($eventId, $tenantId);

            if (! $event instanceof OutboxEvent) {
                // Unknown/cross-tenant id, already published, queued elsewhere,
                // or in a not-yet-expired lease: fail closed, no effect.
                return false;
            }

            try {
                DB::transaction(function () use ($event, $correlationId): void {
                    $handler = OutboxHandlerRegistry::handler($event->event_type);

                    if ($handler !== null) {
                        $handler($event, $correlationId);
                    }

                    $event->forceFill([
                        'status' => OutboxEvent::STATUS_PUBLISHED,
                        'published_at' => now(),
                        'last_error' => null,
                    ])->save();
                });
            } catch (Throwable $exception) {
                $this->release($eventId, $tenantId, $exception);

                throw $exception;
            }

            return true;
        });
    }

    /**
     * Dead-letter callback used by the queue worker once retries are exhausted.
     */
    public function markDeadLetter(string $eventId, string $tenantId, Throwable $exception): void
    {
        if ($tenantId === '') {
            return;
        }

        TenantContext::runForTenant($tenantId, function () use ($eventId, $tenantId, $exception): void {
            $event = $this->lockEvent($eventId, $tenantId);

            if (! $event instanceof OutboxEvent || $event->isPublished()) {
                return;
            }

            $event->forceFill([
                'status' => OutboxEvent::STATUS_FAILED,
                'last_error' => $this->redactor->redactMessage($exception->getMessage()),
            ])->save();
        });
    }

    /**
     * Atomic claim in its own committed transaction.
     */
    private function claim(string $eventId, string $tenantId): ?OutboxEvent
    {
        return DB::transaction(function () use ($eventId, $tenantId): ?OutboxEvent {
            $event = $this->lockEvent($eventId, $tenantId);

            if (! $event instanceof OutboxEvent) {
                return null;
            }

            $now = now();

            if (! $this->isClaimable($event, $now)) {
                return null;
            }

            $event->forceFill([
                'status' => OutboxEvent::STATUS_PROCESSING,
                'attempts' => $event->attempts + 1,
                'available_at' => $now->copy()->addSeconds(self::LEASE_SECONDS),
            ])->save();

            return $event;
        });
    }

    private function isClaimable(OutboxEvent $event, CarbonInterface $now): bool
    {
        if ($event->status === OutboxEvent::STATUS_PENDING) {
            return ! $event->available_at->isFuture();
        }

        if ($event->status === OutboxEvent::STATUS_PROCESSING) {
            // Stale lease from a crashed worker: reclaim, handler must be idempotent.
            return $event->available_at->lessThanOrEqualTo($now);
        }

        // published / failed are never auto-claimed.
        return false;
    }

    /**
     * Return a failed effect to `pending` with a backoff so a retry can claim it.
     */
    private function release(string $eventId, string $tenantId, Throwable $exception): void
    {
        DB::transaction(function () use ($eventId, $tenantId, $exception): void {
            $event = $this->lockEvent($eventId, $tenantId);

            if (! $event instanceof OutboxEvent || $event->isPublished()) {
                return;
            }

            $event->forceFill([
                'status' => OutboxEvent::STATUS_PENDING,
                'available_at' => now()->addSeconds(self::RETRY_BACKOFF_SECONDS),
                'last_error' => $this->redactor->redactMessage($exception->getMessage()),
            ])->save();
        });
    }

    private function lockEvent(string $eventId, string $tenantId): ?OutboxEvent
    {
        $event = OutboxEvent::query()
            ->forTenant($tenantId)
            ->whereKey($eventId)
            ->lockForUpdate()
            ->first();

        return $event instanceof OutboxEvent ? $event : null;
    }

    private function schedulePublish(string $eventId, string $tenantId, ?string $correlationId): void
    {
        $dispatch = static function () use ($eventId, $tenantId, $correlationId): void {
            PublishOutboxEventJob::dispatch($eventId, $tenantId, $correlationId);
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($dispatch);

            return;
        }

        $dispatch();
    }
}
