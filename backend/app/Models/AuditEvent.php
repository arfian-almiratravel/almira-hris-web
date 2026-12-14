<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only audit event (A08, AC-P18-1/2).
 *
 * `tenant_id` and `actor_membership_id` are nullable for pre-auth/failed-login
 * events. The model refuses updates and deletes so a row, once written, cannot
 * be rewritten by application code. Field *names* only are stored in
 * `changed_fields`; values (especially NIK/NPWP/token/password/body) never are.
 *
 * Reads are tenant-scoped through {@see BelongsToTenant}; privileged reads go
 * through the T07 AuditEventPolicy. Systems that must see pre-auth rows use
 * `TenantContext::runWithoutTenant()`.
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string|null $actor_membership_id
 * @property string $action
 * @property string|null $entity_type
 * @property string|null $entity_id
 * @property string $outcome
 * @property string|null $correlation_id
 * @property array<int, string>|null $changed_fields
 * @property string|null $ip_address
 * @property string|null $user_agent
 */
class AuditEvent extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    public const OUTCOME_SUCCESS = 'success';

    public const OUTCOME_DENIED = 'denied';

    public const OUTCOME_FAILED = 'failed';

    /** Audit rows are created once; there is no updated_at column. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_membership_id',
        'action',
        'entity_type',
        'entity_id',
        'outcome',
        'correlation_id',
        'changed_fields',
        'ip_address',
        'user_agent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changed_fields' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Audit events are append-only and cannot be updated.');
        });

        static::deleting(static function (): void {
            throw new LogicException('Audit events are append-only and cannot be deleted.');
        });
    }

    public function isSuccess(): bool
    {
        return $this->outcome === self::OUTCOME_SUCCESS;
    }
}
