<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Language;
use App\Support\I18n\LanguageRegistryMemo;
use App\Support\I18n\OverlayTranslationLoader;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Wires the DB-backed terminology overlay into Laravel's translator by
 * decorating the `translation.loader` binding. The decorator is installed
 * unconditionally, but is inert (pure file pass-through, zero DB reads) unless
 * the `dynamic_i18n` feature flag is ON — so registering this provider never
 * changes behaviour on its own.
 */
class I18nServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // extend() wraps the loader the framework's TranslationServiceProvider
        // registered, before the `translator` singleton is first resolved.
        $this->app->extend('translation.loader', function (Loader $loader) {
            return new OverlayTranslationLoader($loader);
        });

        // SCOPED (not singleton): Laravel forgets scoped instances between Octane
        // requests and between queue jobs, so the memoized default language can
        // never outlive the request/job that resolved it. See LanguageRegistryMemo
        // for why it is additionally keyed by tenancy scope.
        $this->app->scoped(LanguageRegistryMemo::class);
    }

    public function boot(): void
    {
        // When dynamic i18n is ON, the master(default) rung of the fallback
        // chain must follow the superadmin-chosen default language rather than
        // a hardcoded 'en'. We steer Laravel's fallback_locale to the registry
        // default so, once P2 lets the default change, the overlay fallback
        // follows it automatically. Flag OFF ⇒ untouched (strict parity).
        try {
            if (! Settings::dynamicI18nEnabled()) {
                return;
            }

            $default = Language::defaultCode();
            if ($default !== null && $default !== '') {
                config(['app.fallback_locale' => $default]);
            }
        } catch (Throwable) {
            // Registry/settings not ready (early boot, migrations) — leave the
            // configured fallback_locale in place.
        }
    }
}
