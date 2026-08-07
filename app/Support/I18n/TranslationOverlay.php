<?php

declare(strict_types=1);

namespace App\Support\I18n;

use App\Models\TenantTranslation;
use App\Models\Translation;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Public API for the DB-backed terminology overlay (Layer A).
 *
 * Compiles the merged (master + tenant) override map for a given (locale,
 * group), caches it per (scope, locale, group, version), and exposes the
 * cache-busting version counter. The custom translation loader
 * (App\Support\I18n\OverlayTranslationLoader) calls into this class; nothing
 * here runs when the `dynamic_i18n` flag is OFF.
 *
 * Public surface:
 *   - enabled(): bool                          feature-flag gate
 *   - overlayFor(string $locale, string $group): array<string,string>
 *   - version(): int / bumpVersion(): int / flush(): void   cache busting
 *   - scopeKey(): string                       current cache scope
 */
final class TranslationOverlay
{
    /** Cache key holding the global overlay version counter. */
    private const VERSION_CACHE_KEY = 'i18n:overlay:version';

    /**
     * The cache repository the overlay uses. Pinned to a fixed shared store
     * (config i18n.cache_store → the central-connection 'i18n' store) so the
     * version counter and compiled overlays live in ONE place regardless of
     * tenant context. Without this a master edit in central context would bump
     * the version in the central cache table while tenant requests read their
     * own (tenant-swapped) cache table and serve stale overlays.
     */
    private static function store(): CacheRepository
    {
        return Cache::store(config('i18n.cache_store'));
    }

    /**
     * Whether the DB overlay is active. Delegates to the AppSetting-backed
     * feature flag (config default + per-tenant override). When false the
     * loader is a pure file pass-through and this class is never consulted.
     */
    public static function enabled(): bool
    {
        return Settings::dynamicI18nEnabled();
    }

    /**
     * The compiled override map for a (locale, group), keyed by dot-notation
     * translation key → value. Master rows first, tenant rows overlaid on top,
     * so a tenant override always wins. Cached per (scope, locale, group,
     * version); returns [] on any failure so the loader falls back to files.
     *
     * @return array<string, string>
     */
    public static function overlayFor(string $locale, string $group): array
    {
        $key = sprintf(
            'i18n:overlay:%s:%s:%s:v%d',
            self::scopeKey(),
            $locale,
            $group,
            self::version(),
        );

        $ttl = max(1, (int) config('i18n.cache_ttl', 3600));

        try {
            return self::store()->remember($key, $ttl, static fn (): array => self::compile($locale, $group));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Build the override map straight from the database (no cache).
     *
     * @return array<string, string>
     */
    private static function compile(string $locale, string $group): array
    {
        $result = [];

        // 1. Master (central) rows apply to every tenant.
        try {
            foreach (self::masterRows($locale, $group) as $key => $value) {
                $result[$key] = $value;
            }
        } catch (Throwable) {
            // Central translations table missing/unreachable → skip master.
        }

        // 2. Tenant (tenant-DB) overrides overlay master, but only inside a
        //    tenant context. In central context there is no tenant DB to read.
        if (tenancy()->initialized && tenant() !== null) {
            try {
                foreach (self::tenantRows($locale, $group) as $key => $value) {
                    $result[$key] = $value;
                }
            } catch (Throwable) {
                // Tenant translations table missing → keep master-only overlay.
            }
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private static function masterRows(string $locale, string $group): array
    {
        return Translation::query()
            ->where('scope', Translation::SCOPE_MASTER)
            ->where('locale', $locale)
            ->where('group', $group)
            ->pluck('value', 'key')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private static function tenantRows(string $locale, string $group): array
    {
        return TenantTranslation::query()
            ->where('locale', $locale)
            ->where('group', $group)
            ->pluck('value', 'key')
            ->all();
    }

    /**
     * Cache scope for the current context: per-tenant when tenancy is
     * initialized, otherwise the shared central scope. Keeps one tenant's
     * compiled overlay from leaking into another's cache entry.
     */
    public static function scopeKey(): string
    {
        if (tenancy()->initialized && ($tenant = tenant()) !== null) {
            return 'tenant:'.$tenant->getTenantKey();
        }

        return 'central';
    }

    /** Current global overlay version (seeds cache keys). Read from the shared store. */
    public static function version(): int
    {
        try {
            return (int) self::store()->get(self::VERSION_CACHE_KEY, (int) config('i18n.version', 1));
        } catch (Throwable) {
            return (int) config('i18n.version', 1);
        }
    }

    /**
     * Increment the global overlay version, invalidating every cached overlay
     * at once. Called by the P2 save flow whenever a master/tenant row changes.
     * Writes to the shared store so the bump is visible in every tenant context.
     */
    public static function bumpVersion(): int
    {
        $next = self::version() + 1;
        self::store()->forever(self::VERSION_CACHE_KEY, $next);

        return $next;
    }

    /** Alias for bumpVersion(): drop all compiled overlays. */
    public static function flush(): void
    {
        self::bumpVersion();
    }

    /**
     * Set a translation value on the given key/group/locale and bust caches.
     * A convenience for seeders/tests/tinker; the P2 admin UI will own the real
     * write path. $tenant=true writes a tenant override (current tenant DB),
     * otherwise a master row (central).
     */
    public static function set(string $locale, string $group, string $key, ?string $value, bool $tenant = false): void
    {
        if ($tenant) {
            TenantTranslation::query()->updateOrCreate(
                ['scope' => Translation::SCOPE_TENANT, 'locale' => $locale, 'group' => $group, 'key' => $key],
                ['value' => $value],
            );
        } else {
            Translation::query()->updateOrCreate(
                ['scope' => Translation::SCOPE_MASTER, 'locale' => $locale, 'group' => $group, 'key' => $key],
                ['value' => $value],
            );
        }

        self::flush();
    }
}
