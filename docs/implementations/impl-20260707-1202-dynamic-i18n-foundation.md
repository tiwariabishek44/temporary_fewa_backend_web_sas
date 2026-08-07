# Implementation — 2026-07-07 12:02 — Dynamic i18n / Terminology Foundation (P1)

Foundation for the DB-backed i18n / terminology system (Layer A). Everything ships
behind the `dynamic_i18n` feature flag, **default OFF** — with the flag off,
`__()` / `trans()` behave byte-for-byte as they do today (pure file translations,
zero translation-table reads). No admin UI, tenant UI, content-JSON, forms, or app
API — those are later phases.

## Storage decision: tenant overrides live in the TENANT DB (central holds master + registry)

Under stancl/tenancy **database-per-tenant**, tenant overrides belong in each
tenant's own database, not in a central table keyed by `tenant_id`:

- **Isolation / lifecycle for free** — a tenant's overrides inherit tenant backup,
  export, and deletion; nuking a tenant DB nukes its overrides. No cross-tenant
  `tenant_id` filter to get wrong.
- **No central contention** — every tenant page-render reading its overrides would
  otherwise hammer one central table.
- **Natural connection routing** — inside a tenant context the default connection is
  already the tenant DB, so `TenantTranslation` needs no scoping.

Therefore:

| Data | Location | Model | Connection |
|------|----------|-------|------------|
| Language registry | central `languages` | `App\Models\Language` | `central` |
| Master overrides (`scope='master'`) | central `translations` | `App\Models\Translation` | `central` |
| Tenant overrides (`scope='tenant'`) | tenant `translations` (each tenant DB) | `App\Models\TenantTranslation` | default (tenant) |

The `scope` enum + nullable `tenant_id` columns are kept on **both** tables for
schema symmetry (one overlay compiler consumes both) and to leave room for a
central-side tenant row later; in the chosen architecture the central table only
ever stores `scope='master'` and the tenant table only `scope='tenant'`.

## Fallback chain (flag ON)

Realised by a per-locale DB overlay in a custom loader **plus** Laravel's native
`fallback_locale`:

```
tenant(locale) → master(locale) → file(locale)
              → tenant(default) → master(default) → file(default)
              → key string
```

- The custom loader merges, for one (locale, group): `file` ⊕ `master` ⊕ `tenant`
  (tenant wins). That covers `tenant(locale) → master(locale) → file(locale)`.
- When the key is absent in the requested locale, Laravel's Translator retries the
  `fallback_locale` (`en`), which runs the same overlay for the default locale.
- Still absent → Laravel returns the key string.

This makes **flag-OFF parity trivially correct**: with no overlay applied the loader
returns the file loader's output unchanged, and Laravel's fallback is the same code
path it always was.

## Feature flag: `dynamic_i18n`

- Config default: `config/i18n.php` → `enabled` (env `DYNAMIC_I18N_ENABLED`, default
  `false`).
- Per-tenant override: `AppSetting` key `i18n.dynamic_enabled` (mirrors the existing
  settings pattern).
- Resolver: `App\Support\Settings\Settings::dynamicI18nEnabled()` =
  `getBool('i18n.dynamic_enabled', config('i18n.enabled', false))`.
- The `OverlayTranslationLoader` is always installed but **inert** unless this returns
  true. When OFF it is a pure pass-through; the only DB touch is the flag read itself
  (one cached `app_settings` query per request — **not** a translations read).

## Resolver public API

`App\Support\I18n\TranslationOverlay` (static):

| Method | Purpose |
|--------|---------|
| `enabled(): bool` | Feature-flag gate (delegates to `Settings::dynamicI18nEnabled()`). |
| `overlayFor(string $locale, string $group): array<string,string>` | Compiled master⊕tenant override map for a (locale, group). Cached per `(scope, locale, group, version)`. Returns `[]` on any failure so the loader falls back to files. |
| `scopeKey(): string` | Cache scope — `tenant:{id}` in tenant context, else `central`. |
| `version(): int` | Current global cache-busting counter. |
| `bumpVersion(): int` / `flush(): void` | Invalidate every compiled overlay at once (P2 save flow / tests). |
| `set(locale, group, key, value, tenant=false): void` | Convenience writer (seeders/tinker/tests); bumps version. |

