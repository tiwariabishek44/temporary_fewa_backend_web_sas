<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Dynamic i18n feature flag (global default)
    |--------------------------------------------------------------------------
    |
    | Master switch for the DB-backed terminology overlay (Layer A). When
    | FALSE the custom translation loader is a pure pass-through to Laravel's
    | file loader — behaviour is byte-for-byte identical to plain file
    | translations and ZERO translation rows are read from the database.
    |
    | This is only the DEFAULT. Each tenant may override it via the
    | `i18n.dynamic_enabled` AppSetting (see App\Support\Settings\Settings::
    | dynamicI18nEnabled()), so the flag can be flipped per-tenant during
    | rollout without a code deploy.
    |
    */
    'enabled' => env('DYNAMIC_I18N_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Compiled overlay cache
    |--------------------------------------------------------------------------
    |
    | The merged (master + tenant) overlay is compiled per (scope, locale,
    | group) and cached. `version` seeds the cache-busting counter; bumping it
    | (App\Support\I18n\TranslationOverlay::bumpVersion()) invalidates every
    | cached overlay at once. `cache_ttl` is the per-entry TTL in seconds.
    |
    */
    'version' => (int) env('I18N_OVERLAY_VERSION', 1),
    'cache_ttl' => (int) env('I18N_CACHE_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | Maximum number of ACTIVE languages
    |--------------------------------------------------------------------------
    |
    | Hard cap on how many languages the superadmin may have active at once
    | (the registry ships with 5 slots: en, ne, ko + 2 reserved). The
    | languages management UI blocks activating a language beyond this cap.
    |
    */
    'max_active_languages' => (int) env('I18N_MAX_ACTIVE_LANGUAGES', 5),

    /*
    |--------------------------------------------------------------------------
    | Overlay cache store
    |--------------------------------------------------------------------------
    |
    | The store used for BOTH the version counter and the compiled overlays. It
    | must be pinned to a single shared connection (not the tenant-swapped
    | default), so a master edit in central context invalidates every tenant's
    | overlay. See the 'i18n' store in config/cache.php.
    |
    */
    'cache_store' => env('I18N_CACHE_STORE', 'i18n'),
];
