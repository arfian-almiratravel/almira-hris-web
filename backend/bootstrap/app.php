<?php

use App\Http\Middleware\AssignCorrelationId;
use App\Http\Middleware\EnforceAbsoluteSession;
use App\Http\Middleware\EnsureActiveMembership;
use App\Http\Middleware\LocalAutoLogin;
use App\Http\Middleware\SetTenantContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Stateless routes: no `web` group, no session, no CSRF cookie.
            Route::middleware([])->group(base_path('routes/health.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Assign the trusted correlation ID before any route middleware
        // (including auth) and for stateless requests too, so 4xx/5xx error
        // pages and audit/outbox records can always be correlated.
        $middleware->prepend(AssignCorrelationId::class);

        // Local-only auto-login. The middleware itself refuses to run outside
        // local/testing; LOCAL_AUTH_BYPASS only removes the login screen for
        // local development.
        $middleware->web(append: [LocalAutoLogin::class]);

        // Auth lifecycle guards (A10). Applied only on authenticated route
        // groups, never globally, so login/health stay accessible.
        $middleware->alias([
            'membership.active' => EnsureActiveMembership::class,
            'session.absolute' => EnforceAbsoluteSession::class,
            'tenant.context' => SetTenantContext::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // JSON/API responses only when the caller explicitly expects JSON; the
        // HTML web channel is the R1 default and must never leak stack traces,
        // SQL, or exception messages.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            // Auth redirects and form validation are handled by the framework
            // defaults (302 to login / 302 back with errors + old input).
            if ($e instanceof AuthenticationException
                || $e instanceof ValidationException
                || $e instanceof HttpResponseException) {
                return null;
            }

            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            $messages = [
                403 => 'Anda tidak memiliki izin untuk membuka halaman ini.',
                404 => 'Halaman atau data yang Anda cari tidak ditemukan.',
                409 => 'Data sudah diperbarui oleh pengguna lain. Muat ulang sebelum mencoba lagi.',
                422 => 'Parameter permintaan tidak valid. Periksa filter dan coba lagi.',
                500 => 'Terjadi kesalahan pada server. Silakan coba lagi nanti.',
            ];

            if (! array_key_exists($status, $messages)) {
                return null;
            }

            $correlation = $request->attributes->get(AssignCorrelationId::ATTRIBUTE);
            $correlation = is_string($correlation) ? $correlation : null;

            // JSON only when the caller explicitly expects it. Never include
            // stack traces, SQL, or exception messages in the payload.
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $messages[$status],
                    'correlation' => $correlation,
                ], $status);
            }

            return response()->view('errors.'.$status, [
                'pageError' => [
                    'message' => $messages[$status],
                    'correlation' => $correlation,
                    'retryHref' => in_array($status, [403, 404], true) ? url('/') : null,
                ],
            ], $status);
        });

        // Echo the trusted correlation ID on every exception response. The
        // global middleware cannot set it when an exception unwinds before
        // `$next` returns, so this is the compensating hook.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $correlation = $request->attributes->get(AssignCorrelationId::ATTRIBUTE);

            if (is_string($correlation) && $correlation !== '') {
                $response->headers->set(AssignCorrelationId::HEADER, $correlation);
            }

            return $response;
        });
    })->create();
