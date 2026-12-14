<?php

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Development-only auto-login.
 *
 * When LOCAL_AUTH_BYPASS=true and APP_ENV is local/testing, the request is
 * authenticated as a fixed synthetic user/membership. This is intentionally
 * impossible in production: the config flag alone is not enough.
 */
class LocalAutoLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('local_auth.enabled', false)) {
            return $next($request);
        }

        // Hard safety guard: never bypass auth outside local/testing.
        if (! app()->environment(['local', 'testing'])) {
            return $next($request);
        }

        // Already authenticated with a tenant context: nothing to do.
        if (Auth::check() && $request->session()->get('auth.membership_id')) {
            return $next($request);
        }

        $email = (string) config('local_auth.email', 'admin@example.invalid');
        $tenantName = (string) config('local_auth.tenant', 'Tenant Alpha (Synthetic)');

        $user = User::query()
            ->where('email', strtolower($email))
            ->where('status', 'active')
            ->first();

        if (! $user instanceof User) {
            // Leave the normal login flow available if the synthetic seed is
            // missing; do not invent a user.
            return $next($request);
        }

        $memberships = Membership::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereHas('tenant', fn ($query) => $query->where('status', 'active'))
            ->when($tenantName !== '', function ($query) use ($tenantName): void {
                $query->whereHas('tenant', fn ($tenant) => $tenant->where('name', $tenantName));
            })
            ->orderBy('tenant_id')
            ->get();

        $membership = $memberships->first();

        if (! $membership instanceof Membership) {
            return $next($request);
        }

        $tenant = Tenant::query()->find($membership->tenant_id);

        if (! $tenant instanceof Tenant) {
            return $next($request);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put([
            'auth.tenant_id' => $membership->tenant_id,
            'auth.membership_id' => $membership->id,
            'auth.tenant_name' => $tenant->name,
            'auth.membership_role' => $membership->getRoleNames()->first() ?? 'Employee',
            'auth.authenticated_at' => now()->getTimestamp(),
            'auth.absolute_expires_at' => now()->addHours(12)->getTimestamp(),
        ]);
        $request->session()->forget('auth.pending_tenant_selection');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $next($request);
    }
}
