<?php

namespace App\Support\Cache;

use Closure;

/**
 * Thin static helper over TenantCache for member-type data.
 *
 * Uses a version-counter busting strategy: a single `flush()` call
 * increments the version integer stored in the tenant cache, making all
 * previously-generated keys (which embed the old version number)
 * unreachable without requiring a cache tag-aware driver.
 *
 * All keys are tenant-scoped through TenantCache.
 */
class MemberTypeCache
{
    private const VERSION_KEY = 'member_types.cache_version';

    private const DEFAULT_TTL_MINUTES = 10;

    /**
     * Return the current cache version for the active tenant.
     */
    public static function version(): int
    {
        return (int) TenantCache::get(self::VERSION_KEY, 1);
    }

    /**
     * Cache the public member-type list for a given locale.
     *
     * Key: member_types.public.v{version}.{locale}
     */
    public static function rememberPublic(string $locale, Closure $cb): mixed
    {
        $key = 'member_types.public.v'.self::version().'.'.$locale;

        return TenantCache::remember($key, now()->addMinutes(self::DEFAULT_TTL_MINUTES), $cb);
    }

    /**
     * Cache the entries for a given member-type slug + locale.
     *
     * Key: member_types.entries.v{version}.{slug}.{locale}
     */
    public static function rememberEntries(string $slug, string $locale, Closure $cb): mixed
    {
        $key = 'member_types.entries.v'.self::version().'.'.$slug.'.'.$locale;

        return TenantCache::remember($key, now()->addMinutes(self::DEFAULT_TTL_MINUTES), $cb);
    }

    /**
     * Bust the version counter so all existing locale/slug variant keys
     * become unreachable on the next read.
     */
    public static function flush(): void
    {
        $next = self::version() + 1;
        TenantCache::forever(self::VERSION_KEY, $next);
    }
}
