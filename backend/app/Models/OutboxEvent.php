<?php

namespace App\Models;

use App\Jobs\PublishOutboxEventJob;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Transactional outbox row (A08, AC-P18-3, AC-X14).
 *
 * Written inside the domain transaction, then published after commit by
 * {@see PublishOutboxEventJob}. `status` protects against double
 * publishing on retry; `attempts`/`last_error` support backoff and dead-letter.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $event_type
 * @property array<string, mixed> $payload
 * @property string $status
 * @property CarbonInterface $available_at
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonInterface|null $published_at
 */
class OutboxEvent extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FAILED = 'failed';

    /** Outbox rows are append-once; there is no updated_at column. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'event_type',
        'payload',
        'status',
        'available_at',
        'attempts',
        'last_error',
        'published_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'available_at' => 'datetime',
            'published_at' => 'datetime',
            'attempts' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isAvailable(?CarbonInterface $now = null): bool
    {
        return $this->available_at->lessThanOrEqualTo($now ?? now());
    }
}
