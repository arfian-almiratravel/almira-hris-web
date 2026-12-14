<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EmployeeScoped;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One employee schedule assignment per work date (A06).
 *
 * Status transitions happen on the same row so the unique
 * `(tenant, employee, work_date)` invariant holds and nothing is hard deleted.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $shift_id
 * @property Carbon $work_date
 * @property string $status
 */
class ScheduleAssignment extends Model implements EmployeeScoped
{
    use BelongsToTenant, HasUlids;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_CHANGED = 'changed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'employee_id',
        'shift_id',
        'work_date',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function employeeId(): ?string
    {
        return $this->employee_id;
    }
}
