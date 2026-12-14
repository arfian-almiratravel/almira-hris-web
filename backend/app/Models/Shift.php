<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Shift master (A06, data dictionary §3).
 *
 * Times are tenant-local; `spans_next_day` is computed from `end_time <=
 * start_time`. Masters are archived (`archived_at`) rather than deleted.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $start_time
 * @property string $end_time
 * @property bool $spans_next_day
 * @property int $break_minutes
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property Carbon|null $archived_at
 */
class Shift extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    protected $fillable = [
        'name',
        'start_time',
        'end_time',
        'spans_next_day',
        'break_minutes',
        'effective_from',
        'effective_to',
        'archived_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'spans_next_day' => 'boolean',
            'break_minutes' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ScheduleAssignment::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Shift start/end as HH:MM (tenant-local display).
     *
     * @return array{start: string, end: string}
     */
    public function timeRange(): array
    {
        return [
            'start' => substr((string) $this->start_time, 0, 5),
            'end' => substr((string) $this->end_time, 0, 5),
        ];
    }
}
