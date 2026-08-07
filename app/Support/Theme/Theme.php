<?php

namespace App\Support\Theme;

use App\Models\ThemeSetting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Theme
{
    private const CACHE_KEY = 'theme.settings.cache';

    /**
     * Allowed per-tenant logo aspect ratios (W:H), in display order.
     * The picker, validation, cropper and public navbar all key off this list.
     */
    public const LOGO_RATIOS = ['2:1', '4:1', '1:1', '1:3', '5:1', '2:3'];

    /** Default logo aspect ratio when none is set. */
    public const LOGO_RATIO_DEFAULT = '2:1';

    /**
     * Normalize an arbitrary ratio string to one of the allowed values,
     * falling back to the default when unknown/blank.
     */
    public static function normalizeLogoRatio(?string $ratio): string
    {
        return in_array($ratio, self::LOGO_RATIOS, true) ? $ratio : self::LOGO_RATIO_DEFAULT;
    }

    /**
     * Convert a ratio string ("2:1") to a CSS `aspect-ratio` value ("2 / 1").
     * Unknown ratios fall back to the default.
     */
    public static function logoAspectCss(?string $ratio): string
    {
        return str_replace(':', ' / ', self::normalizeLogoRatio($ratio));
    }

    /**
     * Convert a ratio string ("2:1") to a numeric width/height float (2.0).
     * Used by the tenant-admin image cropper. Unknown ratios fall back to the
     * default. Returns a positive float (never division by zero).
     */
    public static function logoAspectFloat(?string $ratio): float
    {
        [$w, $h] = array_map('floatval', explode(':', self::normalizeLogoRatio($ratio)));

        return $h > 0 ? round($w / $h, 4) : 1.0;
    }

    /**
     * Cache key scoped to the current tenant.
     *
     * The cache backend is shared across tenants and CacheTenancyBootstrapper
     * is intentionally disabled, so an unscoped key would let one tenant read
     * another's cached theme. theme_settings only exist in tenant DBs, but the
     * central fallback keeps the helper safe outside tenant context.
     */
    private static function cacheKey(): string
    {
        if (tenancy()->initialized && ($tenant = tenant()) !== null) {
            return 'tenant:'.$tenant->getTenantKey().':'.self::CACHE_KEY;
        }

        return self::CACHE_KEY;
    }

    public static function all(): array
    {
        return Cache::remember(self::cacheKey(), now()->addMinutes(10), function (): array {
            try {
                return ThemeSetting::query()
                    ->select(['key', 'value_string', 'value_bool', 'value_json'])
                    ->get()
                    ->mapWithKeys(function (ThemeSetting $setting): array {
                        return [$setting->key => $setting->value_string ?? $setting->value_bool ?? $setting->value_json];
                    })
                    ->toArray();
            } catch (Throwable) {
                return [];
            }
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return Arr::get(self::all(), $key, $default);
    }

    public static function clear(): void
    {
        Cache::forget(self::cacheKey());
    }

    public static function assetUrl(?string $path, string $defaultAsset): string
    {
        if (blank($path)) {
            return asset($defaultAsset);
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        return asset($path);
    }

    /**
     * Get the currently selected palette slug.
     */
    public static function selectedPalette(): string
    {
        return self::get('theme.palette', ColorPalette::default());
    }

    /**
     * Select a color palette.
     */
    public static function selectPalette(string $slug, ?int $updatedBy = null): void
    {
        ThemeSetting::updateOrCreate(
            ['key' => 'theme.palette'],
            [
                'value_string' => $slug,
                'updated_by' => $updatedBy,
            ]
        );

        self::clear();
    }

    /**
     * The tenant's sanitized global color overrides (token => hex). Empty when none.
     *
     * @return array<string, string>
     */
    public static function colorOverrides(): array
    {
        $stored = self::get('theme.color_overrides', []);

        return ColorPalette::sanitize(is_array($stored) ? $stored : []);
    }

    /**
     * Persist the tenant's global color overrides (sanitized) and bust the cache.
     * updated_by is null: theme_settings.updated_by FKs admin_users (tenant), and
     * the editor is a superadmin with no admin_users row.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function saveColorOverrides(array $overrides, ?int $updatedBy = null): void
    {
        ThemeSetting::updateOrCreate(
            ['key' => 'theme.color_overrides'],
            ['value_json' => ColorPalette::sanitize($overrides), 'updated_by' => $updatedBy]
        );

        self::clear();
    }

    /**
     * Get theme colors: selected palette merged with the tenant's global overrides.
     */
    public static function colors(): array
    {
        return array_merge(
            ColorPalette::colors(self::selectedPalette()),
            self::colorOverrides()
        );
    }
}
