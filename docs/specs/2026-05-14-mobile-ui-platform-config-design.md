# Spec — Mobile UI Platform Config (Superadmin → App)

**Date:** 2026-05-14
**Author:** auto
**Companion mobile findings:** `clients_apps/ncda/docs/findings/findings-2026-05-14-renewal-card-variants.md`

## Goal

Let the superadmin pick a **per-tenant mobile-UI variant** (today: which renewal-card design the home page shows; tomorrow: more switches) and deliver that choice to white-label apps (NCDA, NAMF, future) via a **public, no-auth, central-domain API** that the apps fetch non-blockingly on boot and cache locally.

The 7 renewal-card variants and the mobile layer are described in the mobile findings file; this spec covers the web side: storage, admin UI, public endpoint, seeder.

## Non-goals

- Tenant-admin-controlled UI choice (tenant admins cannot change variants — superadmin only).
- Live Flutter previews inside the superadmin UI (we ship static SVG thumbnails).
- Per-user variant overrides.
- Auth on the public config endpoint (it's read-only UI config; the tenant slug is already in the subdomain).

## Architecture summary

```
┌────────────────────────┐   superadmin chooses variant     ┌──────────────────────────┐
│  Superadmin web panel  │  ──────────────────────────────► │ central `tenants` table  │
│  (TenantDetail UI tab) │      writes platform_settings    │  platform_settings JSON  │
└────────────────────────┘                                  └────────────┬─────────────┘
                                                                         │
                                                                         ▼
                                                          ┌─────────────────────────────┐
                                                          │ GET /api/platform/v1/       │
                                                          │   tenant-config/{slug}      │
                                                          │ (public, central host)      │
                                                          └─────────────┬───────────────┘
                                                                        │
                                                                        ▼
                                                          ┌────────────────────────────┐
                                                          │  Flutter PlatformConfig    │
                                                          │  Cubit — cached + fetch    │
                                                          │  non-blocking on boot      │
                                                          └────────────────────────────┘
```

## Storage

### Migration

```
database/migrations/2026_05_14_120000_add_platform_settings_to_tenants_table.php
```

```php
Schema::table('tenants', function (Blueprint $table) {
    // Superadmin-owned platform config bucket. Distinct from `settings`
    // (which is the tenant-admin-owned bucket) so changes from each
    // side never collide.
    $table->json('platform_settings')->nullable()->after('settings');
});
```

Rollback: drop column.

### Why a separate column

The existing `settings` JSON on `tenants` is owned by the tenant admin (org name, contact, etc.) and is mutated from tenant-side flows. `platform_settings` is owned by superadmin only — never written from tenant subdomain code. Keeping them apart prevents accidental clobber and lets us add per-column auditing later.

### Shape of `platform_settings`

```json
{
  "schema_version": 1,
  "ui": {
    "renewal_card_variant": "status_stripe"
  }
}
```

- `schema_version` (int) — bumped only when the shape changes incompatibly.
- `ui.renewal_card_variant` (enum string, default `status_stripe`).
- `null` column / missing keys → server-side defaults apply (validated in one place: `Tenant::resolvePlatformUiConfig()` accessor).

## Model

### `app/Models/Tenant.php` (central) — additions

```php
protected $casts = [
    // …existing casts…
    'platform_settings' => 'array',
];

public const RENEWAL_CARD_VARIANTS = [
    'status_stripe',   // C — default
    'progress_bar',    // A
    'stat_tiles',      // B
    'timeline_strip',  // D
    'premium_dark',    // E
    'compact_inline',  // F
    'document_style',  // G
];

public function getRenewalCardVariantAttribute(): string
{
    $value = data_get($this->platform_settings, 'ui.renewal_card_variant');
    return in_array($value, self::RENEWAL_CARD_VARIANTS, true)
        ? $value
        : 'status_stripe';
}

public function resolvePlatformUiConfig(): array
{
    return [
        'schema_version' => 1,
        'ui' => [
            'renewal_card_variant' => $this->renewal_card_variant,
        ],
    ];
}
```

The accessor is the single place that produces the wire shape — controller and admin UI both call it.

## Public API

### Route

`web/routes/api.php` (central API context — not tenant):

```php
Route::prefix('platform/v1')->group(function () {
    Route::get('tenant-config/{slug}', \App\Http\Controllers\Platform\TenantConfigController::class)
        ->name('api.platform.v1.tenant-config');
});
```

### Controller

`app/Http/Controllers/Platform/TenantConfigController.php` (new namespace).

```php
public function __invoke(string $slug)
{
    $tenant = Tenant::query()->where('slug', $slug)->first();
    if (!$tenant) {
        return ApiResponse::error(
            code: 'TENANT_NOT_FOUND',
            message: 'Unknown tenant slug.',
            status: 404,
        );
    }

    return ApiResponse::success([
        'tenant_slug'    => $tenant->slug,
        'schema_version' => 1,
        'ui'             => $tenant->resolvePlatformUiConfig()['ui'],
    ])->header('Cache-Control', 'public, s-maxage=300, max-age=60');
}
```

### Envelope shape (matches existing `ApiResponse` helper)

Success:
```json
{
  "data": {
    "tenant_slug": "ncda",
    "schema_version": 1,
    "ui": { "renewal_card_variant": "status_stripe" }
  },
  "meta": { "request_id": "01J…" },
  "error": null
}
```

Failure:
```json
{
  "data": null,
  "meta": { "request_id": "01J…" },
  "error": { "code": "TENANT_NOT_FOUND", "message": "Unknown tenant slug." }
}
```

### ApiEndpointDescriptionsSeeder

Per the `feedback_api_tester_sync` memory rule, this commit also updates `database/seeders/ApiEndpointDescriptionsSeeder.php` to add the new route with request/response fixtures.

## Admin UI

### Tab in `TenantDetail` Livewire component

`app/Livewire/Superadmin/Tenants/TenantDetail.php` already manages `$activeTab` + `switchTab()`. Add a new tab `mobile-ui` to the tab list.

State on the component:

```php
public string $renewalCardVariant = 'status_stripe';

public function mountMobileUi(): void
{
    $this->renewalCardVariant = $this->tenant->renewal_card_variant;
}

public function saveMobileUi(): void
{
    $this->validate([
        'renewalCardVariant' => ['required', Rule::in(Tenant::RENEWAL_CARD_VARIANTS)],
    ]);

    $settings = $this->tenant->platform_settings ?? [];
    data_set($settings, 'schema_version', 1);
    data_set($settings, 'ui.renewal_card_variant', $this->renewalCardVariant);
    $this->tenant->forceFill(['platform_settings' => $settings])->save();

    $this->dispatch('notify', message: 'Mobile UI variant saved.');
}
```

### View

`resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` — add the tab trigger (next to existing tabs) and the panel:

```blade
{{-- Tab trigger --}}
@if ($activeTab === 'mobile-ui')
  ...
@endif

{{-- Panel: 7 radio cards in a 4-then-3 grid; each card contains an inline
     SVG preview + name + one-liner description. Save button below. --}}
```

The SVG previews live in `resources/views/livewire/superadmin/tenants/_mobile_ui_previews.blade.php` as 7 inline `<svg>` snippets (no external assets, no JS). Each is ~160×100 px, abstract — meant to suggest the variant shape, not pixel-render the real Flutter widget. Examples:

- `status_stripe`: a thin vertical bar on the left of a rounded rectangle with three horizontal text-bar mocks
- `progress_bar`: a big "127" mock plus a thin horizontal bar
- `stat_tiles`: three side-by-side rectangles
- `timeline_strip`: a horizontal line with three square markers and one filled square
- `premium_dark`: a black rectangle with thin gold underline + serif word mark
- `compact_inline`: a tall thin rectangle (single-row banner) with an arrow
- `document_style`: cream rectangle with a hexagonal stamp in a corner

### Design tokens

All Blade markup uses the project's existing tenant-admin design tokens (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:` variants) per the `feedback_tenant_admin_design_tokens` memory rule. Matches the rest of the superadmin panel.

## Cache + invalidation

- Response carries `Cache-Control: public, s-maxage=300, max-age=60`.
- A variant change made in superadmin can take up to 5 min to reach apps that have a recent cached fetch. Acceptable for a UI choice; no in-app force-refresh required.
- If we need instant propagation later, we can append a content hash query param (`?v=…`) on the app side and bust caches on save. **Out of scope for v1.**

## Security

- Endpoint is read-only and exposes only UI-variant choices and tenant slug.
- Tenant slug is already public (it's in the subdomain), so this endpoint leaks no new info.
- Subject to the project's existing API rate-limit configuration (whichever throttle the central `routes/api.php` group already applies).
- No write API — superadmin web is the only mutation path.

## Tests

Web (PHPUnit):

- `TenantPlatformSettingsTest` — accessor returns `'status_stripe'` for `null`, for unknown values, for legit values.
- `TenantConfigControllerTest` — known slug → 200 envelope with `ui.renewal_card_variant`; unknown slug → 404 envelope with `TENANT_NOT_FOUND`; cache header asserted.
- `TenantDetailMobileUiTabTest` (Livewire) — submitting an invalid variant key fails validation; submitting a valid key persists `platform_settings.ui.renewal_card_variant` and dispatches the notify event.
- `ApiEndpointDescriptionsSeederTest` (or smoke check) — seeder run is idempotent and the new route is registered.

Mobile-side tests are listed in the mobile findings doc.

## Commit strategy (web side only)

Branch: `feature/renewal-card-variants-and-you-port` (shared with mobile changes). Each commit stages explicit paths and is verified with `git show --stat HEAD`:

1. `feat(web): add platform_settings to tenants + tenant-config API` — migration, model accessor + cast + constant, controller, route, seeder entry.
2. `feat(web): Mobile UI tab in superadmin TenantDetail` — Livewire methods, Blade panel, SVG previews partial.

Tests live in the same commits as their code (web style for this repo).

## Rollback

- Revert in order: drop migration → revert controller + route → revert Livewire tab → revert seeder.
- The mobile app's hardcoded `status_stripe` default means the app keeps working even if the endpoint returns 404 indefinitely.

## Out of scope (recap)

- Per-user variant overrides
- Live Flutter previews in admin
- A/B testing infrastructure
- Versioned envelope evolution beyond `schema_version` field reserve
- Push-style invalidation of mobile cache (currently TTL-only)
