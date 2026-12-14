<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\OwnedByMembership;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

/**
 * Tenant-scoped in-app notification (T15 contract §2.6, AC-T15-2/3).
 *
 * Extends Laravel's database notification but adds a mandatory tenant scope and
 * a membership owner. Rows are written by the outbox consumer with minimal
 * non-PII data; the payload is never the authority for a subject's status.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $type
 * @property string $notifiable_type
 * @property string $notifiable_id
 * @property array<string, mixed> $data
 * @property Carbon|null $read_at
 */
class Notification extends DatabaseNotification implements OwnedByMembership
{
    use BelongsToTenant;

    private const CROCKFORD = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * Map the UUID CHAR(36) notification id into a 26-char Crockford/ULID
     * alphabet value so the existing CHAR(26) audit `entity_id` column can
     * carry a lossless, deterministic notification reference.
     */
    public function auditEntityId(): string
    {
        $hex = str_replace('-', '', strtolower((string) $this->id));

        if (strlen($hex) !== 32 || preg_match('/^[0-9a-f]{32}$/', $hex) !== 1) {
            return strtoupper(substr(hash('sha256', (string) $this->id), 0, 26));
        }

        $bits = '';

        for ($i = 0; $i < 16; $i++) {
            $bits .= str_pad(decbin(hexdec(substr($hex, $i * 2, 2))), 8, '0', STR_PAD_LEFT);
        }

        // 128 UUID bits + 2 zero pad bits = 26 x 5-bit symbols.
        $bits .= '00';
        $encoded = '';

        for ($i = 0; $i < 26; $i++) {
            $encoded .= self::CROCKFORD[bindec(substr($bits, $i * 5, 5))];
        }

        return $encoded;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function ownerMembershipId(): ?string
    {
        $membership = new Membership;
        $type = (string) $this->notifiable_type;

        if ($type !== Membership::class && $type !== $membership->getMorphClass()) {
            return null;
        }

        return $this->notifiable_id;
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
