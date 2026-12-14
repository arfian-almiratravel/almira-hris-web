<?php

namespace App\Domain\Attendance;

use App\Domain\Attendance\Exceptions\DuplicatePeriodLockException;
use App\Domain\Attendance\Exceptions\PeriodLockedException;
use App\Models\Membership;
use App\Models\PeriodLock;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\OutboxService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Monthly attendance period lock (A06, AC-P05-5).
 *
 * Lock is server-enforced at correction submission time, not just in the UI.
 * Unlock requires a reason and is audited; a second unlock is an idempotent
 * no-op. Re-locking reuses the same row.
 */
final class PeriodLockService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly OutboxService $outbox,
    ) {}

    public function lock(
        string $period,
        Membership $actor,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): PeriodLock {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            throw new InvalidArgumentException('Periode harus dalam format YYYY-MM.');
        }

        $bounds = AttendanceCalendar::monthBounds($period);
        $tenantId = (string) TenantContext::tenantId();

        try {
            return DB::transaction(function () use ($tenantId, $bounds, $actor, $correlationId, $ipAddress, $userAgent): PeriodLock {
                $row = PeriodLock::query()
                    ->forTenant($tenantId)
                    ->whereIn('period_start', $this->periodStartValues($bounds['start']))
                    ->lockForUpdate()
                    ->first();

                if ($row instanceof PeriodLock && $row->isLocked()) {
                    throw new DuplicatePeriodLockException;
                }

                if (! $row instanceof PeriodLock) {
                    $row = new PeriodLock;
                    $row->forceFill([
                        'tenant_id' => $tenantId,
                        'period_start' => $bounds['start'],
                        'period_end' => $bounds['end'],
                    ]);
                }

                $row->forceFill([
                    'status' => PeriodLock::STATUS_LOCKED,
                    'locked_by_membership_id' => $actor->id,
                    'locked_at' => now(),
                    'unlocked_by_membership_id' => null,
                    'unlocked_at' => null,
                    'unlock_reason' => null,
                ])->save();

                $this->audit->recordSuccess(new AuditContext(
                    action: 'attendance.period_lock.lock',
                    tenantId: $tenantId,
                    actorMembershipId: $actor->id,
                    entityType: 'period_lock',
                    entityId: $row->id,
                    correlationId: $correlationId,
                    changedFields: ['period_start', 'period_end', 'status'],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                ));

                $this->outbox->enqueue(
                    tenantId: $tenantId,
                    eventType: 'attendance.period_locked',
                    payload: [
                        'period_lock_id' => $row->id,
                        'period_start' => $bounds['start'],
                        'period_end' => $bounds['end'],
                    ],
                    correlationId: $correlationId,
                );

                return $row;
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new DuplicatePeriodLockException;
            }

            throw $exception;
        }
    }

    public function unlock(
        PeriodLock $lock,
        string $reason,
        Membership $actor,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): PeriodLock {
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new InvalidArgumentException('Alasan membuka kunci wajib diisi (maksimal 200 karakter).');
        }

        $tenantId = (string) TenantContext::tenantId();

        return DB::transaction(function () use ($lock, $reason, $tenantId, $actor, $correlationId, $ipAddress, $userAgent): PeriodLock {
            $row = PeriodLock::query()
                ->forTenant($tenantId)
                ->whereKey($lock->id)
                ->lockForUpdate()
                ->first();

            if (! $row instanceof PeriodLock) {
                throw new InvalidArgumentException('Periode lock tidak ditemukan.');
            }

            // Idempotent second unlock: no state change, no new audit.
            if (! $row->isLocked()) {
                return $row;
            }

            $row->forceFill([
                'status' => PeriodLock::STATUS_UNLOCKED,
                'unlocked_by_membership_id' => $actor->id,
                'unlocked_at' => now(),
                'unlock_reason' => $reason,
            ])->save();

            $this->audit->recordSuccess(new AuditContext(
                action: 'attendance.period_lock.unlock',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'period_lock',
                entityId: $row->id,
                correlationId: $correlationId,
                changedFields: ['status', 'unlock_reason'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            $this->outbox->enqueue(
                tenantId: $tenantId,
                eventType: 'attendance.period_unlocked',
                payload: [
                    'period_lock_id' => $row->id,
                    'period_start' => $row->period_start->toDateString(),
                    'period_end' => $row->period_end->toDateString(),
                ],
                correlationId: $correlationId,
            );

            return $row;
        });
    }

    /**
     * @throws PeriodLockedException
     */
    public function assertWorkDateUnlocked(string $workDate): void
    {
        $lock = PeriodLock::query()
            ->forTenant((string) TenantContext::tenantId())
            ->whereIn('period_start', $this->periodStartValues(substr($workDate, 0, 7).'-01'))
            ->first();

        if ($lock instanceof PeriodLock && $lock->isLocked()) {
            throw new PeriodLockedException(
                $lock->period_start->toDateString(),
                $lock->period_end->toDateString(),
            );
        }
    }

    public function forWorkDate(string $workDate): ?PeriodLock
    {
        $lock = PeriodLock::query()
            ->forTenant((string) TenantContext::tenantId())
            ->whereIn('period_start', $this->periodStartValues(substr($workDate, 0, 7).'-01'))
            ->first();

        return $lock instanceof PeriodLock ? $lock : null;
    }

    /**
     * @return list<string>
     */
    private function periodStartValues(string $start): array
    {
        return [$start, $start.' 00:00:00'];
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');

        return in_array($sqlState, ['23000', '23505'], true)
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}
