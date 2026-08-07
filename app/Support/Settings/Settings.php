<?php

namespace App\Support\Settings;

use App\Models\AppSetting;
use App\Models\Language;
use App\Models\Tenant;
use App\Models\TenantModule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Settings
{
    private const CACHE_KEY = 'app_settings.cache';

    /**
     * Cache key scoped to the current tenant.
     *
     * The cache backend (array/database/redis) is shared across tenants and
     * CacheTenancyBootstrapper is intentionally disabled, so an unscoped key
     * would let one tenant read another's cached settings. In central
     * (non-tenant) context we keep the bare key so superadmin settings are
     * unaffected.
     */
    private static function cacheKey(): string
    {
        if (tenancy()->initialized && ($tenant = tenant()) !== null) {
            return 'tenant:'.$tenant->getTenantKey().':'.self::CACHE_KEY;
        }

        return self::CACHE_KEY;
    }

    public static function all(): Collection
    {
        $ttl = max(1, (int) config('settings.cache_ttl'));

        return Cache::remember(self::cacheKey(), now()->addSeconds($ttl), function () {
            try {
                return AppSetting::query()
                    ->select(['key', 'value_string', 'value_int', 'value_bool', 'value_json'])
                    ->get()
                    ->mapWithKeys(fn (AppSetting $setting) => [$setting->key => $setting->value]);
            } catch (Throwable) {
                return collect();
            }
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $settings = self::all();

        $fallback = data_get(config('settings.defaults'), $key, $default);

        if ($settings->has($key)) {
            return $settings->get($key);
        }

        return $fallback;
    }

    public static function getInt(string $key, ?int $default = null): ?int
    {
        $value = self::get($key, $default);

        return is_null($value) ? null : (int) $value;
    }

    public static function getBool(string $key, ?bool $default = null): ?bool
    {
        $value = self::get($key, $default);

        return is_null($value) ? null : (bool) $value;
    }

    public static function getArray(string $key, array $default = []): array
    {
        $value = self::get($key, $default);

        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : $default;
        }

        return $default;
    }

    /**
     * The tenant's own display name for the given locale — the single source of
     * truth for the `:name` placeholder in shared translation strings.
     *
     * Shared lang files must NEVER hardcode an organization name: every tenant
     * renders the same `lang/{locale}/*.php`, so a literal name there leaks one
     * client's brand into all 28 tenants' public pages AND outbound email. (It
     * did: `lang/ne/*` shipped "काठमाडौँ मदिरा संघ" — the founding client — to
     * every tenant.) Strings interpolate `:name` and callers resolve it here.
     *
     * Fallback chain, first non-blank wins:
     *   1. STORED `org.name_{locale}` — the tenant's name in the requested locale.
     *   2. STORED `org.name_en`       — the tenant's English name. A tenant that
     *                                   filled in only the English name still
     *                                   gets ITS OWN name on Nepali pages.
     *   3. `tenant()->name`           — central `tenants.name`, NOT NULL, so a
     *                                   tenant that set no org name at all still
     *                                   gets its own name rather than a stranger's.
     *   4. config `defaults.org.name_*` — the SaaS vendor's name. Only reachable
     *                                   with NO tenant (central/superadmin pages),
     *                                   which is the one place it is the right answer.
     *   5. `common.the_organization`  — a neutral, locale-correct noun.
     *
     * Steps 1-2 deliberately read the STORED settings (self::all()) instead of
     * self::get(): get() transparently substitutes the config default, and
     * config/settings.php defines `defaults.org.name_ne` = the vendor's Nepali
     * name. Going through get() would let that default short-circuit steps 2-3,
     * so a tenant with only an English name set would render the VENDOR's name
     * in its Nepali footer — the same "wrong org on the page" bug this method
     * exists to kill, just with a different name in it.
     *
     * Every step is blank-checked, including against an AppSetting row that
     * exists but holds '' (get() would return that '' because the key exists —
     * exactly how `:name` would render blank). The method therefore always
     * returns a non-empty string: no caller can emit an empty name or a literal
     * ":name".
     */
    public static function orgName(?string $locale = null): string
    {
        $locale = $locale ?: app()->getLocale();

        $stored = self::all();

        $keys = ["org.name_{$locale}", 'org.name_en'];

        foreach ($keys as $key) {
            $name = trim((string) $stored->get($key, ''));

            if ($name !== '') {
                return $name;
            }
        }

        $tenant = tenant();

        if ($tenant instanceof Tenant) {
            $name = trim((string) ($tenant->name ?? ''));

            if ($name !== '') {
                return $name;
            }
        }

        foreach ($keys as $key) {
            $name = trim((string) data_get(config('settings.defaults'), $key, ''));

            if ($name !== '') {
                return $name;
            }
        }

        return trans('common.the_organization', locale: $locale);
    }

    public static function supportedLocales(): array
    {
        // Registry drives supported locales ONLY when the dynamic_i18n flag is
        // ON. With the flag OFF, behaviour must equal today's file-only app
        // even after the languages table is seeded — otherwise seeding en/ne/ko
        // would silently expose 'ko' in locale validation/switchers with no
        // files or overlay behind it, breaking strict flag-OFF parity.
        if (self::dynamicI18nEnabled()) {
            $registry = self::registryLocales();
            if ($registry !== []) {
                return $registry;
            }
        }

        $locales = self::getArray('i18n.supported_locales', config('app.supported_locales', ['en', 'ne']));

        return array_values(array_unique(array_map('strtolower', $locales)));
    }

    /**
     * Active language codes from the registry, memoised for the current
     * request. Returns [] when the table is empty/missing so callers can fall
     * back to the legacy config-driven locale list.
     *
     * @return array<int, string>
     */
    private static function registryLocales(): array
    {
        $ttl = max(1, (int) config('settings.cache_ttl'));

        try {
            return Cache::remember('i18n.registry.active_locales', now()->addSeconds($ttl), function () {
                return Language::activeCodes();
            });
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * The `dynamic_i18n` feature flag. Config default (config/i18n.php) with a
     * per-tenant AppSetting override (`i18n.dynamic_enabled`). Default OFF ⇒
     * the DB translation overlay is inert and behaviour equals plain files.
     */
    public static function dynamicI18nEnabled(): bool
    {
        return (bool) self::getBool('i18n.dynamic_enabled', (bool) config('i18n.enabled', false));
    }

    public static function defaultLocale(): string
    {
        $default = self::get('i18n.default_locale', config('app.locale', 'en'));

        $default = strtolower((string) $default);

        return in_array($default, self::supportedLocales(), true) ? $default : 'en';
    }

    public static function defaultLocaleWeb(): string
    {
        $default = self::get('i18n.default_locale_web', self::get('i18n.default_locale', config('app.locale', 'en')));

        $default = strtolower((string) $default);

        return in_array($default, self::supportedLocales(), true) ? $default : 'en';
    }

    public static function defaultLocaleApp(): string
    {
        $default = self::get('i18n.default_locale_app', self::get('i18n.default_locale', config('app.locale', 'en')));

        $default = strtolower((string) $default);

        return in_array($default, self::supportedLocales(), true) ? $default : 'en';
    }

    public static function otpChannel(): string
    {
        $channel = strtolower((string) self::get('auth.otp_channel', 'email'));

        return in_array($channel, ['email', 'sms'], true) ? $channel : 'email';
    }

    /**
     * The active per-tenant login mode surfaced to the mobile app as a UI hint.
     * One of email_password|phone_password|phone_otp, defaulting to
     * 'phone_password' when unset or invalid. This NEVER constrains the backend
     * login endpoint (which accepts phone OR email regardless) — it only tells
     * the app which login form to render.
     */
    public static function loginMode(): string
    {
        $mode = strtolower((string) self::get('auth.login_mode', 'phone_password'));

        return in_array($mode, ['email_password', 'phone_password', 'phone_otp'], true)
            ? $mode
            : 'phone_password';
    }

    public static function isGuestBrowsingEnabled(): bool
    {
        return (bool) self::get('guest.allow_browsing', false);
    }

    public static function guestAccessFlags(): array
    {
        $features = [
            'news', 'notices', 'events', 'press_releases', 'board_members',
            'founding_members', 'media_gallery', 'downloads', 'fund_raiser',
            'members_directory', 'about', 'contact', 'terms', 'privacy', 'vision',
        ];

        $enabled = self::isGuestBrowsingEnabled();
        $result = [];

        foreach ($features as $feature) {
            $result[$feature] = $enabled && (bool) self::get("guest.access.{$feature}", true);
        }

        return $result;
    }

    /**
     * Whether the given module is enabled for the current tenant.
     *
     * Two gates compose:
     *
     *   A. INSTALL STATE (see moduleInstalledState()) — is the module
     *      installed at all? Order of authority: app_settings mirror →
     *      tenant_module pivot → config default_install. Not installed ⇒ off.
     *
     *   B. SECTOR GATE — sector membership is the access authority for
     *      SPECIALTY modules. A specialty module (config default_install=false)
     *      is enabled only when the tenant's current sector permits it
     *      (module_sector pivot, read via Tenant::sectorAllowsModule()).
     *      Removing a module from the sector hides it everywhere — sidebar,
     *      public nav/footer, and routes — without touching install data, so
     *      re-adding it to the sector instantly restores it.
     *
     * CORE-MODULE EXEMPTION: modules with default_install=true are foundational
     * (members, cms_pages, chats, app_slider, media_gallery, admin_mailbox,
     * admin_todos, admin_notes) and auto-installed everywhere; they are never
     * sector-gated, so an incomplete sector pivot can't hide them.
     *
     * CENTRAL/NO-TENANT CONTEXT: there is no sector to gate against, so only
     * the install state applies.
     */
    public static function isModuleEnabled(string $module): bool
    {
        if (! self::moduleInstalledState($module)) {
            return false;
        }

        // Tenant-exclusive modules: hard-lock to the allowlisted tenant slugs,
        // regardless of install state or sector. Applies in tenant context only;
        // central context (no tenant) treats an only_tenants module as disabled.
        // A matching tenant returns true immediately — the allowlist BYPASSES
        // the sector gate below entirely (see docs/superpowers/specs/2026-07-03-
        // ncda-business-directory-fork-design.md §2): only_tenants modules are
        // always seeded with default_sectors=[], so no module_sector pivot row
        // for them will ever exist, and falling through to the sector check
        // would permanently disable the module even for an allowlisted tenant.
        $only = config("modules.{$module}.only_tenants", []);
        if (is_array($only) && $only !== []) {
            $tenant = tenant();
            $slug = $tenant instanceof Tenant ? $tenant->slug : null;
            if ($slug === null || ! in_array($slug, $only, true)) {
                return false;
            }

            return true;
        }

        // Core modules (default_install=true) are exempt from the sector gate.
        if ((bool) config("modules.{$module}.default_install", false) === true) {
            return true;
        }

        // Per-tenant feature-gating primitive (sector_exempt).
        //
        // A specialty module (default_install=false) flagged sector_exempt=true
        // gates PURELY on the per-tenant install state (already confirmed true by
        // moduleInstalledState() above) — the SHARED sector gate is bypassed. This
        // is the reusable "turn a module on for ONE tenant only" mechanism:
        //   - It never auto-installs (default_install=false), so siblings that
        //     were never explicitly installed stay off everywhere (nav, public
        //     nav, routes) because moduleInstalledState() returns false for them.
        //   - A superadmin installs it for exactly the chosen tenant(s) via
        //     ModuleStateService::setInstalled(); no shared vertical (sector) can
        //     drag it into, or hide it from, an installed tenant.
        // Unlike only_tenants, no tenant slug is hard-coded in the manifest — the
        // install pivot alone decides, so new one-tenant features reuse this flag
        // without editing config for each tenant. availability_networks uses it.
        if ((bool) config("modules.{$module}.sector_exempt", false) === true) {
            return true;
        }

        // Specialty module: gate on the tenant's sector when in tenant context.
        // Central/superadmin context has no sector → install state is enough.
        $tenant = tenant();
        if ($tenant instanceof Tenant) {
            // No sector assigned (misconfigured/legacy tenant) → don't
            // sector-gate; fall back to install-state only, matching central
            // context, to avoid a total blackout of specialty modules for a
            // sector-less tenant.
            if ($tenant->sector === null) {
                return true;
            }

            return $tenant->sectorAllowsModule($module);
        }

        return true;
    }

    /**
     * Whether the given module is INSTALLED for the current tenant (ignoring
     * sector membership). This is the pre-2026-06-19 isModuleEnabled() logic,
     * extracted verbatim so the install signal is reused unchanged.
     *
     * Order of authority:
     *   1. `app_settings.modules.{key}` (fast cache mirror) — explicit bool wins.
     *   2. `tenant_module` pivot for the current tenant — used when the cache
     *      key is missing (mirror listener race, freshly provisioned tenants).
     *   3. `config('modules.{key}.default_install')` — final fallback. Default
     *      modules (cms_pages, members, chats, …) stay enabled for tenants
     *      whose mirror was never seeded *and* for central/superadmin
     *      contexts that have no tenant DB to read.
     *
     * Fail-closed: a module whose `default_install` is false and which has
     * neither an `app_settings` row nor a `tenant_module` row returns false.
     */
    private static function moduleInstalledState(string $module): bool
    {
        $key = "modules.{$module}";
        $settings = self::all();

        if ($settings->has($key)) {
            return (bool) $settings->get($key);
        }

        $tenant = tenant();
        if ($tenant instanceof Tenant) {
            $row = TenantModule::query()
                ->where('tenant_id', $tenant->id)
                ->where('module_key', $module)
                ->first(['is_installed']);

            if ($row !== null) {
                return (bool) $row->is_installed;
            }
        }

        return (bool) config("modules.{$module}.default_install", false);
    }

    public static function membershipHasTypes(): bool
    {
        return (bool) self::getBool('membership.has_types', true);
    }

    public static function membershipRequiresPayment(): bool
    {
        return (bool) self::getBool('membership.requires_payment', true);
    }

    public static function membershipRequiresApproval(): bool
    {
        return (bool) self::getBool('membership.requires_approval', true);
    }

    public static function membershipGracePeriodDays(): int
    {
        return (int) (self::getInt('membership.grace_period_days', 7) ?? 7);
    }

    /**
     * The active renewal-date anchor policy (see config/settings.php renewal
     * block + App\Support\Calendar\RenewalAnchor). Defaults to 'rolling'.
     */
    public static function renewalAnchorPolicy(): string
    {
        return (string) self::get('renewal.anchor_policy', 'rolling');
    }

    /** Recurring AD anchor month (1-12) for the fixed_date policy, else null. */
    public static function renewalAnchorMonth(): ?int
    {
        $value = self::get('renewal.anchor_month');

        return is_null($value) || $value === '' ? null : (int) $value;
    }

    /** Recurring AD anchor day (1-31) for the fixed_date policy, else null. */
    public static function renewalAnchorDay(): ?int
    {
        $value = self::get('renewal.anchor_day');

        return is_null($value) || $value === '' ? null : (int) $value;
    }

    public static function membershipPaymentMethods(): array
    {
        $methods = self::getArray('membership.payment_methods', ['manual_slip']);

        return array_values(array_filter(array_map('strval', $methods), fn ($m) => $m !== ''));
    }

    public static function defaultMembershipTypeId(): ?int
    {
        $value = self::get('membership.default_type_id');

        return is_null($value) || $value === '' ? null : (int) $value;
    }

    public static function enabledModules(): array
    {
        // Each module's enablement is the composed install ∧ sector decision
        // from isModuleEnabled(). No install-only override is applied: an
        // installed-but-out-of-sector specialty module must NOT be advertised
        // as enabled, or it would resurface in nav/meta while its routes are
        // (correctly) gated. Sector lookups are cheap — Sector::allowedModuleKeys()
        // is memoized per Tenant/Sector instance, so this loop is not an N+1.
        $result = [];
        foreach (array_keys(config('modules', [])) as $module) {
            $result[$module] = self::isModuleEnabled($module);
        }

        return $result;
    }

    public static function flushCache(): void
    {
        Cache::forget(self::cacheKey());
        Cache::forget('i18n.registry.active_locales');
    }
}
