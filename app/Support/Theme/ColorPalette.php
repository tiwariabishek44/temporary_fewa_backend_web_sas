<?php

namespace App\Support\Theme;

class ColorPalette
{
    /**
     * Status colors are fixed across all palettes (semantic meaning).
     */
    public const STATUS_COLORS = [
        'success' => '#10B981',
        'warning' => '#F59E0B',
        'danger' => '#EF4444',
    ];

    /**
     * The palette tokens a tenant may customize. Status colors are intentionally
     * excluded — they carry fixed semantic meaning (accessibility).
     */
    public const EDITABLE_TOKENS = [
        'primary', 'secondary', 'accent',
        'text', 'text_muted',
        'background', 'surface', 'border',
        'topbar_background', 'footer_background',
    ];

    /**
     * True when $value is a valid 3- or 6-digit hex color (e.g. "#FFF", "#1D4ED8").
     */
    public static function isValidHex(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/', $value) === 1;
    }

    /**
     * Keep only EDITABLE_TOKENS whose value is a valid hex color, in token order.
     * Unknown tokens and malformed/non-string values are dropped — defense in
     * depth so a bad override can never reach CSS injection.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, string>
     */
    public static function sanitize(array $overrides): array
    {
        $clean = [];
        foreach (self::EDITABLE_TOKENS as $token) {
            if (array_key_exists($token, $overrides) && self::isValidHex($overrides[$token])) {
                $clean[$token] = $overrides[$token];
            }
        }

        return $clean;
    }

    public const DEFAULT = 'ocean-blue';

