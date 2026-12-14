<?php

namespace App\Services\Outbox;

use App\Models\IdempotencyRecord;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Idempotency ledger for mutating operations (AC-P07-3, AC-X03).
 *
 * `begin()` MUST run inside the same transaction as the domain mutation. That
 * is what makes a failed operation safe: if the mutation throws, the outer
 * transaction rolls back the idempotency row too, so the key is not consumed
 * and a corrected retry behaves like a first attempt.
 *
 * `execute()` is the recommended entry point: it opens one transaction around
 * begin + mutation + complete.
 *
 * Flow:
 *  1. `begin()` looks up `(tenant, actor, operation, key)`.
 *     - same key + same hash  => replay (`replayed: true`);
 *     - same key + other hash => {@see IdempotencyConflictException};
 *     - no row               => insert and return `replayed: false`.
 *  2. The caller runs the domain operation.
 *  3. `complete()` stores the result type/id for later replays.
 *
 * Only the SHA-256 of the request is stored; the payload itself is not.
 */
final class IdempotencyService
{
    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function requestHash(array $payload): string
    {
        $normalized = $this->normalize($payload);

        return hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));
    }

    /**
     * Run a mutating operation exactly once per idempotency key.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  Closure(IdempotencyRecord): mixed  $callback
     * @return array{record: IdempotencyRecord, replayed: bool, result: mixed}
     */
    public function execute(
        string $tenantId,
        string $actorMembershipId,
        string $operation,
        string $idempotencyKey,
        array $payload,
        Closure $callback,
    ): array {
        return DB::transaction(function () use ($tenantId, $actorMembershipId, $operation, $idempotencyKey, $payload, $callback): array {
            $hash = $this->requestHash($payload);
            $begun = $this->begin($tenantId, $actorMembershipId, $operation, $idempotencyKey, $hash);

            if ($begun['replayed']) {
                return ['record' => $begun['record'], 'replayed' => true, 'result' => null];
            }

            $result = $callback($begun['record']);

            return ['record' => $begun['record'], 'replayed' => false, 'result' => $result];
        });
    }

    /**
     * @return array{record: IdempotencyRecord, replayed: bool}
     *
     * @throws IdempotencyConflictException
     */
    public function begin(
        string $tenantId,
        string $actorMembershipId,
        string $operation,
        string $idempotencyKey,
        string $requestHash,
    ): array {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'IdempotencyService::begin() must run inside the mutation transaction so a failed operation does not consume the key.',
            );
        }

        $existing = $this->find($tenantId, $actorMembershipId, $operation, $idempotencyKey);

        if ($existing instanceof IdempotencyRecord) {
            return ['record' => $this->assertSameRequest($existing, $requestHash), 'replayed' => true];
        }

        $record = new IdempotencyRecord;
        $record->forceFill([
            'tenant_id' => $tenantId,
            'actor_membership_id' => $actorMembershipId,
            'operation' => $operation,
            'idempotency_key' => $idempotencyKey,
            'request_hash' => $requestHash,
            'created_at' => now(),
        ]);

        try {
            $record->save();
        } catch (QueryException $exception) {
            // Concurrent insert won the unique race: re-read and validate.
            $winner = $this->find($tenantId, $actorMembershipId, $operation, $idempotencyKey);

            if (! $winner instanceof IdempotencyRecord) {
                throw $exception;
            }

            return ['record' => $this->assertSameRequest($winner, $requestHash), 'replayed' => true];
        }

        return ['record' => $record, 'replayed' => false];
    }

    public function complete(
        IdempotencyRecord $record,
        ?string $resultType = null,
        ?string $resultId = null,
    ): IdempotencyRecord {
        $record->forceFill([
            'result_type' => $resultType,
            'result_id' => $resultId,
        ])->save();

        return $record;
    }

    private function find(
        string $tenantId,
        string $actorMembershipId,
        string $operation,
        string $idempotencyKey,
    ): ?IdempotencyRecord {
        $record = IdempotencyRecord::query()
            ->forTenant($tenantId)
            ->where('actor_membership_id', $actorMembershipId)
            ->where('operation', $operation)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        return $record instanceof IdempotencyRecord ? $record : null;
    }

    private function assertSameRequest(IdempotencyRecord $record, string $requestHash): IdempotencyRecord
    {
        if (! hash_equals($record->request_hash, $requestHash)) {
            throw new IdempotencyConflictException($record->operation, $record->idempotency_key);
        }

        return $record;
    }

    private function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $isList = array_is_list($value);
        $normalized = [];

        foreach ($value as $key => $item) {
            $normalized[$key] = $this->normalize($item);
        }

        if (! $isList) {
            ksort($normalized);
        }

        return $normalized;
    }
}
