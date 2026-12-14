<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the A10 absolute session TTL (12 hours from login). The idle TTL is
 * handled by the framework session lifetime (SESSION_LIFETIME=480 minutes).
 */
class EnforceAbsoluteSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return $next($request);
        }

        $expiresAt = $request->session()->get('auth.absolute_expires_at');

        if ($expiresAt !== null && now()->getTimestamp() >= (int) $expiresAt) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $response = redirect()->route('login')->withErrors([
                'email' => 'Sesi Anda telah berakhir. Silakan masuk kembali.',
            ]);
            $this->preventCaching($response);

            return $response;
        }

        $response = $next($request);
        $this->preventCaching($response);

        return $response;
    }

    /**
     * Authenticated HTML must not be replayed from the browser cache after
     * logout or back navigation.
     */
    private function preventCaching(Response $response): void
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');
    }
}
