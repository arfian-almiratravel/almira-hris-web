<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Idempotency record (AC-P07-3, AC-X03).
 *
 * Unique on `(tenant, actor, operation, key)`. The same key with the same
 * request hash replays the stored result; a different hash is a conflict. The
 * request payload itself is never stored, only its SHA-256 hash.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $actor_membership_id
 * @property string $operation
 * @property string $idempotency_key
 * @property string $request_hash
 * @property string|null $result_type
 * @property string|null $result_id
 */
class IdempotencyRecord extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    /** Records are written once; there is no updated_at column. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_membership_id',
        'operation',
        'idempotency_key',
        'request_hash',
        'result_type',
        'result_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function hasResult(): bool
    {
        return $this->result_type !== null || $this->result_id !== null;
    }
}
