<?php

/*
 * Named per-section color schemes ("multiple color variants per section").
 *
 * Each scheme is a palette-RELATIVE recipe: token => value, where "@<token>"
 * references the tenant's resolved global color for that token and a literal
 * "#hex" is used as-is. PageSectionLayout::expandRecipe() expands "@" refs against
 * Theme::colors() so a scheme adapts to whatever palette/overrides the tenant runs.
 *
 * "inherit" = no override (use the global palette). "custom" is not listed here —
 * it reads the section entry's explicit `colors` map. Add a scheme and it appears
 * in the superadmin Colors picker automatically.
 */
return [
    'inherit' => [],

    'brand' => [
        'background' => '@primary',
        'surface' => '@primary',
        'text' => '#FFFFFF',
        'text_muted' => '#E5E7EB',
    ],

    'inverted' => [
        'background' => '@footer_background',
        'surface' => '@footer_background',
        'text' => '#FFFFFF',
        'text_muted' => '#CBD5E1',
    ],

    'surface' => [
        'background' => '@surface',
        'surface' => '@background',
    ],

    'accent' => [
        'background' => '@accent',
        'surface' => '@accent',
        'text' => '#FFFFFF',
    ],
];
