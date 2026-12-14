<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\EstablishesTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    use EstablishesTenantContext;

    /** A10: 5 attempts per minute (email + IP), 15 minute lockout. */
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 900;

    private const GENERIC_MESSAGE = 'Email atau kata sandi salah.';

    /**
     * Pre-computed bcrypt hash used only to equalise the timing of an unknown
     * email with a known one. It is not a credential for any account.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$12$DCwS2FWHwRLzPWHXad7M8u4jypdehlQTm8GZ1wjTdc0GTmh/CiEuq';

    public function show(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $email = Str::lower(trim((string) $request->input('email')));
        $throttleKey = 'login|'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam '.max(1, $minutes).' menit.',
            ]);
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            // Mitigate email/account enumeration via response timing.
            Hash::check((string) $request->input('password'), self::DUMMY_PASSWORD_HASH);
            $credentialsValid = false;
        } else {
            $credentialsValid = $user->status === 'active'
                && Hash::check((string) $request->input('password'), (string) $user->password);
        }

        if (! $credentialsValid) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'email' => self::GENERIC_MESSAGE,
            ]);
        }

        $memberships = $this->activeMemberships($user);

        // A user without an active membership in an active tenant cannot log in.
        // The message is identical to bad credentials so the response does not
        // reveal whether the account or membership exists.
        if ($memberships->isEmpty()) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'email' => self::GENERIC_MESSAGE,
            ]);
        }

        RateLimiter::clear($throttleKey);

        Auth::login($user);
        $request->session()->regenerate();
        $this->anchorSessionLifetime($request);

        if ($memberships->count() === 1) {
            $this->establishTenantContext($request, $memberships->firstOrFail());

            return redirect()->intended('/');
        }

        // Multiple active memberships: defer tenant choice. The session is
        // authenticated but has no tenant context yet, so membership-scoped
        // routes stay inaccessible until a tenant is chosen (AC-P01-6).
        $request->session()->put('auth.pending_tenant_selection', true);

        return redirect()->route('login.tenant');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah keluar.');
    }

    /**
     * @return Collection<int, Membership>
     */
    private function activeMemberships(User $user): Collection
    {
        return Membership::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereHas('tenant', fn ($query) => $query->where('status', 'active'))
            ->orderBy('tenant_id')
            ->get();
    }
}
