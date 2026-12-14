<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only leave ledger (A07, data dictionary §4).
 *
 * The ledger is the authoritative balance source. `(tenant_id, event_key)` is
 * unique so approval/cancel/reversal can be applied exactly once. Application
 * code must never update or delete a ledger row: a reversal is a new entry.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $leave_account_id
 * @property string|null $leave_request_id
 * @property string $event_key
 * @property string $delta
 * @property string $balance_after
 * @property string $source_type
 * @property string|null $created_by_membership_id
 * @property Carbon $created_at
 */
class LeaveLedger extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    protected $table = 'leave_ledger';

    public const SOURCE_APPROVAL = 'approval';

    public const SOURCE_CANCELLATION = 'cancellation';

    public const SOURCE_REVERSAL = 'reversal';

    public const SOURCE_ACCRUAL = 'accrual';

    public const SOURCE_ADJUSTMENT = 'adjustment';

    public const SOURCE_TYPES = [
        self::SOURCE_APPROVAL,
        self::SOURCE_CANCELLATION,
        self::SOURCE_REVERSAL,
        self::SOURCE_ACCRUAL,
        self::SOURCE_ADJUSTMENT,
    ];

    /** Ledger rows are written once; there is no updated_at column. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'leave_account_id',
        'leave_request_id',
        'event_key',
        'delta',
        'balance_after',
        'source_type',
        'created_by_membership_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delta' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Leave ledger is append-only; write a compensating entry instead.');
        });

        static::deleting(static function (): void {
            throw new LogicException('Leave ledger is append-only; write a compensating entry instead.');
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LeaveAccount::class, 'leave_account_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class, 'leave_request_id');
    }
}