`App\Support\I18n\OverlayTranslationLoader implements Illuminate\Contracts\Translation\Loader`
— decorates the framework loader; overlays only the application (default/`*`)
namespace; expands flat dot-keys into nested arrays and `array_replace_recursive`s
them over the file lines.

`App\Providers\I18nServiceProvider` — `register()` wraps `translation.loader` via
`$this->app->extend(...)` before the `translator` singleton is first resolved.

## Files added

- `config/i18n.php`
- `database/migrations/2026_07_07_100000_create_languages_table.php` (central)
- `database/migrations/2026_07_07_100010_create_translations_table.php` (central, master)
- `database/migrations/tenant/2026_07_07_100010_create_translations_table.php` (tenant, overrides)
- `app/Models/Language.php`
- `app/Models/Translation.php`
- `app/Models/TenantTranslation.php`
- `app/Support/I18n/TranslationOverlay.php`
- `app/Support/I18n/OverlayTranslationLoader.php`
- `app/Providers/I18nServiceProvider.php`
- `database/seeders/LanguageSeeder.php`
- `tests/Feature/I18n/LanguageRegistryTest.php`
- `tests/Feature/I18n/TranslationOverlayTest.php`
- `tests/Feature/I18n/RequiresIsolatedI18nDatabase.php` (test-DB isolation guard)
- `docs/implementations/impl-20260707-1202-dynamic-i18n-foundation.md`

## Files changed

- `bootstrap/providers.php` — register `I18nServiceProvider`.
- `app/Support/Settings/Settings.php` — `dynamicI18nEnabled()`; `supportedLocales()`
  reads the `languages` registry (active codes) **only when the flag is ON**,
  falling back to the legacy AppSetting/config list otherwise (flag OFF, or registry
  empty/unseeded/unreachable); `flushCache()` also forgets the registry cache.
- `config/cache.php` — adds the central-pinned `i18n` cache store (P1-1).
- `database/seeders/CentralDatabaseSeeder.php` — calls `LanguageSeeder`.

`phpunit.xml` is **unchanged from origin/main** (test-DB isolation is done via an
env prefix + a guard trait, not by editing the tracked config).

## Migrations / schema

`languages` (central): `id, code(unique,10), name, native_name, is_active,
is_default, sort, timestamps`; index `(is_active, sort)`. "Exactly one default" is
enforced by the model/seeder, not a DB constraint.

`translations` (central master **and** tenant, identical shape): `id,
scope enum('master','tenant'), tenant_id (nullable), locale(10), group(100), key,
value(text,nullable), version(uint,default 1), timestamps`; unique
`(scope, locale, group, key)`; index `(locale, group)` for the hot per-group load.

## Registry seed

5 slots: `en` (default, active), `ne` (active), `ko` (active), `res1`/`res2`
(reserved, inactive placeholders — superadmin repurposes in P2, no ALTER needed).
Seeder is idempotent (`updateOrCreate` on `code`) and re-asserts exactly one default.

## Reproduce

```bash
# Foundation DB (central) — clean migrate + seed the 5 languages
php artisan migrate --force
php artisan db:seed --class=LanguageSeeder --force          # or CentralDatabaseSeeder

# Isolated test DBs (one-time)
mysql -u database_user -p'Suxen++' -h 127.0.0.1 \
  -e "CREATE DATABASE IF NOT EXISTS fewaoms_test_i18n; \
      CREATE DATABASE IF NOT EXISTS fewaoms_test_i18n_tenant;"

# Tests — the tracked phpunit.xml is intentionally left at origin (points at the
# shared lak_100/lak_101), so redirect to the isolated DBs with an env PREFIX
# (set before phpunit runs → wins over phpunit <env>, and leaves .env intact).
DB_DATABASE=fewaoms_test_i18n_tenant DB_CENTRAL_DATABASE=fewaoms_test_i18n \
  php artisan test tests/Feature/I18n/
```

