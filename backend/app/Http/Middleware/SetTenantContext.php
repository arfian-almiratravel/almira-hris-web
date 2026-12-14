<?php

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Establishes the trusted tenant context for a request from the active
 * membership in the T06 session. The context is never read from request
 * parameters, headers, or body.
 *
 * The middleware is fail-closed: a missing/mismatched context aborts with 404
 * (tenant boundary) and the in-process context is always cleared afterwards so
 * nothing leaks between requests in long-lived workers.
 */
class SetTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $membership = $request->attributes->get('membership');
        $tenantId = $request->attributes->get('tenant_id');

        if (! $membership instanceof Membership) {
            $sessionMembershipId = $request->session()->get('auth.membership_id');
            $sessionTenantId = $request->session()->get('auth.tenant_id');

            if (! $user instanceof User
                || ! is_string($sessionMembershipId)
                || ! is_string($sessionTenantId)) {
                abort(404);
            }

            $membership = Membership::query()
                ->whereKey($sessionMembershipId)
                ->where('tenant_id', $sessionTenantId)
                ->where('user_id', $user->getAuthIdentifier())
                ->where('status', 'active')
                ->first();

            if (! $membership instanceof Membership) {
                abort(404);
            }

            $tenantId = $membership->tenant_id;
        }

        if (! $user instanceof User
            || ! is_string($tenantId)
            || $tenantId !== $membership->tenant_id
            || (string) $membership->user_id !== (string) $user->getAuthIdentifier()
            || ! $membership->isActive()) {
            abort(404);
        }

        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant || $tenant->status !== 'active') {
            abort(404);
        }

        TenantContext::set($tenantId, $membership, $tenant->timezone);

        try {
            return $next($request);
        } finally {
            TenantContext::clear();
        }
    }
}
