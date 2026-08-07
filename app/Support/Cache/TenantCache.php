<?php

namespace App\Support\Cache;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Tenant-aware wrapper around the Cache facade.
 *
 * The shared cache backend (Redis) is intentionally not split per tenant
 * (CacheTenancyBootstrapper is disabled in config/tenancy.php because it
 * requires a tag-aware driver and adds operational overhead). Without
 * scoping, two tenants writing the same bare key would read each other's
 * payloads — a 5-minute cross-tenant data leak per cache TTL.
 *
 * This helper applies the same prefix pattern used by App\Support\Settings\Settings:
 *   - "tenant:{id}:{key}" when tenancy is initialized
 *   - "central:{key}"    otherwise (superadmin / central context)
 *
 * Mirrors Cache facade signatures (remember, put, get, forget, has,
 * rememberForever) so call-site changes are limited to swapping the facade
 * name and leaving the key string untouched.
 */
class TenantCache
{
    /**
     * Prefix the key with the active tenant id, or the central marker.
     */
    public static function key(string $key): string
    {
        if (function_exists('tenancy') && tenancy()->initialized && ($tenant = tenant()) !== null) {
            return 'tenant:'.$tenant->getTenantKey().':'.$key;
        }

        return 'central:'.$key;
    }

    public static function remember(string $key, $ttl, Closure $callback): mixed
    {
        return Cache::remember(self::key($key), $ttl, $callback);
    }

    public static function rememberForever(string $key, Closure $callback): mixed
    {
        return Cache::rememberForever(self::key($key), $callback);
    }

    public static function put(string $key, mixed $value, $ttl = null): bool
    {
        return Cache::put(self::key($key), $value, $ttl);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::get(self::key($key), $default);
    }

    public static function has(string $key): bool
    {
        return Cache::has(self::key($key));
    }

    public static function forget(string $key): bool
    {
        return Cache::forget(self::key($key));
    }

    public static function forever(string $key, mixed $value): bool
    {
        return Cache::forever(self::key($key), $value);
    }
}
