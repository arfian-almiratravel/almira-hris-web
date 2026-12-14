<?php

namespace App\Services\Files;

use Illuminate\Database\Eloquent\Model;

/**
 * Maps polymorphic file `owner_type` values to tenant-owned Eloquent models.
 *
 * T10 has no leave/report models yet, so ownership cannot be verified by a
 * hard-coded switch. T14/T15 register their owner types and the file service
 * then proves the owner id belongs to the active tenant before storing bytes.
 * Unknown owner types are rejected (fail closed).
 */
final class FileOwnerRegistry
{
    /**
     * @var array<string, class-string<Model>>
     */
    private static array $owners = [];

    /**
     * @param  class-string<Model>  $modelClass
     */
    public static function register(string $ownerType, string $modelClass): void
    {
        self::$owners[$ownerType] = $modelClass;
    }

    /**
     * @return class-string<Model>|null
     */
    public static function modelFor(string $ownerType): ?string
    {
        return self::$owners[$ownerType] ?? null;
    }

    public static function flush(): void
    {
        self::$owners = [];
    }
}
