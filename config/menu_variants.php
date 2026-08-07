<?php

/*
|--------------------------------------------------------------------------
| Public Menu / Navbar Variants
|--------------------------------------------------------------------------
|
| Code-defined catalogue of navbar layout variants available to a tenant's
| public site. The active variant is stored per-tenant in `ThemeSetting` under
| key `theme.navbar_variant`. The corresponding markup lives in the
| `App\View\Components\Public\Navigation` component, which selects the
| `resources/views/components/public/navigation-{variant}.blade.php` partial
| at render time.
|
| Adding a new variant = add an entry here AND ship a matching navigation
| partial. The superadmin Theme tab discovers entries from this file; no
| Livewire or PHP changes needed.
|
| Variant content (menu items, labels, links) is owned by the tenant via
| App\Livewire\Admin\Cms\MenuBuilder (persisted to AppSetting `cms.menu_config`).
| Variant selection is owned by the superadmin (this catalog).
|
*/

return [
    'classic' => [
        'label' => 'Classic',
        'description' => 'Logo on the left, links to the right, single horizontal row. Most common.',
    ],

    'centered' => [
        'label' => 'Centered',
        'description' => 'Logo centered above a horizontally centered link row. Editorial feel.',
    ],

    'compact' => [
        'label' => 'Compact',
        'description' => 'Tight single row with smaller padding and a condensed link set. Dense layouts.',
    ],

    // Starting point for an iterative design: currently a duplicate of `centered`
    // with a three-row desktop header (utility bar / centered logo / left-aligned
    // menu row). Mobile is intentionally identical to `centered`. It is a SEPARATE
    // partial rather than a flag on `centered` so that iterating on this layout can
    // never regress the tenants already running `centered`.
    'dda' => [
        'label' => 'DDA style',
        'description' => 'Three rows: utility bar, centered logo, then the menu row aligned from the start. Mobile matches Centered.',
    ],
];
