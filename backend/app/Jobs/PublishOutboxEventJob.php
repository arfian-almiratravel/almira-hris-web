<?php

namespace App\Jobs;

use App\Services\Outbox\OutboxService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

/**
 * Publish one outbox event for a trusted tenant (AC-P18-3/4/7, AC-X14).
 *
 * The job carries the tenant id explicitly (never request input) and always
 * runs inside `TenantContext::runForTenant()`, so tenant A can never see or
 * publish tenant B's event. Retries are idempotent because `OutboxService`
 * skips already-published rows; backoff is applied between attempts and
 * `failed()` records a redacted dead-letter error.
 */
class PublishOutboxEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60, 120];

    public function __construct(
        public string $outboxEventId,
        public string $tenantId,
        public ?string $correlationId = null,
    ) {}

    public function handle(OutboxService $outbox): void
    {
        if ($this->tenantId === '') {
            throw new RuntimeException('Outbox job requires a trusted tenant context.');
        }

        $outbox->publish($this->outboxEventId, $this->tenantId, $this->correlationId);
    }

    /**
     * Called once retries are exhausted: keep a safe dead-letter record. The
     * error is redacted before it reaches the database.
     */
    public function failed(?Throwable $exception = null): void
    {
        if ($this->tenantId === '') {
            return;
        }

        app(OutboxService::class)->markDeadLetter(
            $this->outboxEventId,
            $this->tenantId,
            $exception ?? new RuntimeException('Outbox publication failed without an exception.'),
        );
    }
}
