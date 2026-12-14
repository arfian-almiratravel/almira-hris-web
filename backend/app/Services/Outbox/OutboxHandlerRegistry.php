<?php

namespace App\Services\Outbox;

use App\Models\OutboxEvent;
use Closure;

/**
 * Registry of outbox consumers (T14/T15 wire handlers here later).
 *
 * The registry is process-local: production services register their handlers
 * during boot; tests register fakes and flush between cases. Keeping it static
 * avoids changing the shared service provider in T10 while still giving later
 * tasks a stable extension point.
 */
final class OutboxHandlerRegistry
{
    /**
     * @var array<string, Closure(OutboxEvent, string|null): void>
     */
    private static array $handlers = [];

    /**
     * @param  Closure(OutboxEvent, string|null): void  $handler
     */
    public static function register(string $eventType, Closure $handler): void
    {
        self::$handlers[$eventType] = $handler;
    }

    /**
     * @return Closure(OutboxEvent, string|null): void|null
     */
    public static function handler(string $eventType): ?Closure
    {
        return self::$handlers[$eventType] ?? null;
    }

    public static function forget(string $eventType): void
    {
        unset(self::$handlers[$eventType]);
    }

    public static function flush(): void
    {
        self::$handlers = [];
    }
}
