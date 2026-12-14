<?php

namespace App\Models;

use Closure;

/**
 * Trusted tenant/membership context for a request or queued job.
 *
 * The context is always derived from an active membership (A03/A04), never
 * from request input. T07 middleware calls `set()`/`enforce()`; jobs and raw
 * queries must call `runForTenant()` or `enforce()` before touching domain
 * tables, and `runWithoutTenant()` for trusted seeders/system work.
 *
 * `TenantScope` uses this class in three modes:
 *  - context set: only rows for that tenant are visible;
 *  - enforced with no tenant: fail closed (`where 1 = 0`);
 *  - bypassed / not enforced: legacy CLI/test paths remain unscoped. HTTP
 *    requests outside a tenant context fail closed by default inside the
 *    scope itself, except identity lookups (Membership is intentionally not
 *    globally scoped).
 */
final class TenantContext
{
    private static ?string $tenantId = null;

    private static ?string $membershipId = null;

    private static ?Membership $membership = null;

    private static ?string $timezone = null;

    private static bool $enforced = false;

    private static bool $bypassed = false;

    /**
     * In-process permission cache keyed by tenant + membership. It is cleared
     * on tenant switch, logout/deactivation, and role changes so a stale grant
     * can never survive a context change.
     *
     * @var array<string, list<string>>
     */
    private static array $permissionCache = [];

    public static function set(
        string $tenantId,
        ?Membership $membership = null,
        ?string $timezone = null,
    ): void {
        self::resetPermissionCache();

        self::$tenantId = $tenantId;
        self::$membership = $membership;
        self::$membershipId = $membership?->id;
        self::$timezone = $timezone;
        self::$enforced = true;
        self::$bypassed = false;
    }

    /**
     * Enforce tenant scoping even when no tenant is resolved. With a null
     * tenant, tenant-scoped models fail closed (`where 1 = 0`) which is the
     * AC-X18 contract for missing context.
     */
    public static function enforce(
        ?string $tenantId = null,
        ?Membership $membership = null,
        ?string $timezone = null,
    ): void {
        self::resetPermissionCache();

        self::$tenantId = $tenantId;
        self::$membership = $membership;
        self::$membershipId = $membership?->id;
        self::$timezone = $timezone;
        self::$enforced = true;
        self::$bypassed = false;
    }

    public static function clear(): void
    {
        self::resetPermissionCache();

        self::$tenantId = null;
        self::$membershipId = null;
        self::$membership = null;
        self::$timezone = null;
        self::$enforced = false;
        self::$bypassed = false;
    }

    /**
     * Explicit system bypass for trusted seeders/maintenance and legacy
     * system-level tests. It stays active until `set()`, `enforce()`, `clear()`,
     * or a `runWithoutTenant()` scope ends. Never expose this to request input.
     */
    public static function withoutTenantScope(): void
    {
        self::resetPermissionCache();

        self::$tenantId = null;
        self::$membershipId = null;
        self::$membership = null;
        self::$timezone = null;
        self::$enforced = false;
        self::$bypassed = true;
    }

    /**
     * Trusted system path (seeders, one-off maintenance). Explicit and short
     * lived; never expose this to request-controlled input.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function runWithoutTenant(Closure $callback): mixed
    {
        $snapshot = self::snapshot();
        self::$tenantId = null;
        self::$membershipId = null;
        self::$membership = null;
        self::$timezone = null;
        self::$enforced = false;
        self::$bypassed = true;
        self::resetPermissionCache();

        try {
            return $callback();
        } finally {
            self::restore($snapshot);
        }
    }

    /**
     * Scoped job/raw-query helper. Restores the previous context afterwards so
     * queued work can never leak a tenant into the next job.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function runForTenant(
        string $tenantId,
        Closure $callback,
        ?Membership $membership = null,
        ?string $timezone = null,
    ): mixed {
        $snapshot = self::snapshot();
        self::set($tenantId, $membership, $timezone);

        try {
            return $callback();
        } finally {
            self::restore($snapshot);
        }
    }

    public static function tenantId(): ?string
    {
        return self::$tenantId;
    }

    public static function membershipId(): ?string
    {
        return self::$membershipId;
    }

    public static function membership(): ?Membership
    {
        return self::$membership;
    }

    public static function timezone(): string
    {
        return self::$timezone ?? (string) config('app.timezone', 'UTC');
    }

    public static function today(): string
    {
        return now(self::timezone())->toDateString();
    }

    public static function isEnforced(): bool
    {
        return self::$enforced;
    }

    public static function isBypassed(): bool
    {
        return self::$bypassed;
    }

    public static function hasTenant(): bool
    {
        return self::$tenantId !== null && self::$tenantId !== '';
    }

    /**
     * Cached permission names for one membership. The cache key includes both
     * tenant and membership; a tenant or role change clears it.
     *
     * @return list<string>
     */
    public static function permissionNames(Membership $membership): array
    {
        $key = self::permissionCacheKey($membership->tenant_id, $membership->id);

        if (! array_key_exists($key, self::$permissionCache)) {
            self::$permissionCache[$key] = $membership->getAllPermissions()
                ->pluck('name')
                ->map(static fn (mixed $name): string => (string) $name)
                ->values()
                ->all();
        }

        return self::$permissionCache[$key];
    }

    public static function can(Membership $membership, string $permission): bool
    {
        if (! $membership->isActive()) {
            return false;
        }

        // Permissions are tenant-scoped: a membership from another tenant can
        // never be evaluated against the active tenant context.
        if (! self::hasTenant() || $membership->tenant_id !== self::$tenantId) {
            return false;
        }

        return in_array($permission, self::permissionNames($membership), true);
    }

    public static function forgetMembershipPermissions(?string $tenantId = null, ?string $membershipId = null): void
    {
        if ($membershipId === null) {
            self::resetPermissionCache();

            return;
        }

        if ($tenantId === null) {
            foreach (array_keys(self::$permissionCache) as $key) {
                if (str_ends_with($key, ':'.$membershipId)) {
                    unset(self::$permissionCache[$key]);
                }
            }

            return;
        }

        unset(self::$permissionCache[self::permissionCacheKey($tenantId, $membershipId)]);
    }

    private static function permissionCacheKey(string $tenantId, string $membershipId): string
    {
        return $tenantId.':'.$membershipId;
    }

    private static function resetPermissionCache(): void
    {
        self::$permissionCache = [];
    }

    /**
     * @return array{tenantId: ?string, membershipId: ?string, membership: ?Membership, timezone: ?string, enforced: bool, bypassed: bool, permissions: array<string, list<string>>}
     */
    private static function snapshot(): array
    {
        return [
            'tenantId' => self::$tenantId,
            'membershipId' => self::$membershipId,
            'membership' => self::$membership,
            'timezone' => self::$timezone,
            'enforced' => self::$enforced,
            'bypassed' => self::$bypassed,
            'permissions' => self::$permissionCache,
        ];
    }

    /**
     * @param  array{tenantId: ?string, membershipId: ?string, membership: ?Membership, timezone: ?string, enforced: bool, bypassed: bool, permissions: array<string, list<string>>}  $snapshot
     */
    private static function restore(array $snapshot): void
    {
        self::$tenantId = $snapshot['tenantId'];
        self::$membershipId = $snapshot['membershipId'];
        self::$membership = $snapshot['membership'];
        self::$timezone = $snapshot['timezone'];
        self::$enforced = $snapshot['enforced'];
        self::$bypassed = $snapshot['bypassed'];
        self::$permissionCache = $snapshot['permissions'];
    }
}
