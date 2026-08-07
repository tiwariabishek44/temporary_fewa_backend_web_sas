<?php

namespace App\Support\Theme;

use App\Models\AppSetting;
use App\Support\Settings\Settings;

class ThemePreset
{
    /**
     * All configured presets, keyed by slug.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return config('theme_presets', []);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    /**
     * Expand a preset's sparse variant map into a full, ordered section list for
     * a page, using the canonical manifest for order and the default fallback.
     *
     * @return array<int, array{key: string, variant: string, visible: bool, order: int}>
     */
    public static function sectionsFor(string $slug, string $page): array
    {
        $preset = self::get($slug);
        $manifest = config("home_sections.{$page}", []);
        $overrides = $preset['variants'] ?? [];

        $sections = [];
        $order = 0;

        foreach ($manifest as $key => $allowed) {
            $variant = $overrides[$key] ?? 'default';

            $sections[] = [
                'key' => $key,
                'variant' => in_array($variant, $allowed, true) ? $variant : ($allowed[0] ?? 'default'),
                'visible' => true,
                'order' => $order++,
            ];
        }

        return $sections;
    }

    /**
     * Apply a preset to the current tenant: set the palette and the home section
     * layout, then flush caches. Returns false for an unknown preset.
     */
    public static function apply(string $slug, ?int $updatedBy = null, string $page = 'home'): bool
    {
        if (! self::get($slug)) {
            return false;
        }

        $preset = self::get($slug);

        Theme::selectPalette($preset['palette'], $updatedBy);

        AppSetting::updateValue(
            "theme.sections.{$page}",
            ['value_json' => self::sectionsFor($slug, $page)],
            $updatedBy
        );

        Settings::flushCache();

        return true;
    }
}
