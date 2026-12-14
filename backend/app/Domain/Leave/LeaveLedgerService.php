<?php

namespace App\Domain\Leave;

use App\Domain\Leave\Exceptions\LeaveConflictException;
use App\Models\LeaveAccount;
use App\Models\LeaveLedger;
use App\Models\LeaveRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Append-only ledger writer with idempotent event keys.
 *
 * Callers must already be inside the domain transaction. The account row is
 * locked `FOR UPDATE`, the running balance is recomputed from the ledger, and
 * the cache column is updated in the same transaction. A unique
 * `(tenant_id, event_key)` violation is treated as a successful replay, so
 * approving/cancelling twice can never double-post.
 */
final class LeaveLedgerService
{
    public function record(
        LeaveAccount $account,
        ?LeaveRequest $request,
        string $eventKey,
        int $deltaMinor,
        string $sourceType,
        ?string $actorMembershipId = null,
    ): LeaveLedger {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Leave ledger writes must run inside a transaction.');
        }

        if ($deltaMinor === 0) {
            throw new LeaveConflictException('Perubahan saldo cuti tidak boleh nol.');
        }

        if (! in_array($sourceType, LeaveLedger::SOURCE_TYPES, true)) {
            throw new \LogicException('Unsupported leave ledger source.');
        }

        $existing = $this->existing($eventKey);

        if ($existing instanceof LeaveLedger) {
            return $existing;
        }

        $locked = LeaveAccount::query()
            ->whereKey($account->id)
            ->lockForUpdate()
            ->first();

        if (! $locked instanceof LeaveAccount) {
            throw new LeaveConflictException('Akun saldo cuti tidak ditemukan pada tenant aktif.');
        }

        $current = LeaveQuantity::toMinor($locked->opening_balance) + LeaveQuantity::toMinor($this->sumDelta($locked));
        $balanceAfter = $current + $deltaMinor;

        $ledger = new LeaveLedger;
        $ledger->forceFill([
            'tenant_id' => $locked->tenant_id,
            'leave_account_id' => $locked->id,
            'leave_request_id' => $request?->id,
            'event_key' => $eventKey,
            'delta' => LeaveQuantity::fromMinor($deltaMinor),
            'balance_after' => LeaveQuantity::fromMinor($balanceAfter),
            'source_type' => $sourceType,
            'created_by_membership_id' => $actorMembershipId,
        ]);

        try {
            $ledger->save();
        } catch (QueryException $exception) {
            $winner = $this->existing($eventKey);

            if ($winner instanceof LeaveLedger) {
                return $winner;
            }

            throw $exception;
        }

        $locked->forceFill([
            'balance_cache' => LeaveQuantity::fromMinor($balanceAfter),
        ])->save();

        return $ledger;
    }

    public function existing(string $eventKey): ?LeaveLedger
    {
        $ledger = LeaveLedger::query()->where('event_key', $eventKey)->first();

        return $ledger instanceof LeaveLedger ? $ledger : null;
    }

    private function sumDelta(LeaveAccount $account): string
    {
        $sum = LeaveLedger::query()
            ->where('leave_account_id', $account->id)
            ->sum('delta');

        return (string) $sum;
    }
}
