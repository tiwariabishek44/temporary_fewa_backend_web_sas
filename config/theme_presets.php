<?php

/*
|--------------------------------------------------------------------------
| Theme Presets
|--------------------------------------------------------------------------
|
| Named, whole-site "looks". Each preset bundles a color palette (a slug from
| App\Support\Theme\ColorPalette) with a sparse map of per-section layout
| variant overrides. App\Support\Theme\ThemePreset expands the sparse map
| against config/home_sections.php into a full ordered section list; any
| section not listed falls back to its default variant.
|
| Adding a preset = add an entry here referencing existing palette + variant
| slugs. The ThemePresetTest guards every reference for validity.
|
*/

return [
    'classic' => [
        'label' => 'Classic',
        'palette' => 'ocean-blue',
        'variants' => [
            // All defaults — renders the site exactly as the baseline design.
        ],
    ],

    'editorial' => [
        'label' => 'Editorial',
        'palette' => 'warm-sunset',
        'variants' => [
            'who_we_are' => 'text-only',
            'vision' => 'stacked',
            'president' => 'quote',
            'news_grid' => 'two-column',
            'stats' => 'plain',
        ],
    ],

    'showcase' => [
        'label' => 'Showcase',
        'palette' => 'royal-purple',
        'variants' => [
            'banner' => 'overlay-card',
            'who_we_are' => 'image-right',
            'vision' => 'cards',
            'associates' => 'marquee',
            'mobile_app' => 'image-left',
            'stats' => 'bar',
        ],
    ],

    'minimal' => [
        'label' => 'Minimal',
        'palette' => 'slate-neutral',
        'variants' => [
            'welcome' => 'centered',
            'who_we_are' => 'text-only',
            'vision' => 'cards',
            'news_grid' => 'list',
            'associates' => 'compact-grid',
            'mobile_app' => 'minimal',
            'stats' => 'plain',
        ],
    ],

    'bold' => [
        'label' => 'Bold',
        'palette' => 'crimson-red',
        'variants' => [
            'banner' => 'split',
            'welcome' => 'banner-strip',
            'who_we_are' => 'image-left',
            'vision' => 'cards',
            'president' => 'photo-right',
            'associates' => 'marquee',
            'stats' => 'bar',
        ],
    ],

    'corporate' => [
        'label' => 'Corporate',
        'palette' => 'midnight-navy',
        'variants' => [
            'who_we_are' => 'image-left',
            'vision' => 'cards',
            'news_grid' => 'two-column',
            'associates' => 'compact-grid',
            'mobile_app' => 'image-left',
            'stats' => 'bar',
        ],
    ],
];
