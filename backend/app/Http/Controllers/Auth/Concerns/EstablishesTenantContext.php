<?php

namespace App\Http\Controllers\Auth\Concerns;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;

/**
 * Writes the authenticated tenant/membership context into the server-side
 * session. A10: idle 8 hours (framework `session.lifetime`) and absolute
 * 12 hours (enforced by EnforceAbsoluteSession).
 *
 * The tenant context always comes from an active membership, never from
 * request input. Tenant selection clears tenant-scoped session state before
 * writing the new context, and never extends the absolute login deadline.
 */
trait EstablishesTenantContext
{
    /**
     * Tenant/membership-scoped session keys owned by T06. Clear these before
     * switching tenants so no value from the previous tenant survives.
     *
     * @var list<string>
     */
    private const TENANT_SESSION_KEYS = [
        'auth.tenant_id',
        'auth.membership_id',
        'auth.membership_role',
        'auth.tenant_name',
    ];

    /**
     * Anchor the absolute session deadline at the initial credential check.
     * Later tenant selection must not move these values forward.
     */
    protected function anchorSessionLifetime(Request $request): void
    {
        if ($request->session()->has('auth.authenticated_at')) {
            return;
        }

        $issuedAt = now();

        $request->session()->put([
            'auth.authenticated_at' => $issuedAt->getTimestamp(),
            'auth.absolute_expires_at' => $issuedAt->copy()->addHours(12)->getTimestamp(),
        ]);
    }

    protected function establishTenantContext(Request $request, Membership $membership): void
    {
        $tenant = Tenant::query()->findOrFail($membership->tenant_id);
        $role = $membership->getRoleNames()->first() ?? 'Employee';

        // Safety net: a session must always have an absolute deadline, but a
        // tenant switch reuses the original one instead of extending it.
        $this->anchorSessionLifetime($request);

        $request->session()->forget(self::TENANT_SESSION_KEYS);
        $request->session()->put([
            'auth.tenant_id' => $membership->tenant_id,
            'auth.membership_id' => $membership->id,
            'auth.tenant_name' => $tenant->name,
            'auth.membership_role' => $role,
        ]);
        $request->session()->forget('auth.pending_tenant_selection');

        // Spatie permission cache is keyed per guard/membership; clear it when
        // tenant context changes. Policy evaluation itself belongs to T07.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = $request->user();

        if ($user instanceof User) {
            $user->forceFill(['last_login_at' => now()])->save();
        }
    }
}
