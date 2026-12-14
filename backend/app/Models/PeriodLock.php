<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Monthly attendance period lock (A06, data dictionary §3).
 *
 * A single row per tenant/month records the current lock state; actor/time
 * history lives in the audit trail. Unlock keeps the row and requires a
 * reason.
 *
 * @property string $id
 * @property string $tenant_id
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $status
 * @property string|null $locked_by_membership_id
 * @property Carbon|null $locked_at
 * @property string|null $unlocked_by_membership_id
 * @property Carbon|null $unlocked_at
 * @property string|null $unlock_reason
 */
class PeriodLock extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    public const STATUS_LOCKED = 'locked';

    public const STATUS_UNLOCKED = 'unlocked';

    protected $fillable = [
        'period_start',
        'period_end',
        'status',
        'locked_by_membership_id',
        'locked_at',
        'unlocked_by_membership_id',
        'unlocked_at',
        'unlock_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'locked_at' => 'datetime',
            'unlocked_at' => 'datetime',
        ];
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'locked_by_membership_id');
    }

    public function unlockedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'unlocked_by_membership_id');
    }

    public function isLocked(): bool
    {
        return $this->status === self::STATUS_LOCKED;
    }
}
