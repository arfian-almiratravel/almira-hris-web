<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Time-bound, per-feature approval delegation (A04, data dictionary §5).
 *
 * The delegate may act for the delegator only while `status=active` and UTC
 * `starts_at <= now <= ends_at`. Revoked/expired/future rows stay in the table
 * so the engine can return a specific 409 instead of a generic 403.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $delegator_membership_id
 * @property string $delegate_membership_id
 * @property string $feature
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $status
 * @property-read Membership $delegator
 * @property-read Membership $delegate
 */
class Delegation extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'delegator_membership_id',
        'delegate_membership_id',
        'feature',
        'starts_at',
        'ends_at',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function delegator(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'delegator_membership_id');
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'delegate_membership_id');
    }

    public function scopeActiveWindow(Builder $query, ?Carbon $now = null): Builder
    {
        $moment = $now ?? now();

        return $query
            ->where('status', self::STATUS_ACTIVE)
            ->where('starts_at', '<=', $moment)
            ->where('ends_at', '>=', $moment);
    }

    public function isActiveAt(?Carbon $now = null): bool
    {
        $moment = $now ?? now();

        return $this->status === self::STATUS_ACTIVE
            && $this->starts_at->lessThanOrEqualTo($moment)
            && $this->ends_at->greaterThanOrEqualTo($moment);
    }

    public function isExpiredAt(?Carbon $now = null): bool
    {
        return $this->ends_at->lessThan($now ?? now());
    }
}
