<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\OwnedByMembership;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fixed CSV export job (T15 contract §0/§2.5, AC-T15-1/2/4, AC-P18-4).
 *
 * `status` is the authoritative export state; notifications never replace it.
 * A file row exists only after a successful run, is private, and expires
 * quickly. Retry is allowed only for `failed` and is Admin-only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $requested_by_membership_id
 * @property string $report_type
 * @property string $format
 * @property array<string, mixed> $filters
 * @property string $filters_hash
 * @property string|null $active_key
 * @property string|null $requested_scope
 * @property string|null $requested_scope_hash
 * @property string $status
 * @property int $attempts
 * @property string|null $correlation_id
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $expires_at
 * @property string|null $file_id
 * @property string|null $error_message
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read FileObject|null $file
 */
class ReportExport extends Model implements OwnedByMembership
{
    use BelongsToTenant, HasUlids;

    public const TYPE_ATTENDANCE = 'attendance';

    public const TYPE_LEAVE = 'leave';

    /** @var list<string> */
    public const TYPES = [self::TYPE_ATTENDANCE, self::TYPE_LEAVE];

    public const FORMAT_CSV = 'csv';

    /** @var list<string> */
    public const FORMATS = [self::FORMAT_CSV];

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_RUNNING,
        self::STATUS_SUCCEEDED,
        self::STATUS_FAILED,
    ];

    /** Download links and generated files are short-lived (contract §2.5). */
    public const FILE_TTL_MINUTES = 60;

    protected $fillable = [
        'requested_by_membership_id',
        'report_type',
        'format',
        'filters',
        'filters_hash',
        'active_key',
        'requested_scope',
        'requested_scope_hash',
        'status',
        'attempts',
        'correlation_id',
        'started_at',
        'finished_at',
        'expires_at',
        'file_id',
        'error_message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'attempts' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(FileObject::class, 'file_id');
    }

    public function ownerMembershipId(): ?string
    {
        return $this->requested_by_membership_id;
    }

    public function isQueued(): bool
    {
        return $this->status === self::STATUS_QUEUED;
    }

    public function isRunning(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }

    public function isSucceeded(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isExpired(?CarbonInterface $now = null): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        return $this->expires_at->lessThanOrEqualTo($now ?? now());
    }

    public function reportLabel(): string
    {
        return match ($this->report_type) {
            self::TYPE_ATTENDANCE => 'Absensi',
            self::TYPE_LEAVE => 'Cuti',
            default => ucfirst($this->report_type),
        };
    }
}
