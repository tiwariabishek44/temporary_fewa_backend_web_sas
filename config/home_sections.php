<?php

/*
|--------------------------------------------------------------------------
| Page Section Manifest
|--------------------------------------------------------------------------
|
| Code-defined catalogue of customizable public-page sections. Each page maps
| ordered section keys to their allowed layout-variant slugs. Array order is the
| canonical render order; the first variant slug is the default and always
| renders today's markup. The per-tenant overlay (theme.sections.<page>) can
| reorder, hide, or pick a variant on top of these defaults.
|
*/

return [
    'home' => [
        'banner' => ['default', 'split', 'overlay-card'],
        'welcome' => ['banner-gold', 'default', 'centered', 'banner-strip', 'split-panel', 'glass-card', 'solid-card'],
        'who_we_are' => ['default', 'image-left', 'image-right', 'text-only'],
        'vision' => ['default', 'cards', 'stacked'],
        'president' => ['default', 'photo-right', 'quote'],
        'network' => ['default'],
        'news_grid' => ['default', 'two-column', 'list', 'cards'],
        'associates' => ['default', 'marquee', 'compact-grid'],
        'mobile_app' => ['default', 'image-left', 'minimal', 'showcase', 'gradient-panel', 'boxed-card', 'spotlight', 'dual-phone', 'feature-grid'],
        'stats' => ['default', 'bar', 'plain'],
    ],

    // Other pages plug into the same engine by adding a key here plus a matching
    // resources/views/public/{page}/sections/{key}/{variant}.blade.php tree.
    'about' => [
        'banner' => ['default'],
        'story' => ['default'],
        'mottos' => ['default'],
        'values' => ['default'],
        'faqs' => ['default'],
    ],

    // Contact registers as a fixed page in the superadmin Theme catalog. It
    // has no alternate variants today, so the catalog renders a read-only
    // placeholder showing the available section keys. Future rounds add real
    // variants by shipping matching Blade partials and listing them here.
    'contact' => [
        'banner' => ['default'],
        'content' => ['default'],
    ],
];
