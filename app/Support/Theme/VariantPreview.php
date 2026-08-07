<?php

namespace App\Support\Theme;

/**
 * Resolves preview image URLs for the Theme tab's page-section variant
 * picker. Returns null when no image is committed for a variant — the view
 * is expected to render a CSS skeleton in that case.
 *
 * File layout (commit static PNGs into the public asset tree):
 *   public/images/theme-previews/sections/{page}/{section_key}/{variant}.png
 *
 * NOTE: The Menu tab no longer uses static PNGs — it renders a live HTML
 * preview of each navbar variant via `<x-superadmin.menu-variant-preview>`.
 * The `forMenu()` helper + `menu/` PNG directory were removed when that
 * switchover landed.
 *
 * Authoring workflow + dimensions live in docs/theme/variant-screenshots.md.
 */
class VariantPreview
{
    private const SECTION_DIR = 'images/theme-previews/sections';

    /** Asset URL for a section variant preview, or null. */
    public static function forSection(string $page, string $key, string $variant): ?string
    {
        return self::resolve(self::SECTION_DIR.'/'.$page.'/'.$key.'/'.$variant.'.png');
    }

    private static function resolve(string $relativePath): ?string
    {
        if (! is_file(public_path($relativePath))) {
            return null;
        }

        return asset($relativePath);
    }
}
