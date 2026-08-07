<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Associate placement catalogue
    |--------------------------------------------------------------------------
    |
    | Placement is set PER associate-type and governs where (in addition to the
    | always-on /associates page) that type's active associates appear on the
    | public site. The list is intentionally config-driven so new locations
    | (e.g. 'center', 'sidebar') can be added later without a migration — the
    | admin Placement <select> and the public AssociatesBlock both read this
    | catalogue.
    |
    | key          => admin-facing label
    |   home_section : rendered in the home page "associates" section (sourced
    |                  by HomePageRepository from home_section-placed types).
    |   above_footer : a logo strip above the footer on every public page.
    |   in_footer    : a compact logo row inside the footer on every page.
    |   hidden       : only appears on the dedicated /associates page.
    |
    | Every ACTIVE type always appears on /associates regardless of placement.
    |
    */
    'placements' => [
        'home_section' => 'Home page section',
        'above_footer' => 'Above the footer (all pages)',
        'in_footer' => 'Inside the footer (all pages)',
        'hidden' => 'Only on the Associates page',
    ],
];
