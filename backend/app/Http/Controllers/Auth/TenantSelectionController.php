<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\EstablishesTenantContext;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TenantSelectionController extends Controller
{
    use EstablishesTenantContext;

    public function show(Request $request): View|RedirectResponse
    {
        if ($request->session()->get('auth.membership_id')) {
            return redirect()->intended('/');
        }

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $memberships = Membership::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereHas('tenant', fn ($query) => $query->where('status', 'active'))
            ->orderBy('tenant_id')
            ->get();

        $options = [];

        foreach ($memberships as $membership) {
            $tenant = Tenant::query()->find($membership->tenant_id);

            $options[] = [
                'id' => $membership->id,
                'tenant_name' => $tenant->name ?? 'Organisasi',
                'role' => $membership->getRoleNames()->first() ?? 'Employee',
            ];
        }

        return view('auth.tenant', ['memberships' => $options]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'membership_id' => ['required', 'string', 'size:26'],
        ]);

        $membership = Membership::query()
            ->whereKey($validated['membership_id'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereHas('tenant', fn ($query) => $query->where('status', 'active'))
            ->first();

        if (! $membership instanceof Membership) {
            throw ValidationException::withMessages([
                'membership_id' => 'Tenant yang dipilih tidak tersedia untuk akun ini.',
            ]);
        }

        // Rotate the session again on tenant selection so a session ID from
        // the pre-selection phase cannot be reused (AC-P01-6).
        $request->session()->regenerate();
        $this->establishTenantContext($request, $membership);

        return redirect()->intended('/');
    }
}
