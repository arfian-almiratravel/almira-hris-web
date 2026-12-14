<?php

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Models\TenantContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures every authenticated request still maps to an active membership in an
 * active tenant. The tenant context is resolved from the membership row, never
 * from request input. A deactivated user/membership destroys the session
 * immediately (A10, AC-P01-4).
 */
class EnsureActiveMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->status !== 'active') {
            return $this->deny($request);
        }

        $membershipId = $request->session()->get('auth.membership_id');

        if (! is_string($membershipId) || $membershipId === '') {
            return $this->deny($request);
        }

        $membership = Membership::query()
            ->whereKey($membershipId)
            ->where('user_id', $user->getAuthIdentifier())
            ->where('status', 'active')
            ->whereHas('tenant', fn ($query) => $query->where('status', 'active'))
            ->first();

        if (! $membership instanceof Membership) {
            return $this->deny($request);
        }

        // Trusted tenant context for downstream services. Policies/actions use
        // this instead of any tenant_id supplied in the request.
        $request->attributes->set('tenant_id', $membership->tenant_id);
        $request->attributes->set('membership_id', $membership->id);
        $request->attributes->set('membership', $membership);

        $response = $next($request);
        $this->preventCaching($response);

        return $response;
    }

    private function deny(Request $request): Response
    {
        $membershipId = $request->session()->get('auth.membership_id');
        $tenantId = $request->session()->get('auth.tenant_id');

        if (is_string($membershipId)) {
            TenantContext::forgetMembershipPermissions(
                is_string($tenantId) ? $tenantId : null,
                $membershipId,
            );
        }

        TenantContext::clear();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $response = redirect()->route('login')->withErrors([
            'email' => 'Sesi Anda tidak valid atau akses telah dicabut. Silakan masuk kembali.',
        ]);
        $this->preventCaching($response);

        return $response;
    }

    private function preventCaching(Response $response): void
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');
    }
}
