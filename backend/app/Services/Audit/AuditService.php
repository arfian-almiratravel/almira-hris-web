<?php

namespace App\Services\Audit;

use App\Models\AuditEvent;
use App\Models\TenantContext;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Audit writer for allowed/denied/failed actions (A08, AC-P18-1/2, AC-X13).
 *
 * Usage rules:
 *  - `record()` writes immediately on the current connection. Call it inside a
 *    domain transaction for success events so audit and domain commit together.
 *  - `recordDenied()`/`recordFailed()` use the safe path: outside a transaction
 *    they write normally; inside an *outer* transaction they write on the
 *    isolated `audit` connection so an outer rollback cannot swallow evidence.
 *    Without an isolated connection the write fails loudly instead of hiding.
 *  - `runAtomically()` wraps a domain closure: the success event is written
 *    inside the transaction (so a rollback removes it), and a failed/denied
 *    event is written on the safe path *after* the rollback.
 *  - Every tenant-bound write is checked against the active `TenantContext`
 *    unless the caller is on an explicit system path.
 *  - Never pass sensitive values in `AuditContext::$changedFields`; even if a
 *    caller does, the {@see Redactor} keeps only safe field names.
 */
final class AuditService
{
    public function __construct(private readonly Redactor $redactor) {}

    public function newCorrelationId(): string
    {
        return (string) Str::ulid();
    }

    public function record(AuditContext $context): AuditEvent
    {
        return $this->persist($context, null);
    }

    public function recordSuccess(AuditContext $context): AuditEvent
    {
        return $this->record($context->withOutcome(AuditEvent::OUTCOME_SUCCESS));
    }

    public function recordDenied(AuditContext $context): AuditEvent
    {
        return $this->recordSafely($context->withOutcome(AuditEvent::OUTCOME_DENIED)->withoutChangedFields());
    }

    public function recordFailed(AuditContext $context): AuditEvent
    {
        return $this->recordSafely($context->withOutcome(AuditEvent::OUTCOME_FAILED)->withoutChangedFields());
    }

    /**
     * Write denied/failed evidence so an enclosing transaction cannot discard it.
     *
     * @throws AuditTransactionSafetyException when an outer transaction exists
     *                                         and no isolated connection is configured.
     */
    public function recordSafely(AuditContext $context): AuditEvent
    {
        if (DB::transactionLevel() === 0) {
            return $this->record($context);
        }

        $connection = $this->isolatedConnection();

        if ($connection === null) {
            throw AuditTransactionSafetyException::missingIsolatedConnection();
        }

        return $this->persist($context, $connection);
    }

    /**
     * Run a domain closure in one transaction with audit.
     *
     * Success: audit row is written inside the transaction and commits with it.
     * Failure: the transaction rolls back (no success row survives) and the
     * denied/failed row is written afterwards on the separate safe path.
     *
     * @template T
     *
     * @param  Closure(): T  $domain
     * @return T
     */
    public function runAtomically(
        Closure $domain,
        AuditContext $context,
        ?string $failureOutcome = null,
    ): mixed {
        try {
            return DB::transaction(function () use ($domain, $context): mixed {
                $result = $domain();

                $this->recordSuccess($context);

                return $result;
            });
        } catch (Throwable $exception) {
            $outcome = $failureOutcome ?? $this->inferFailureOutcome($exception);

            // The domain transaction has already rolled back here.
            $this->recordSafely($context->withOutcome($outcome)->withoutChangedFields());

            throw $exception;
        }
    }

    private function persist(AuditContext $context, ?string $connection): AuditEvent
    {
        $this->assertTenantScope($context);

        $event = new AuditEvent;

        if ($connection !== null) {
            $event->setConnection($connection);
        }

        $event->forceFill([
            'tenant_id' => $context->tenantId,
            'actor_membership_id' => $context->actorMembershipId,
            'action' => Str::limit($context->action, 80, ''),
            'entity_type' => $context->entityType !== null
                ? Str::limit($context->entityType, 50, '')
                : null,
            'entity_id' => $context->entityId,
            'outcome' => $context->outcome,
            'correlation_id' => $context->correlationId ?? $this->newCorrelationId(),
            'changed_fields' => $this->redactor->changedFields($context->changedFields),
            'ip_address' => $context->ipAddress,
            'user_agent' => $context->userAgent !== null
                ? Str::limit($context->userAgent, 255, '')
                : null,
            'created_at' => now(),
        ]);

        $event->save();

        return $event;
    }

    private function assertTenantScope(AuditContext $context): void
    {
        if (TenantContext::hasTenant()) {
            if ($context->tenantId !== TenantContext::tenantId()) {
                throw AuditScopeException::tenantMismatch();
            }

            return;
        }

        // Enforced without a tenant means an HTTP request lost its context.
        // Pre-auth events (tenant null) are allowed; tenant-bound writes need
        // the explicit system bypass (seeders/maintenance).
        if (TenantContext::isEnforced() && ! TenantContext::isBypassed() && $context->tenantId !== null) {
            throw AuditScopeException::tenantRequired();
        }
    }

    private function isolatedConnection(): ?string
    {
        $name = (string) config('audit.connection', 'audit');
        $existing = config("database.connections.{$name}");

        if (is_array($existing)) {
            return $this->isIsolatable($existing) ? $name : null;
        }

        // Resolve lazily from the *current* default connection. Cloning at
        // provider-boot time is unsafe: tests and some runtimes override the
        // default after boot, which would otherwise point the audit connection
        // at the wrong (e.g. development) database.
        $default = (string) config('database.default');
        $base = config("database.connections.{$default}");

        if (! is_array($base) || ! $this->isIsolatable($base)) {
            return null;
        }

        config(["database.connections.{$name}" => $base]);

        return $name;
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function isIsolatable(array $connection): bool
    {
        // SQLite :memory: is private per connection; a clone would be a
        // different empty database, so it cannot serve as an isolated ledger.
        return ! (($connection['driver'] ?? null) === 'sqlite'
            && ($connection['database'] ?? null) === ':memory:');
    }

    private function inferFailureOutcome(Throwable $exception): string
    {
        return $exception instanceof AuthorizationException
            ? AuditEvent::OUTCOME_DENIED
            : AuditEvent::OUTCOME_FAILED;
    }
}
