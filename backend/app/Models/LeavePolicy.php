<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Versioned leave policy (A07, data dictionary §4).
 *
 * A policy change inserts a new version; historical requests keep the exact
 * policy row (`leave_policy_id` + `leave_policy_version`) and snapshot they
 * were created with, so balances and names never change retroactively.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property string $name
 * @property string $balance_type
 * @property string $unit
 * @property array<string, mixed>|null $accrual_rule
 * @property array<string, mixed>|null $expiry_rule
 * @property bool $allow_negative
 * @property bool $allow_half_day
 * @property bool $allow_hour
 * @property string $default_grant
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property int $version
 * @property Carbon|null $archived_at
 * @property-read Collection<int, LeaveAccount> $accounts
 */
class LeavePolicy extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    public const BALANCE_FIXED = 'fixed';

    public const BALANCE_ANNIVERSARY = 'anniversary';

    public const BALANCE_UNLIMITED = 'unlimited';

    public const BALANCE_TYPES = [
        self::BALANCE_FIXED,
        self::BALANCE_ANNIVERSARY,
        self::BALANCE_UNLIMITED,
    ];

    public const UNIT_DAY = 'day';

    protected $fillable = [
        'code',
        'name',
        'balance_type',
        'unit',
        'accrual_rule',
        'expiry_rule',
        'allow_negative',
        'allow_half_day',
        'allow_hour',
        'default_grant',
        'effective_from',
        'effective_to',
        'version',
        'archived_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accrual_rule' => 'array',
            'expiry_rule' => 'array',
            'allow_negative' => 'boolean',
            'allow_half_day' => 'boolean',
            'allow_hour' => 'boolean',
            'default_grant' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(LeaveAccount::class);
    }

    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        return $query
            ->where('effective_from', '<=', $date)
            ->where(static function (Builder $inner) use ($date): void {
                $inner->whereNull('effective_to')->orWhere('effective_to', '>=', $date);
            });
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function isEffectiveOn(string $date): bool
    {
        if ($this->archived_at !== null) {
            return false;
        }

        $from = $this->effective_from->toDateString();
        $to = $this->effective_to?->toDateString();

        return $from <= $date && ($to === null || $to >= $date);
    }

    public function isUnlimited(): bool
    {
        return $this->balance_type === self::BALANCE_UNLIMITED;
    }

    /**
     * Immutable snapshot stored on a request so later edits cannot rewrite it.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'balance_type' => $this->balance_type,
            'unit' => $this->unit,
            'allow_negative' => (bool) $this->allow_negative,
            'allow_half_day' => (bool) $this->allow_half_day,
            'allow_hour' => (bool) $this->allow_hour,
            'version' => (int) $this->version,
            'effective_from' => $this->effective_from->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
        ];
    }
}
