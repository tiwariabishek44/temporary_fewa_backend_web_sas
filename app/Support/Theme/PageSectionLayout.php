<?php

namespace App\Support\Theme;

use App\Support\Settings\Settings;

class PageSectionLayout
{
    /**
     * Selectable per-section color scheme names: config schemes + 'custom'.
     *
     * @return array<int, string>
     */
    public static function colorSchemes(): array
    {
        return [...array_keys(config('section_color_schemes', ['inherit' => []])), 'custom'];
    }

    /**
     * Expand a scheme recipe against a resolved global color map. "@token" → the
     * global token's hex; literal "#hex" passes through. Sanitized to editable
     * tokens with valid hex.
     *
     * @param  array<string, string>  $recipe
     * @param  array<string, string>  $globalColors
     * @return array<string, string>
     */
    public static function expandRecipe(array $recipe, array $globalColors): array
    {
        $expanded = [];
        foreach ($recipe as $token => $value) {
            if (is_string($value) && str_starts_with($value, '@')) {
                $ref = substr($value, 1);
                if (isset($globalColors[$ref])) {
                    $expanded[$token] = $globalColors[$ref];
                }
            } else {
                $expanded[$token] = $value;
            }
        }

        return ColorPalette::sanitize($expanded);
    }

    /**
     * Resolve one section's effective color override map (token => hex) from its
     * stored color_scheme/colors and the resolved global colors. Empty = inherit.
     *
     * @param  array<string, mixed>  $entry
     * @param  array<string, string>  $globalColors
     * @return array<string, string>
     */
    public static function resolveSectionColors(array $entry, array $globalColors): array
    {
        $scheme = $entry['color_scheme'] ?? 'inherit';

        if ($scheme === 'inherit' || $scheme === '') {
            return [];
        }

        if ($scheme === 'custom') {
            return ColorPalette::sanitize(is_array($entry['colors'] ?? null) ? $entry['colors'] : []);
        }

        $recipe = config("section_color_schemes.{$scheme}");

        return is_array($recipe) ? self::expandRecipe($recipe, $globalColors) : [];
    }

    /**
     * Merge a {key => ['color_scheme'=>..,'colors'=>..]} map into an existing
     * sections overlay, preserving variant/visible/order. Sections that revert to
     * 'inherit' have their color fields stripped; entries left with only 'key'
     * are dropped to keep the overlay tidy.
     *
     * @param  array<int, array<string, mixed>>  $overlay
     * @param  array<string, array<string, mixed>>  $colorByKey
     * @return array<int, array<string, mixed>>
     */
    public static function mergeColorOverlay(array $overlay, array $colorByKey): array
    {
        $byKey = [];
        foreach ($overlay as $entry) {
            if (is_array($entry) && isset($entry['key'])) {
                $byKey[$entry['key']] = $entry;
            }
        }

        foreach ($colorByKey as $key => $color) {
            $entry = $byKey[$key] ?? ['key' => $key];
            $scheme = $color['color_scheme'] ?? 'inherit';

            if ($scheme === 'inherit') {
                unset($entry['color_scheme'], $entry['colors']);
            } else {
                $entry['color_scheme'] = $scheme;
                $entry['colors'] = $scheme === 'custom'
                    ? ColorPalette::sanitize($color['colors'] ?? [])
                    : [];
            }

            $byKey[$key] = $entry;
        }

        return array_values(array_filter($byKey, fn (array $e): bool => count($e) > 1));
    }

    /**
     * Resolve the ordered, visible, variant-tagged section list for a page.
     *
     * Canonical manifest defaults are merged with the per-tenant overlay stored
     * at theme.sections.<page>. With no overlay the result is the canonical list
     * in canonical order, all visible, all on the default variant.
     *
     * @return array<int, array{key: string, variant: string, colors: array<string, string>}>
     */
    public static function resolve(string $page): array
    {
        $overlay = Settings::getArray("theme.sections.{$page}", []);
        $rows = self::merge($page, $overlay);

        $colorByKey = collect($overlay)
            ->filter(fn ($e): bool => is_array($e) && isset($e['key']))
            ->keyBy('key');
        $globalColors = Theme::colors();

        return array_values(array_map(
            fn (array $s): array => [
                'key' => $s['key'],
                'variant' => $s['variant'],
                'colors' => self::resolveSectionColors($colorByKey->get($s['key'], []), $globalColors),
            ],
            array_filter($rows, fn (array $s): bool => $s['visible'])
        ));
    }

    /**
     * Build the full editor row set for a page: every section (including hidden),
     * in resolved order, each carrying its visibility, order, chosen variant,
     * available variants and a human label. Pure — takes an explicit overlay so
     * the superadmin UI can build it inside tenant context.
     *
     * @param  array<int, array<string, mixed>>  $overlay
     * @return array<int, array{key: string, label: string, visible: bool, order: int, variant: string, variants: array<int, string>, color_scheme: string, colors: array<string, string>}>
     */
    public static function editorRows(string $page, array $overlay): array
    {
        $manifest = self::manifest($page);
        $colorByKey = collect($overlay)
            ->filter(fn ($e): bool => is_array($e) && isset($e['key']))
            ->keyBy('key');

        return array_map(function (array $row) use ($manifest, $colorByKey): array {
            $entry = $colorByKey->get($row['key'], []);

            return [
                'key' => $row['key'],
                'label' => self::label($row['key']),
                'visible' => $row['visible'],
                'order' => $row['order'],
                'variant' => $row['variant'],
                'variants' => $manifest[$row['key']] ?? ['default'],
                'color_scheme' => $entry['color_scheme'] ?? 'inherit',
                'colors' => is_array($entry['colors'] ?? null) ? ColorPalette::sanitize($entry['colors']) : [],
            ];
        }, self::merge($page, $overlay));
    }

    /**
     * Merge canonical manifest defaults with an overlay into an ordered row set.
     * Unknown overlay keys are ignored; unmentioned sections keep their defaults;
     * invalid variants coerce to the section's default.
     *
     * @param  array<int, array<string, mixed>>  $overlay
     * @return array<int, array{key: string, visible: bool, order: int, variant: string}>
     */
    private static function merge(string $page, array $overlay): array
    {
        $manifest = self::manifest($page);

        $sections = [];
        $order = 0;
        foreach ($manifest as $key => $variants) {
            $sections[$key] = [
                'key' => $key,
                'visible' => true,
                'order' => $order++,
                'variant' => $variants[0] ?? 'default',
            ];
        }

        foreach ($overlay as $entry) {
            $key = $entry['key'] ?? null;
            if (! is_string($key) || ! isset($sections[$key])) {
                continue;
            }

            if (array_key_exists('visible', $entry)) {
                $sections[$key]['visible'] = (bool) $entry['visible'];
            }

            if (array_key_exists('order', $entry)) {
                $sections[$key]['order'] = (int) $entry['order'];
            }

            if (array_key_exists('variant', $entry)) {
                $allowed = $manifest[$key];
                $sections[$key]['variant'] = in_array($entry['variant'], $allowed, true)
                    ? $entry['variant']
                    : ($allowed[0] ?? 'default');
            }
        }

        $sections = array_values($sections);

        usort($sections, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return $sections;
    }

    private static function label(string $key): string
    {
        return ucwords(str_replace('_', ' ', $key));
    }

    /**
     * The code-defined section manifest for a page: ordered keys → variant allow-list.
     *
     * @return array<string, array<int, string>>
     */
    private static function manifest(string $page): array
    {
        return config("home_sections.{$page}", []);
    }
}
