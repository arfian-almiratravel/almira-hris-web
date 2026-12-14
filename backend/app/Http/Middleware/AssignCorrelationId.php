<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assigns a trusted correlation ID to every request so error pages, audit
 * events, outbox records, and logs can be tied to one request.
 *
 * Trust policy: an inbound `X-Correlation-Id` is only reused when it matches a
 * strict allowlist pattern (8–64 chars, `A-Z a-z 0-9 . _ : -`). Anything else
 * (too short, spaces, control/HTML characters, arbitrary PII) is ignored and a
 * fresh ULID is generated. The resolved value is exposed as the trusted
 * request attribute `correlation_id` and echoed on the response header.
 */
class AssignCorrelationId
{
    public const ATTRIBUTE = 'correlation_id';

    public const HEADER = 'X-Correlation-Id';

    private const TRUSTED_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{7,63}$/';

    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $this->resolveCorrelationId($request);

        // Trusted request attribute for the exception handler, audit trail,
        // outbox payloads, and logging. Never read from body/query.
        $request->attributes->set(self::ATTRIBUTE, $correlationId);

        $response = $next($request);
        $response->headers->set(self::HEADER, $correlationId);

        return $response;
    }

    private function resolveCorrelationId(Request $request): string
    {
        $inbound = $request->headers->get(self::HEADER);

        if (is_string($inbound) && preg_match(self::TRUSTED_PATTERN, $inbound) === 1) {
            return $inbound;
        }

        return (string) Str::ulid();
    }
}
