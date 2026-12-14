<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EmployeeScoped;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Leave account per employee/policy/period (A07, data dictionary §4).
 *
 * `balance_cache` is a cache; the authoritative balance is
 * `opening_balance + SUM(leave_ledger.delta)` and is reconciled after every
 * ledger write. Unlimited policies still keep an account so usage is recorded.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $leave_policy_id
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $unit
 * @property string $opening_balance
 * @property string $balance_cache
 * @property-read LeavePolicy $policy
 * @property-read Employee $employee
 * @property-read Collection<int, LeaveLedger> $ledgerEntries
 */
class LeaveAccount extends Model implements EmployeeScoped
{
    use BelongsToTenant, HasUlids;

    protected $fillable = [
        'employee_id',
        'leave_policy_id',
        'period_start',
        'period_end',
        'unit',
        'opening_balance',
        'balance_cache',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'opening_balance' => 'decimal:2',
            'balance_cache' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(LeavePolicy::class, 'leave_policy_id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LeaveLedger::class);
    }

    public function employeeId(): ?string
    {
        return $this->employee_id;
    }

    public function coversDate(string $date): bool
    {
        return $this->period_start->toDateString() <= $date
            && $this->period_end->toDateString() >= $date;
    }
}
