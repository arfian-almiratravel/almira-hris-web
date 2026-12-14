<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Private file metadata (A07/A08, AC-X07, AC-P07-4).
 *
 * The raw `storage_key` is hidden from serialization so it can never leak into
 * an HTML/JSON response. A file is downloadable only when its scan is clean,
 * it is private, it has not expired, and the bytes still exist on disk.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $owner_type
 * @property string $owner_id
 * @property string $storage_disk
 * @property string $storage_key
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string|null $checksum_sha256
 * @property string $scan_status
 * @property string $visibility
 * @property CarbonInterface|null $expires_at
 */
class FileObject extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    public const SCAN_PENDING = 'pending';

    public const SCAN_CLEAN = 'clean';

    public const SCAN_REJECTED = 'rejected';

    public const VISIBILITY_PRIVATE = 'private';

    protected $fillable = [
        'owner_type',
        'owner_id',
        'storage_disk',
        'storage_key',
        'original_name',
        'mime_type',
        'size_bytes',
        'checksum_sha256',
        'scan_status',
        'visibility',
        'expires_at',
    ];

    /**
     * The storage key is an internal detail; never serialize it.
     *
     * @var list<string>
     */
    protected $hidden = [
        'storage_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function scanPassed(): bool
    {
        return $this->scan_status === self::SCAN_CLEAN;
    }

    public function isExpired(?CarbonInterface $now = null): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        return $this->expires_at->lessThanOrEqualTo($now ?? now());
    }

    /**
     * Metadata-level download eligibility. The file service additionally checks
     * that the bytes exist and that the actor is still authorized.
     */
    public function isDownloadable(?CarbonInterface $now = null): bool
    {
        return $this->scanPassed()
            && $this->visibility === self::VISIBILITY_PRIVATE
            && ! $this->isExpired($now);
    }
}
