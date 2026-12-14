<?php

namespace App\Domain\Employee;

use App\Domain\Employee\Exceptions\ConflictException;
use App\Models\Employee;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\OutboxService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Explicit invitation create/resend/revoke (A10, contract §3.7).
 *
 * Tokens are generated with a random 48-byte secret, stored only as SHA-256,
 * and never exposed to views/audit/outbox payloads. Invitation is only created
 * when an Admin/HR explicitly requests it.
 */
final class InvitationService
{
    public const EXPIRY_HOURS = 72;

    public function __construct(
        private readonly AuditService $audit,
        private readonly OutboxService $outbox,
    ) {}

    public function issue(Employee $employee, Membership $actor, string $email, bool $resend): Invitation
    {
        $membership = Membership::query()
            ->where('tenant_id', TenantContext::tenantId())
            ->where('employee_id', $employee->id)
            ->first();

        if (! $membership instanceof Membership) {
            throw new ConflictException('Karyawan belum memiliki akun. Lengkapi data akun terlebih dahulu.');
        }

        return $this->issueForMembership($employee, $membership, $email, $actor, $resend);
    }

    public function issueForMembership(
        Employee $employee,
        Membership $membership,
        string $email,
        Membership $actor,
        bool $resend,
    ): Invitation {
        if ($membership->employee_id !== $employee->id || $membership->tenant_id !== TenantContext::tenantId()) {
            throw new ConflictException('Akun tidak sesuai dengan karyawan ini.');
        }

        if ($membership->status === 'active') {
            throw new ConflictException('Karyawan sudah memiliki akun aktif.');
        }

        if ($membership->status === 'inactive') {
            throw new ConflictException('Membership nonaktif; aktifkan lewat T06.');
        }

        // Never trust the request email. The invitation always targets the
        // membership's global login email; a mismatch is rejected so HR tenant
        // A cannot redirect another user's invitation to an arbitrary address.
        $accountEmail = strtolower((string) $membership->user->email);
        $requestedEmail = strtolower(trim($email));

        if ($requestedEmail !== $accountEmail) {
            throw new ConflictException('Email undangan harus sama dengan email akun karyawan.');
        }

        $email = $accountEmail;

        return DB::transaction(function () use ($employee, $membership, $email, $actor, $resend): Invitation {
            $tenantId = (string) TenantContext::tenantId();

            $existing = Invitation::query()
                ->where('membership_id', $membership->id)
                ->where('status', 'invited')
                ->lockForUpdate()
                ->first();

            $conflict = Invitation::query()
                ->where('email', $email)
                ->where('status', 'invited')
                ->when($existing instanceof Invitation, static fn ($query) => $query->whereKeyNot($existing->id))
                ->exists();

            if ($conflict) {
                throw new ConflictException('Email sudah memiliki undangan aktif di tenant ini.');
            }

            $rawToken = Str::random(48);
            $action = $existing instanceof Invitation ? 'employee.invitation.resend' : 'employee.invitation.create';

            $invitation = $existing instanceof Invitation ? $existing : new Invitation;
            $invitation->forceFill([
                'tenant_id' => $tenantId,
                'membership_id' => $membership->id,
                'email' => $email,
                'token_hash' => hash('sha256', $rawToken),
                'status' => 'invited',
                'expires_at' => now()->addHours(self::EXPIRY_HOURS),
                'accepted_at' => null,
                'invited_by_membership_id' => $actor->id,
            ])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: $action,
                tenantId: $tenantId,
                actorMembershipId: (string) $actor->id,
                entityType: 'invitation',
                entityId: $invitation->id,
                correlationId: $this->correlationId(),
                changedFields: ['membership_id', 'email', 'expires_at', 'resend'],
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            ));

            $this->outbox->enqueue(
                $tenantId,
                'employee.invitation.created',
                [
                    'employee_id' => $employee->id,
                    'membership_id' => $membership->id,
                    'invitation_id' => $invitation->id,
                    'expires_at' => $invitation->expires_at?->toIso8601String(),
                    'resend' => $resend || $existing instanceof Invitation,
                ],
                correlationId: $this->correlationId(),
            );

            return $invitation->refresh();
        });
    }

    public function revoke(Employee $employee, Invitation $invitation, Membership $actor): Invitation
    {
        $membership = Membership::query()
            ->where('tenant_id', TenantContext::tenantId())
            ->whereKey($invitation->membership_id)
            ->where('employee_id', $employee->id)
            ->first();

        if (! $membership instanceof Membership) {
            abort(404);
        }

        if ($invitation->status !== 'invited') {
            throw new ConflictException('Undangan tidak aktif dan tidak dapat dicabut.');
        }

        return DB::transaction(function () use ($invitation, $actor): Invitation {
            $invitation->forceFill(['status' => 'revoked'])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'employee.invitation.revoke',
                tenantId: (string) TenantContext::tenantId(),
                actorMembershipId: (string) $actor->id,
                entityType: 'invitation',
                entityId: $invitation->id,
                correlationId: $this->correlationId(),
                changedFields: ['status'],
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            ));

            $this->outbox->enqueue(
                (string) TenantContext::tenantId(),
                'employee.invitation.revoked',
                ['invitation_id' => $invitation->id, 'membership_id' => $invitation->membership_id],
                correlationId: $this->correlationId(),
            );

            return $invitation;
        });
    }

    private function correlationId(): ?string
    {
        $correlation = request()->attributes->get('correlation_id');

        return is_string($correlation) ? $correlation : null;
    }
}
