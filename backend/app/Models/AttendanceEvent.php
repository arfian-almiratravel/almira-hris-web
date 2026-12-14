<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EmployeeScoped;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only attendance event (A06, data dictionary §3).
 *
 * The original event never changes: corrections are new rows with
 * `source=correction` and `corrects_event_id`. The model refuses update/delete
 * so application code cannot rewrite history.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $client_event_id
 * @property string|null $external_id
 * @property string $event_type
 * @property Carbon $occurred_at
 * @property Carbon $received_at
 * @property Carbon $work_date
 * @property string $source
 * @property string|null $source_ip
 * @property string|null $source_user_agent
 * @property string|null $corrects_event_id
 * @property string $status
 */
class AttendanceEvent extends Model implements EmployeeScoped
{
    use BelongsToTenant, HasUlids;

    public const TYPE_CLOCK_IN = 'clock_in';

    public const TYPE_CLOCK_OUT = 'clock_out';

    public const SOURCE_WEB = 'web';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_IMPORT = 'import';

    public const SOURCE_CORRECTION = 'correction';

    public const STATUS_RECORDED = 'recorded';

    /** Events are append-only; there is no updated_at column. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'employee_id',
        'client_event_id',
        'external_id',
        'event_type',
        'occurred_at',
        'received_at',
        'work_date',
        'source',
        'source_ip',
        'source_user_agent',
        'corrects_event_id',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
            'work_date' => 'date',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Attendance events are append-only and cannot be updated.');
        });

        static::deleting(static function (): void {
            throw new LogicException('Attendance events are append-only and cannot be deleted.');
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function correctedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrects_event_id');
    }

    public function employeeId(): ?string
    {
        return $this->employee_id;
    }
}
