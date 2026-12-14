<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\EmploymentAssignmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $org_unit_id
 * @property string $job_position_id
 * @property string|null $job_level_id
 * @property string|null $grade_id
 * @property string|null $manager_employee_id
 * @property string|null $org_unit_name
 * @property string|null $job_position_name
 * @property string|null $job_level_name
 * @property string|null $grade_name
 * @property string|null $manager_name
 * @property Carbon|null $effective_from
 * @property Carbon|null $effective_to
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee $employee
 * @property-read Employee|null $manager
 * @property-read OrgUnit $orgUnit
 * @property-read JobPosition $jobPosition
 * @property-read JobLevel|null $jobLevel
 * @property-read Grade|null $grade
 */
class EmploymentAssignment extends Model
{
    /** @use HasFactory<EmploymentAssignmentFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    protected $fillable = [
        'employee_id',
        'org_unit_id',
        'job_position_id',
        'job_level_id',
        'grade_id',
        'manager_employee_id',
        'org_unit_name',
        'job_position_name',
        'job_level_name',
        'grade_name',
        'manager_name',
        'effective_from',
        'effective_to',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_employee_id');
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function jobLevel(): BelongsTo
    {
        return $this->belongsTo(JobLevel::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * Assignment effective on a tenant-local date.
     */
    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        return $query
            ->where('effective_from', '<=', $date)
            ->where(static function (Builder $inner) use ($date): void {
                $inner->whereNull('effective_to')->orWhere('effective_to', '>=', $date);
            });
    }

    public function isEffectiveOn(string $date): bool
    {
        $from = $this->effective_from?->toDateString();

        if ($from === null || $from > $date) {
            return false;
        }

        $to = $this->effective_to?->toDateString();

        return $to === null || $to >= $date;
    }
}