    /**
     * All available color palettes.
     *
     * Each palette defines: primary, secondary, accent, text, text_muted,
     * background, surface, border, topbar_background, footer_background.
     */
    public const PALETTES = [
        'ocean-blue' => [
            'label' => 'Ocean Blue',
            'primary' => '#1D4ED8',
            'secondary' => '#7C3AED',
            'accent' => '#F97316',
            'text' => '#1F2937',
            'text_muted' => '#475569',
            'background' => '#FFFFFF',
            'surface' => '#F8FAFC',
            'border' => '#E2E8F0',
            'topbar_background' => '#1D4ED8',
            'footer_background' => '#0F172A',
        ],

        'forest-green' => [
            'label' => 'Forest Green',
            'primary' => '#15803D',
            'secondary' => '#0D9488',
            'accent' => '#EAB308',
            'text' => '#1A2E1A',
            'text_muted' => '#4B6B4B',
            'background' => '#FFFFFF',
            'surface' => '#F0FDF4',
            'border' => '#D1E7DD',
            'topbar_background' => '#15803D',
            'footer_background' => '#14532D',
        ],

        'royal-purple' => [
            'label' => 'Royal Purple',
            'primary' => '#7C3AED',
            'secondary' => '#DB2777',
            'accent' => '#F59E0B',
            'text' => '#1E1B2E',
            'text_muted' => '#6B6880',
            'background' => '#FFFFFF',
            'surface' => '#FAF5FF',
            'border' => '#E4D5F7',
            'topbar_background' => '#7C3AED',
            'footer_background' => '#2E1065',
        ],

        'warm-sunset' => [
            'label' => 'Warm Sunset',
            'primary' => '#5C3A1E',
            'secondary' => '#7B5B3A',
            'accent' => '#D4830A',
            'text' => '#1f1108',
            'text_muted' => '#6B5A4E',
            'background' => '#FFFFFF',
            'surface' => '#FAF6F1',
            'border' => '#D9CBBA',
            'topbar_background' => '#1f1108',
            'footer_background' => '#1f1108',
        ],

        'rose-pink' => [
            'label' => 'Rose Pink',
            'primary' => '#DB2777',
            'secondary' => '#9333EA',
            'accent' => '#F97316',
            'text' => '#1C1917',
            'text_muted' => '#737373',
            'background' => '#FFFFFF',
            'surface' => '#FFF1F2',
            'border' => '#FECDD3',
            'topbar_background' => '#DB2777',
            'footer_background' => '#500724',
        ],

        'slate-neutral' => [
            'label' => 'Slate Neutral',
            'primary' => '#475569',
            'secondary' => '#64748B',
            'accent' => '#0EA5E9',
            'text' => '#0F172A',
            'text_muted' => '#64748B',
            'background' => '#FFFFFF',
            'surface' => '#F8FAFC',
            'border' => '#E2E8F0',
            'topbar_background' => '#334155',
            'footer_background' => '#0F172A',
        ],

        'crimson-red' => [
            'label' => 'Crimson Red',
            'primary' => '#DC2626',
            'secondary' => '#9333EA',
            'accent' => '#F59E0B',
            'text' => '#1C1917',
            'text_muted' => '#78716C',
            'background' => '#FFFFFF',
            'surface' => '#FEF2F2',
            'border' => '#FECACA',
            'topbar_background' => '#DC2626',
            'footer_background' => '#450A0A',
        ],

        'ncda-brand' => [
            'label' => 'NCDA Brand',
            'primary' => '#EF0B0E',
            'secondary' => '#0000FE',
            'accent' => '#0000FE',
            'text' => '#0B1020',
            'text_muted' => '#475569',
            'background' => '#FFFFFF',
            'surface' => '#F8FAFC',
            'border' => '#BAE6FD',
            'topbar_background' => '#EF0B0E',
            'footer_background' => '#0B1020',
        ],

        'teal' => [
            'label' => 'Teal',
            'primary' => '#0D9488',
            'secondary' => '#2563EB',
            'accent' => '#F97316',
            'text' => '#134E4A',
            'text_muted' => '#5E8A87',
            'background' => '#FFFFFF',
            'surface' => '#F0FDFA',
            'border' => '#CCFBF1',
            'topbar_background' => '#0D9488',
            'footer_background' => '#042F2E',
        ],

        'golden-amber' => [
            'label' => 'Golden Amber',
            'primary' => '#F59E0C',
            'secondary' => '#D97706',
            'accent' => '#F59E0C',
            'text' => '#1C1917',
            'text_muted' => '#78716C',
            'background' => '#FFFFFF',
            'surface' => '#FEF3C7',
            'border' => '#FCD34D',
            'topbar_background' => '#F59E0C',
            'footer_background' => '#451A03',
        ],

        'vibrant-blue' => [
            'label' => 'Vibrant Blue',
            'primary' => '#3B83F6',
            'secondary' => '#2563EB',
            'accent' => '#0EA5E9',
            'text' => '#0C1B38',
            'text_muted' => '#475569',
            'background' => '#FFFFFF',
            'surface' => '#DBEAFE',
            'border' => '#93C5FD',
            'topbar_background' => '#3B83F6',
            'footer_background' => '#0C2349',
        ],

        'midnight-navy' => [
            'label' => 'Midnight Navy',
            'primary' => '#1F3A5F',
            'secondary' => '#2D5A8C',
            'accent' => '#3B83F6',
            'text' => '#0F172A',
            'text_muted' => '#475569',
            'background' => '#FFFFFF',
            'surface' => '#EFF6FF',
            'border' => '#BFDBFE',
            'topbar_background' => '#1F3A5F',
            'footer_background' => '#0F172A',
        ],
    ];

    /**
     * Get a palette by slug, or null if not found.
     */
    public static function get(string $slug): ?array
    {
        return self::PALETTES[$slug] ?? null;
    }

    /**
     * Get all palettes (for admin selector UI).
     */
    public static function all(): array
    {
        return self::PALETTES;
    }

    /**
     * Get the full color map for a palette (palette colors + fixed status colors).
     * Ready for CSS variable injection.
     */
    public static function colors(string $slug): array
    {
        $palette = self::get($slug) ?? self::get(self::DEFAULT);

        $colors = collect($palette)
            ->except('label')
            ->toArray();

        return array_merge($colors, self::STATUS_COLORS);
    }

    /**
     * Get the default palette slug.
     */
    public static function default(): string
    {
        return self::DEFAULT;
    }
}