A `tests/Feature/I18n/RequiresIsolatedI18nDatabase` guard aborts the suite BEFORE
migrate:fresh if the DBs aren't the isolated ones, so a stray `php artisan test`
can never wipe shared data.

## Test report

`php artisan test tests/Feature/I18n/` (env-prefixed) → **12 passed, 23 assertions, exit 0.**

- Registry: 5-slot seed, exactly-one-default, `activeCodes()` order/filtering,
  `supportedLocales()` reads registry **only when the flag is ON**, ignores a
  seeded registry when the flag is OFF (parity), and falls back to config when empty.
- Overlay: flag-OFF returns file value **and reads zero `translations` rows**
  (asserted via `DB::listen`); flag-ON master overrides file; tenant overrides
  master; missing locale falls back to default; missing key falls back to file then
  key string; **version counter bumped in central context is visible in tenant
  context** (shared central-pinned store).

Regression spot-check (env-prefixed): `tests/Unit/Support/Settings` +
`tests/Feature/Web/RemovalToggleTest` → exit 0.

`vendor/bin/pint` on all touched files → **passed**.

Note: PHPUnit tags every test "deprecated" due to a pre-existing PHP 8.5 notice
(`PDO::MYSQL_ATTR_SSL_CA` in `config/database.php`) — unrelated to this work; exit
code is 0 (all green). The same notice appears on `php artisan migrate`.

## Adversarial-review fixes (SHIP-WITH-FIXES → applied)

- **P1-1 — version counter now truly global.** The counter + compiled overlays
  used the default cache store, which `DatabaseTenancyBootstrapper` swaps per
  tenant, so a central master bump never invalidated tenant overlays. Added a
  central-pinned cache store `i18n` (config/cache.php, `connection => central`);
  `TranslationOverlay` reads/writes version and overlays via
  `Cache::store(config('i18n.cache_store'))`. Test:
  `test_version_counter_is_shared_across_scopes` bumps in central context and
  asserts a tenant-context `version()` sees it.
- **P1-2 — `supportedLocales()` gated by the flag.** Registry codes are used only
  when `dynamicI18nEnabled()`; flag OFF returns the config list even after seeding
  en/ne/ko, so seeding no longer leaks `ko`. Tests cover both flag states.
- **P1-3 — `phpunit.xml` back to origin.** Reverted (confirmed byte-identical to
  origin/main). Isolation is via an env prefix (proven to override phpunit `<env>`;
  `.env.testing` does NOT — it's ignored for those keys AND would shadow `.env`,
  dropping APP_KEY and breaking the broader suite, so it is deliberately not used).
  A DB guard trait enforces isolation.
- **P2a — `fallback_locale` from the registry default.** `I18nServiceProvider::boot()`
  steers `app.fallback_locale` to `Language::defaultCode()` when the flag is ON
  (flag OFF untouched → parity), so the master(default) fallback follows the
  superadmin-chosen default once P2 lets it change.
- **P2b — explicit utf8mb4 collation** on `languages.native_name` and both
  `translations.value` columns (verified `utf8mb4_unicode_ci` in the DB). Unique
  `(scope, locale, group, key)` + `(locale, group)` index present; `down()` reversible
  (rolled back + re-migrated clean).
- **P2c (deferred, comment only)** — a `TODO(P3 / JSON layer)` in the loader flags
  the `Arr::set` dot-key nesting and scalar/array `array_replace_recursive` collision
  that only matter once JSON-group (`group='*'`) natural-language keys are overridden.

## Flag behaviour summary

- **OFF (default):** loader is a pure file pass-through; identical output; zero
  translations-table reads. The only DB touch is the cached flag read.
- **ON:** DB overlays files with the full fallback chain; compiled overlay cached
  per `(scope, locale, group, version)`; `TranslationOverlay::bumpVersion()` busts it.

## Follow-ups (out of scope for P1)

- P2 owns the write path (superadmin master editor, tenant override UI, import
  command) and should call `TranslationOverlay::bumpVersion()` on save.
- Cache-busting version is currently one global counter (coarse but correct). P2 can
  refine to per-tenant / per-locale granularity.
- Do NOT flip the flag on globally until parity is verified in the testbed (P6).
