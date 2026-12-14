<?php

namespace App\Http\Requests\Employee\Concerns;

use App\Models\AuditEvent;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Safe denied-access auditing for employee requests (no PII, no body).
 *
 * Used before a 404/403 short-circuit so cross-tenant and unauthorized
 * attempts leave evidence even though the controller never runs.
 */
trait RecordsDeniedAccess
{
    protected function recordDeniedAccess(string $action, ?string $entityId = null): void
    {
        if (! TenantContext::hasTenant()) {
            return;
        }

        $correlation = $this->attributes->get('correlation_id');

        $audit = app(AuditService::class);
        $context = new AuditContext(
            action: $action,
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: 'employee',
            entityId: $entityId,
            correlationId: is_string($correlation) ? $correlation : null,
            ipAddress: $this->ip(),
            userAgent: $this->userAgent(),
        );

        try {
            $audit->recordDenied($context);
        } catch (AuditTransactionSafetyException) {
            // SQLite tests/outer transactions without an isolated audit
            // connection cannot use the safe path. In testing only, write on
            // the normal connection so the denied event remains assertable;
            // never mask the original 403/404 response.
            if (app()->environment('testing')) {
                $audit->record($context->withOutcome(AuditEvent::OUTCOME_DENIED));
            }
        }
    }

    protected function denyWithAudit(?string $entityId = null): never
    {
        $this->recordDeniedAccess('employee.access.denied', $entityId);

        throw new AuthorizationException;
    }
}
