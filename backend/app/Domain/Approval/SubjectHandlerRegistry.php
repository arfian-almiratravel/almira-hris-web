<?php

namespace App\Domain\Approval;

/**
 * Process-local registry of approval subject handlers.
 *
 * Static by design (same pattern as T10 `OutboxHandlerRegistry`) so T13/T14 can
 * register handlers during boot without changing a shared provider from T12.
 * Tests flush and register fakes; nothing is read from request input.
 */
final class SubjectHandlerRegistry
{
    /** @var array<string, SubjectHandler> */
    private static array $handlers = [];

    public static function register(SubjectHandler $handler): void
    {
        self::$handlers[$handler->approvableType()] = $handler;
    }

    public static function handler(string $approvableType): ?SubjectHandler
    {
        return self::$handlers[$approvableType] ?? null;
    }

    public static function forget(string $approvableType): void
    {
        unset(self::$handlers[$approvableType]);
    }

    public static function flush(): void
    {
        self::$handlers = [];
    }
}
