# Renewal Card Variants + NAMF You-Page Port — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship 7 home-page renewal-card UI variants (default `status_stripe`) selectable per tenant from the superadmin panel via a public central-domain API, and backport NAMF's evolved You-page (real-data wiring + gallery download) into NCDA.

**Architecture:** A new public read-only API at `https://fewaoms.com/api/platform/v1/tenant-config/{slug}` returns a per-tenant JSON UI config stored in a new `tenants.platform_settings` JSON column. White-label Flutter apps fetch this on boot non-blockingly via a new `PlatformConfigCubit` that emits a cached value synchronously then refreshes in the background; the home page reads the chosen variant from the cubit and renders one of 7 widget implementations through a single dispatcher. NCDA You-page is rewritten to mirror NAMF's `YouOverviewCubit` + real-data flow with a Download-to-Gallery action.

**Tech Stack:** Laravel 12, Livewire 3, MySQL (web central); Flutter, flutter_bloc, dio, equatable, shared_preferences, gal, golden_toolkit (mobile).

**Companion docs:**
- Mobile findings: `clients_apps/ncda/docs/findings/findings-2026-05-14-renewal-card-variants.md`
- Web spec: `web/docs/specs/2026-05-14-mobile-ui-platform-config-design.md`

**Branch:** `feature/renewal-card-variants-and-you-port` (single branch — web + mobile changes co-located, committed in deploy-order).

**Commit-hygiene rule (per user standing instruction):** Every `git add` lists explicit paths. Never `git add -A` / `git add .`. Verify each commit with `git show --stat HEAD` before moving on.

---

## Section A — Web (central + superadmin)

The mobile work depends on the central API existing. Web ships first.

### Task A1: `platform_settings` column + Tenant model accessor

**Files:**
- Create: `web/database/migrations/2026_05_14_120000_add_platform_settings_to_tenants_table.php`
- Modify: `web/app/Models/Tenant.php`
- Create test: `web/tests/Unit/Models/TenantPlatformSettingsTest.php`

- [ ] **Step 1: Write the failing unit test**

Path: `web/tests/Unit/Models/TenantPlatformSettingsTest.php`

```php
<?php

namespace Tests\Unit\Models;

use App\Models\Tenant;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class TenantPlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_returns_default_variant_when_platform_settings_is_null(): void
    {
        $tenant = Tenant::factory()->create(['platform_settings' => null]);

        $this->assertSame('status_stripe', $tenant->renewal_card_variant);
    }

    /** @test */
    public function it_returns_default_variant_for_unknown_value(): void
    {
        $tenant = Tenant::factory()->create([
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'bogus_value']],
        ]);

        $this->assertSame('status_stripe', $tenant->renewal_card_variant);
    }

    /** @test */
    public function it_returns_stored_variant_when_valid(): void
    {
        $tenant = Tenant::factory()->create([
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'progress_bar']],
        ]);

        $this->assertSame('progress_bar', $tenant->renewal_card_variant);
    }

    /** @test */
    public function it_exposes_all_seven_variants_in_constant(): void
    {
        $expected = [
            'status_stripe',
            'progress_bar',
            'stat_tiles',
            'timeline_strip',
            'premium_dark',
            'compact_inline',
            'document_style',
        ];

        $this->assertSame($expected, Tenant::RENEWAL_CARD_VARIANTS);
    }

    /** @test */
    public function resolve_platform_ui_config_returns_wire_shape(): void
    {
        $tenant = Tenant::factory()->create([
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'stat_tiles']],
        ]);

        $this->assertSame(
            [
                'schema_version' => 1,
                'ui' => ['renewal_card_variant' => 'stat_tiles'],
            ],
            $tenant->resolvePlatformUiConfig(),
        );
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `cd web && php artisan test --filter=TenantPlatformSettingsTest`
Expected: FAIL — `Unknown column 'platform_settings'` (migration not yet run) and `RENEWAL_CARD_VARIANTS` not defined.

- [ ] **Step 3: Create the migration**

Path: `web/database/migrations/2026_05_14_120000_add_platform_settings_to_tenants_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            // Superadmin-owned platform config bucket. Distinct from
            // `settings` (tenant-admin-owned) to avoid colliding writes.
            $table->json('platform_settings')->nullable()->after('settings');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('platform_settings');
        });
    }
};
```

- [ ] **Step 4: Modify the Tenant model**

In `web/app/Models/Tenant.php`:

1. Add `'platform_settings' => 'array'` to the `$casts` array (find the existing `$casts` block — should already cast `settings`, `enabled_modules`, etc.).

2. Add the constant and accessors anywhere in the class body:

```php
public const RENEWAL_CARD_VARIANTS = [
    'status_stripe',   // C — default
    'progress_bar',    // A
    'stat_tiles',      // B
    'timeline_strip',  // D
    'premium_dark',    // E
    'compact_inline',  // F
    'document_style',  // G
];

public const DEFAULT_RENEWAL_CARD_VARIANT = 'status_stripe';

public function getRenewalCardVariantAttribute(): string
{
    $value = data_get($this->platform_settings, 'ui.renewal_card_variant');
    return in_array($value, self::RENEWAL_CARD_VARIANTS, true)
        ? $value
        : self::DEFAULT_RENEWAL_CARD_VARIANT;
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

- [ ] **Step 5: Run migrations + test**

Run:
```
cd web && php artisan migrate
php artisan test --filter=TenantPlatformSettingsTest
```
Expected: PASS — all 5 assertions green.

- [ ] **Step 6: Commit (explicit paths only)**

```bash
git add web/database/migrations/2026_05_14_120000_add_platform_settings_to_tenants_table.php \
        web/app/Models/Tenant.php \
        web/tests/Unit/Models/TenantPlatformSettingsTest.php
git commit -m "feat(web): add platform_settings column + renewal_card_variant accessor on Tenant"
git show --stat HEAD
```
Expected: 3 files changed.

---

### Task A2: Public `tenant-config` API endpoint

**Files:**
- Create: `web/app/Http/Controllers/Api/Platform/V1/TenantConfigController.php`
- Modify: `web/routes/api.php`
- Create test: `web/tests/Feature/Api/Platform/V1/TenantConfigControllerTest.php`

- [ ] **Step 1: Write the failing feature test**

Path: `web/tests/Feature/Api/Platform/V1/TenantConfigControllerTest.php`

```php
<?php

namespace Tests\Feature\Api\Platform\V1;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantConfigControllerTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_returns_success_envelope_with_variant(): void
    {
        Tenant::factory()->create([
            'slug' => 'ncda',
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'progress_bar']],
        ]);

        $response = $this->getJson('/api/platform/v1/tenant-config/ncda');

        $response->assertOk()
            ->assertJson([
                'data' => [
                    'tenant_slug' => 'ncda',
                    'schema_version' => 1,
                    'ui' => ['renewal_card_variant' => 'progress_bar'],
                ],
                'error' => null,
            ]);
    }

    /** @test */
    public function it_returns_default_variant_when_unset(): void
    {
        Tenant::factory()->create(['slug' => 'fresh', 'platform_settings' => null]);

        $response = $this->getJson('/api/platform/v1/tenant-config/fresh');

        $response->assertOk()
            ->assertJsonPath('data.ui.renewal_card_variant', 'status_stripe');
    }

    /** @test */
    public function it_returns_404_envelope_for_unknown_slug(): void
    {
        $response = $this->getJson('/api/platform/v1/tenant-config/does-not-exist');

        $response->assertNotFound()
            ->assertJson([
                'data' => null,
                'error' => [
                    'code' => 'TENANT_NOT_FOUND',
                    'message' => 'Unknown tenant slug.',
                ],
            ]);
    }

    /** @test */
    public function it_sets_public_cache_headers(): void
    {
        Tenant::factory()->create(['slug' => 'cached']);

        $response = $this->getJson('/api/platform/v1/tenant-config/cached');

        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('s-maxage=300', $cacheControl);
        $this->assertStringContainsString('max-age=60', $cacheControl);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `cd web && php artisan test --filter=TenantConfigControllerTest`
Expected: FAIL — `404 Route not defined`.

- [ ] **Step 3: Create the controller**

Path: `web/app/Http/Controllers/Api/Platform/V1/TenantConfigController.php`

```php
<?php

namespace App\Http\Controllers\Api\Platform\V1;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class TenantConfigController extends Controller
{
    public function __invoke(string $slug): JsonResponse
    {
        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null) {
            return ApiResponse::error(
                code: 'TENANT_NOT_FOUND',
                message: 'Unknown tenant slug.',
                status: 404,
            );
        }

        $ui = $tenant->resolvePlatformUiConfig();

        return ApiResponse::success(
            data: [
                'tenant_slug' => $tenant->slug,
                'schema_version' => $ui['schema_version'],
                'ui' => $ui['ui'],
            ],
            headers: [
                'Cache-Control' => 'public, s-maxage=300, max-age=60',
            ],
        );
    }
}
```

- [ ] **Step 4: Register the route**

In `web/routes/api.php`, **after** the existing `Route::prefix('v1')` group, append:

```php
Route::prefix('platform/v1')->group(function () {
    Route::get('tenant-config/{slug}', \App\Http\Controllers\Api\Platform\V1\TenantConfigController::class)
        ->name('api.platform.v1.tenant-config');
});
```

- [ ] **Step 5: Run test to verify it passes**

Run: `cd web && php artisan test --filter=TenantConfigControllerTest`
Expected: PASS — 4 assertions green.

- [ ] **Step 6: Smoke-test from the CLI**

Run:
```
cd web && php artisan route:list --name=api.platform --columns=Method,URI,Name
```
Expected: one row showing `GET api/platform/v1/tenant-config/{slug}`.

- [ ] **Step 7: Commit**

```bash
git add web/app/Http/Controllers/Api/Platform/V1/TenantConfigController.php \
        web/routes/api.php \
        web/tests/Feature/Api/Platform/V1/TenantConfigControllerTest.php
git commit -m "feat(web): public GET /api/platform/v1/tenant-config/{slug} endpoint"
git show --stat HEAD
```
Expected: 3 files changed.

---

### Task A3: ApiEndpointDescriptionsSeeder update

**Files:**
- Modify: `web/database/seeders/ApiEndpointDescriptionsSeeder.php`

Per the `feedback_api_tester_sync` memory rule, every `/api/*` add/change must update this seeder in the same commit. This is a separate task only because it ships in a follow-up commit (the seeder file alone) to keep blame clean — combine into A2 if preferred.

- [ ] **Step 1: Read the seeder and locate one existing entry**

Run: `head -80 web/database/seeders/ApiEndpointDescriptionsSeeder.php`

Identify the data array (likely `$endpoints` or built inline inside `run()`). Pick one existing entry as the reference shape — copy its exact field names (`method`, `path`, `description`, plus whatever else is present like `request_example` / `response_example` / `tags`).

- [ ] **Step 2: Append the new entry matching that exact shape**

Add a new entry to the array. Use the field names from the existing entries (do not invent new ones); fill values as follows:

| Field (existing-shape) | Value |
|---|---|
| `method` | `'GET'` |
| `path` | `'/api/platform/v1/tenant-config/{slug}'` |
| `description` | `'Public, no-auth: returns the per-tenant mobile-UI platform config used by white-label apps to pick the home renewal-card variant. Hosted on the central domain.'` |
| `request_example` (if present) | `'GET https://fewaoms.com/api/platform/v1/tenant-config/ncda'` |
| `response_example` (if present) | the JSON string of `{ "data": { "tenant_slug": "ncda", "schema_version": 1, "ui": { "renewal_card_variant": "status_stripe" } }, "meta": { "request_id": "01J..." }, "error": null }` |
| `tags` / `group` (if present) | `'platform'` |

If the seeder uses a different idiom (e.g. a YAML manifest under `database/seeders/data/`), match that idiom — the principle is "follow the existing shape exactly."

- [ ] **Step 3: Re-run the seeder and verify idempotency**

Run: `cd web && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`
Expected: completes without error. Re-run; expected: still no error (idempotent).

- [ ] **Step 4: Commit**

```bash
git add web/database/seeders/ApiEndpointDescriptionsSeeder.php
git commit -m "feat(web): register platform tenant-config endpoint in API tester seeder"
git show --stat HEAD
```
Expected: 1 file changed.

---

### Task A4: Superadmin Mobile UI tab in TenantDetail

**Files:**
- Modify: `web/app/Livewire/Superadmin/Tenants/TenantDetail.php`
- Modify: `web/resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`
- Create: `web/resources/views/livewire/superadmin/tenants/_mobile_ui_previews.blade.php`
- Create test: `web/tests/Feature/Livewire/Superadmin/Tenants/TenantDetailMobileUiTabTest.php`

- [ ] **Step 1: Write the failing Livewire test**

Path: `web/tests/Feature/Livewire/Superadmin/Tenants/TenantDetailMobileUiTabTest.php`

```php
<?php

namespace Tests\Feature\Livewire\Superadmin\Tenants;

use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TenantDetailMobileUiTabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(SuperadminUser::factory()->create(), 'superadmin');
    }

    /** @test */
    public function it_mounts_with_current_variant_or_default(): void
    {
        $tenant = Tenant::factory()->create([
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'stat_tiles']],
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'mobile-ui')
            ->assertSet('renewalCardVariant', 'stat_tiles');
    }

    /** @test */
    public function it_defaults_to_status_stripe_when_unset(): void
    {
        $tenant = Tenant::factory()->create(['platform_settings' => null]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'mobile-ui')
            ->assertSet('renewalCardVariant', 'status_stripe');
    }

    /** @test */
    public function it_persists_a_valid_variant_choice(): void
    {
        $tenant = Tenant::factory()->create(['platform_settings' => null]);

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'mobile-ui')
            ->set('renewalCardVariant', 'premium_dark')
            ->call('saveMobileUi');

        $this->assertSame(
            'premium_dark',
            $tenant->fresh()->platform_settings['ui']['renewal_card_variant'],
        );
        $this->assertSame(1, $tenant->fresh()->platform_settings['schema_version']);
    }

    /** @test */
    public function it_rejects_an_invalid_variant_choice(): void
    {
        $tenant = Tenant::factory()->create();

        Livewire::test(TenantDetail::class, ['tenant' => $tenant])
            ->call('switchTab', 'mobile-ui')
            ->set('renewalCardVariant', 'bogus')
            ->call('saveMobileUi')
            ->assertHasErrors(['renewalCardVariant']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `cd web && php artisan test --filter=TenantDetailMobileUiTabTest`
Expected: FAIL — `Method saveMobileUi does not exist` / `renewalCardVariant property undefined`.

- [ ] **Step 3: Add state + methods to TenantDetail.php**

Open `web/app/Livewire/Superadmin/Tenants/TenantDetail.php` and add:

```php
use Illuminate\Validation\Rule;

// At the top with other public properties:
public string $renewalCardVariant = 'status_stripe';

// New method — call from switchTab when needed
protected function mountMobileUiTab(): void
{
    $this->renewalCardVariant = $this->tenant->renewal_card_variant;
}

public function saveMobileUi(): void
{
    $this->validate([
        'renewalCardVariant' => ['required', Rule::in(\App\Models\Tenant::RENEWAL_CARD_VARIANTS)],
    ]);

    $settings = $this->tenant->platform_settings ?? [];
    data_set($settings, 'schema_version', 1);
    data_set($settings, 'ui.renewal_card_variant', $this->renewalCardVariant);

    $this->tenant->forceFill(['platform_settings' => $settings])->save();
    $this->tenant->refresh();

    session()->flash('mobile_ui_saved', 'Mobile UI variant saved.');
}
```

In the existing `switchTab($tab)` method, add a branch:

```php
if ($tab === 'mobile-ui') {
    $this->mountMobileUiTab();
}
```

- [ ] **Step 4: Run test — expect 3 of 4 pass**

Run: `cd web && php artisan test --filter=TenantDetailMobileUiTabTest`
Expected: 3 PASS (mount + default + persist + reject). View test may still fail if missing template assertions — fix in Step 5.

- [ ] **Step 5: Add the Mobile UI tab to the Blade view**

Open `web/resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`. Find the tab navigation row (it will be a strip of buttons calling `wire:click="switchTab('overview')"` etc.). Add a new button:

```blade
<button
    type="button"
    wire:click="switchTab('mobile-ui')"
    @class([
        'px-3 py-2 text-sm font-medium border-b-2',
        'text-text border-brand-primary' => $activeTab === 'mobile-ui',
        'text-text-muted border-transparent hover:text-text' => $activeTab !== 'mobile-ui',
    ])
>
    Mobile UI
</button>
```

Then, in the tab-panel section (where existing `@if ($activeTab === 'overview')` blocks live), add the new panel **after** the existing panels:

```blade
@if ($activeTab === 'mobile-ui')
    <div class="space-y-6">
        <div>
            <h3 class="text-base font-semibold text-text">Home page · Renewal card</h3>
            <p class="mt-1 text-sm text-text-muted">
                The mobile app reads this on launch and renders the chosen layout.
                Falls back to "Status Stripe" if unreachable.
            </p>
        </div>

        @if (session('mobile_ui_saved'))
            <div class="rounded border border-success-border bg-success-bg px-3 py-2 text-sm text-success">
                {{ session('mobile_ui_saved') }}
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
            @include('livewire.superadmin.tenants._mobile_ui_previews', [
                'selected' => $renewalCardVariant,
            ])
        </div>

        @error('renewalCardVariant')
            <p class="text-sm text-danger">{{ $message }}</p>
        @enderror

        <div>
            <button
                type="button"
                wire:click="saveMobileUi"
                class="rounded bg-brand-primary px-4 py-2 text-sm font-medium text-white hover:bg-brand-primary-hover"
            >
                Save
            </button>
        </div>
    </div>
@endif
```

- [ ] **Step 6: Create the previews partial**

Path: `web/resources/views/livewire/superadmin/tenants/_mobile_ui_previews.blade.php`

```blade
@php
    $variants = [
        ['key' => 'status_stripe',   'label' => 'Status Stripe',  'tagline' => 'Vertical color bar + key/value list (default)'],
        ['key' => 'progress_bar',    'label' => 'Progress Bar',   'tagline' => 'Big days-left + horizontal bar'],
        ['key' => 'stat_tiles',      'label' => 'Stat Tiles',     'tagline' => 'Three flat stat tiles, no chart'],
        ['key' => 'timeline_strip',  'label' => 'Timeline Strip', 'tagline' => 'Horizontal milestones (start · today · expiry)'],
        ['key' => 'premium_dark',    'label' => 'Premium Dark',   'tagline' => 'Charcoal card with metallic accent'],
        ['key' => 'compact_inline',  'label' => 'Compact Inline', 'tagline' => 'Single-row banner above content'],
        ['key' => 'document_style',  'label' => 'Certificate',    'tagline' => 'Paper aesthetic with stamp accent'],
    ];
@endphp

@foreach ($variants as $variant)
    <label
        @class([
            'cursor-pointer rounded border p-3 transition',
            'border-brand-primary ring-2 ring-brand-primary' => $selected === $variant['key'],
            'border-border hover:border-text-muted' => $selected !== $variant['key'],
        ])
    >
        <input
            type="radio"
            wire:model.live="renewalCardVariant"
            value="{{ $variant['key'] }}"
            class="sr-only"
        >
        <div class="aspect-[16/10] rounded bg-background-muted overflow-hidden">
            @include('livewire.superadmin.tenants._mobile_ui_preview_svg_' . $variant['key'])
        </div>
        <div class="mt-2">
            <div class="text-sm font-semibold text-text">{{ $variant['label'] }}</div>
            <div class="text-xs text-text-muted">{{ $variant['tagline'] }}</div>
        </div>
    </label>
@endforeach
```

- [ ] **Step 7: Create the 7 SVG preview partials**

Create one Blade file per variant in `web/resources/views/livewire/superadmin/tenants/`:

`_mobile_ui_preview_svg_status_stripe.blade.php`:
```blade
<svg viewBox="0 0 160 100" xmlns="http://www.w3.org/2000/svg" class="w-full h-full">
    <rect x="6" y="14" width="148" height="72" rx="6" fill="white" stroke="#e5e7eb"/>
    <rect x="6" y="14" width="4" height="72" fill="#22c55e"/>
    <rect x="22" y="26" width="60" height="6" rx="2" fill="#9ca3af"/>
    <rect x="22" y="42" width="100" height="4" rx="2" fill="#d1d5db"/>
    <rect x="22" y="52" width="80" height="4" rx="2" fill="#d1d5db"/>
    <rect x="22" y="62" width="90" height="4" rx="2" fill="#d1d5db"/>
</svg>
```

`_mobile_ui_preview_svg_progress_bar.blade.php`:
```blade
<svg viewBox="0 0 160 100" xmlns="http://www.w3.org/2000/svg" class="w-full h-full">
    <rect x="6" y="14" width="148" height="72" rx="6" fill="white" stroke="#e5e7eb"/>
    <text x="22" y="48" font-size="28" font-family="sans-serif" font-weight="700" fill="#1f2937">127</text>
    <rect x="22" y="60" width="120" height="4" rx="2" fill="#e5e7eb"/>
    <rect x="22" y="60" width="80"  height="4" rx="2" fill="#22c55e"/>
    <rect x="22" y="74" width="60"  height="4" rx="2" fill="#d1d5db"/>
</svg>
```

`_mobile_ui_preview_svg_stat_tiles.blade.php`:
```blade
<svg viewBox="0 0 160 100" xmlns="http://www.w3.org/2000/svg" class="w-full h-full">
    <rect x="6"   y="14" width="148" height="72" rx="6" fill="white" stroke="#e5e7eb"/>
    <rect x="14"  y="34" width="40"  height="44" rx="4" fill="#f3f4f6"/>
    <rect x="60"  y="34" width="40"  height="44" rx="4" fill="#f3f4f6"/>
    <rect x="106" y="34" width="40"  height="44" rx="4" fill="#f3f4f6"/>
    <text x="20" y="58" font-size="14" font-weight="700" fill="#1f2937">127</text>
    <text x="66" y="58" font-size="10" font-weight="600" fill="#1f2937">Life</text>
    <text x="111" y="58" font-size="9" font-weight="600" fill="#1f2937">OMS-01</text>
</svg>
```

`_mobile_ui_preview_svg_timeline_strip.blade.php`:
```blade
<svg viewBox="0 0 160 100" xmlns="http://www.w3.org/2000/svg" class="w-full h-full">
    <rect x="6" y="14" width="148" height="72" rx="6" fill="white" stroke="#e5e7eb"/>
    <rect x="20" y="50" width="120" height="2" fill="#d1d5db"/>
    <rect x="18" y="46" width="8" height="10" fill="#9ca3af"/>
    <rect x="78" y="44" width="10" height="14" fill="#22c55e"/>
    <rect x="134" y="46" width="8" height="10" fill="#9ca3af"/>
    <text x="14" y="74" font-size="8" fill="#6b7280">start</text>
    <text x="74" y="74" font-size="8" fill="#1f2937">today</text>
    <text x="124" y="74" font-size="8" fill="#6b7280">expiry</text>
</svg>
```

`_mobile_ui_preview_svg_premium_dark.blade.php`:
```blade
<svg viewBox="0 0 160 100" xmlns="http://www.w3.org/2000/svg" class="w-full h-full">
    <rect x="6" y="14" width="148" height="72" rx="6" fill="#111827"/>
    <text x="22" y="42" font-size="14" font-family="serif" font-weight="700" fill="white">Member</text>
    <rect x="22" y="50" width="40" height="2" fill="#fbbf24"/>
    <rect x="22" y="62" width="100" height="4" rx="2" fill="#374151"/>
    <rect x="22" y="72" width="60" height="4" rx="2" fill="#374151"/>
</svg>
```

`_mobile_ui_preview_svg_compact_inline.blade.php`:
```blade
<svg viewBox="0 0 160 100" xmlns="http://www.w3.org/2000/svg" class="w-full h-full">
    <rect x="6" y="14" width="148" height="22" rx="4" fill="#fef3c7" stroke="#f59e0b"/>
    <rect x="14" y="22" width="6" height="6" fill="#92400e"/>
    <rect x="26" y="22" width="80" height="3" rx="1" fill="#92400e"/>
    <rect x="120" y="22" width="24" height="6" rx="2" fill="#22c55e"/>
    <rect x="6" y="44" width="148" height="6" rx="2" fill="#f3f4f6"/>
    <rect x="6" y="56" width="148" height="6" rx="2" fill="#f3f4f6"/>
    <rect x="6" y="68" width="148" height="6" rx="2" fill="#f3f4f6"/>
</svg>
```

`_mobile_ui_preview_svg_document_style.blade.php`:
```blade
<svg viewBox="0 0 160 100" xmlns="http://www.w3.org/2000/svg" class="w-full h-full">
    <rect x="6" y="14" width="148" height="72" rx="2" fill="#fefce8" stroke="#fde68a"/>
    <text x="50" y="38" font-size="9" font-family="serif" font-weight="700" fill="#78350f">CERTIFICATE</text>
    <rect x="22" y="48" width="80" height="3" rx="1" fill="#a16207"/>
    <rect x="22" y="58" width="60" height="3" rx="1" fill="#a16207"/>
    <polygon points="128,38 142,46 142,62 128,70 114,62 114,46" fill="none" stroke="#a16207" stroke-width="1"/>
    <text x="121" y="56" font-size="6" font-weight="700" fill="#a16207">OK</text>
</svg>
```

- [ ] **Step 8: Run all tests**

Run: `cd web && php artisan test --filter=TenantDetailMobileUiTabTest`
Expected: PASS — 4 assertions green.

- [ ] **Step 9: Manual sanity check (no automation required, but worth eyeballing)**

```
cd web && composer dev
```
Visit `https://fewaoms.local/superadmin/tenants/{slug}` (or your dev URL), click the new "Mobile UI" tab, verify 7 preview cards render and selecting one persists.

- [ ] **Step 10: Commit**

```bash
git add web/app/Livewire/Superadmin/Tenants/TenantDetail.php \
        web/resources/views/livewire/superadmin/tenants/tenant-detail.blade.php \
        web/resources/views/livewire/superadmin/tenants/_mobile_ui_previews.blade.php \
        web/resources/views/livewire/superadmin/tenants/_mobile_ui_preview_svg_status_stripe.blade.php \
        web/resources/views/livewire/superadmin/tenants/_mobile_ui_preview_svg_progress_bar.blade.php \
        web/resources/views/livewire/superadmin/tenants/_mobile_ui_preview_svg_stat_tiles.blade.php \
        web/resources/views/livewire/superadmin/tenants/_mobile_ui_preview_svg_timeline_strip.blade.php \
        web/resources/views/livewire/superadmin/tenants/_mobile_ui_preview_svg_premium_dark.blade.php \
        web/resources/views/livewire/superadmin/tenants/_mobile_ui_preview_svg_compact_inline.blade.php \
        web/resources/views/livewire/superadmin/tenants/_mobile_ui_preview_svg_document_style.blade.php \
        web/tests/Feature/Livewire/Superadmin/Tenants/TenantDetailMobileUiTabTest.php
git commit -m "feat(web): Mobile UI tab in superadmin TenantDetail with 7 variant previews"
git show --stat HEAD
```
Expected: 11 files changed (1 Livewire class, 2 main Blade files + 7 svg partials, 1 test).

---

## Section B — Mobile platform-config layer (NCDA)

All mobile paths below are relative to `clients_apps/ncda/`. Same code will be backported to NAMF in a follow-up branch after both sides are green.

### Task B1: `PlatformConfig` DTO + `RenewalCardVariant` enum

**Files:**
- Create: `clients_apps/ncda/lib/core/platform/platform_config.dart`
- Create test: `clients_apps/ncda/test/core/platform/platform_config_test.dart`

- [ ] **Step 1: Write the failing test**

Path: `clients_apps/ncda/test/core/platform/platform_config_test.dart`

```dart
import 'package:app/core/platform/platform_config.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('RenewalCardVariant', () {
    test('fromKey returns enum value for known string', () {
      expect(
        RenewalCardVariant.fromKey('status_stripe'),
        RenewalCardVariant.statusStripe,
      );
      expect(
        RenewalCardVariant.fromKey('compact_inline'),
        RenewalCardVariant.compactInline,
      );
    });

    test('fromKey falls back to statusStripe for unknown values', () {
      expect(
        RenewalCardVariant.fromKey('bogus'),
        RenewalCardVariant.statusStripe,
      );
      expect(
        RenewalCardVariant.fromKey(null),
        RenewalCardVariant.statusStripe,
      );
    });

    test('toKey round-trips', () {
      for (final v in RenewalCardVariant.values) {
        expect(RenewalCardVariant.fromKey(v.toKey()), v);
      }
    });
  });

  group('PlatformConfig.fromJson', () {
    test('parses a complete envelope', () {
      final cfg = PlatformConfig.fromJson({
        'tenant_slug': 'ncda',
        'schema_version': 1,
        'ui': {'renewal_card_variant': 'progress_bar'},
      });

      expect(cfg.tenantSlug, 'ncda');
      expect(cfg.schemaVersion, 1);
      expect(cfg.renewalCardVariant, RenewalCardVariant.progressBar);
    });

    test('falls back to defaults for missing fields', () {
      final cfg = PlatformConfig.fromJson(const {});
      expect(cfg.tenantSlug, '');
      expect(cfg.schemaVersion, 1);
      expect(cfg.renewalCardVariant, RenewalCardVariant.statusStripe);
    });

    test('handles unknown variant key', () {
      final cfg = PlatformConfig.fromJson({
        'tenant_slug': 'ncda',
        'ui': {'renewal_card_variant': 'space_age'},
      });
      expect(cfg.renewalCardVariant, RenewalCardVariant.statusStripe);
    });

    test('default() returns the safe defaults', () {
      final cfg = PlatformConfig.defaultConfig(tenantSlug: 'ncda');
      expect(cfg.renewalCardVariant, RenewalCardVariant.statusStripe);
      expect(cfg.schemaVersion, 1);
    });

    test('toJson round-trips', () {
      final cfg = PlatformConfig.fromJson({
        'tenant_slug': 'ncda',
        'schema_version': 1,
        'ui': {'renewal_card_variant': 'timeline_strip'},
      });
      final round = PlatformConfig.fromJson(cfg.toJson());
      expect(round, cfg);
    });
  });
}
```

- [ ] **Step 2: Run the test (should fail — file doesn't exist)**

Run:
```
cd clients_apps/ncda
flutter test test/core/platform/platform_config_test.dart
```
Expected: FAIL — `Target of URI doesn't exist: package:app/core/platform/platform_config.dart`.

- [ ] **Step 3: Implement the DTO**

Path: `clients_apps/ncda/lib/core/platform/platform_config.dart`

```dart
import 'package:equatable/equatable.dart';

/// All variants the mobile app can render for the home renewal card.
/// `statusStripe` is the safe default for unknown / missing / errored config.
enum RenewalCardVariant {
  statusStripe,
  progressBar,
  statTiles,
  timelineStrip,
  premiumDark,
  compactInline,
  documentStyle;

  String toKey() {
    switch (this) {
      case RenewalCardVariant.statusStripe:
        return 'status_stripe';
      case RenewalCardVariant.progressBar:
        return 'progress_bar';
      case RenewalCardVariant.statTiles:
        return 'stat_tiles';
      case RenewalCardVariant.timelineStrip:
        return 'timeline_strip';
      case RenewalCardVariant.premiumDark:
        return 'premium_dark';
      case RenewalCardVariant.compactInline:
        return 'compact_inline';
      case RenewalCardVariant.documentStyle:
        return 'document_style';
    }
  }

  static RenewalCardVariant fromKey(String? key) {
    switch (key) {
      case 'status_stripe':
        return RenewalCardVariant.statusStripe;
      case 'progress_bar':
        return RenewalCardVariant.progressBar;
      case 'stat_tiles':
        return RenewalCardVariant.statTiles;
      case 'timeline_strip':
        return RenewalCardVariant.timelineStrip;
      case 'premium_dark':
        return RenewalCardVariant.premiumDark;
      case 'compact_inline':
        return RenewalCardVariant.compactInline;
      case 'document_style':
        return RenewalCardVariant.documentStyle;
      default:
        return RenewalCardVariant.statusStripe;
    }
  }
}

/// Immutable snapshot of the central platform config payload.
class PlatformConfig extends Equatable {
  const PlatformConfig({
    required this.tenantSlug,
    required this.schemaVersion,
    required this.renewalCardVariant,
  });

  factory PlatformConfig.fromJson(Map<String, dynamic> json) {
    final ui = (json['ui'] as Map?)?.cast<String, dynamic>() ?? const {};
    return PlatformConfig(
      tenantSlug: (json['tenant_slug'] as String?) ?? '',
      schemaVersion: (json['schema_version'] as int?) ?? 1,
      renewalCardVariant: RenewalCardVariant.fromKey(
        ui['renewal_card_variant'] as String?,
      ),
    );
  }

  factory PlatformConfig.defaultConfig({String tenantSlug = ''}) {
    return PlatformConfig(
      tenantSlug: tenantSlug,
      schemaVersion: 1,
      renewalCardVariant: RenewalCardVariant.statusStripe,
    );
  }

  final String tenantSlug;
  final int schemaVersion;
  final RenewalCardVariant renewalCardVariant;

  Map<String, dynamic> toJson() => {
        'tenant_slug': tenantSlug,
        'schema_version': schemaVersion,
        'ui': {'renewal_card_variant': renewalCardVariant.toKey()},
      };

  @override
  List<Object?> get props => [tenantSlug, schemaVersion, renewalCardVariant];
}
```

- [ ] **Step 4: Run tests — verify all pass**

Run: `cd clients_apps/ncda && flutter test test/core/platform/platform_config_test.dart`
Expected: PASS — all 6 tests green.

- [ ] **Step 5: Commit**

```bash
git add clients_apps/ncda/lib/core/platform/platform_config.dart \
        clients_apps/ncda/test/core/platform/platform_config_test.dart
git commit -m "feat(app/core): PlatformConfig DTO + RenewalCardVariant enum"
git show --stat HEAD
```
Expected: 2 files changed.

---

### Task B2: `PlatformApiClient` (Dio bound to central host)

**Files:**
- Create: `clients_apps/ncda/lib/core/platform/platform_api_client.dart`
- Create test: `clients_apps/ncda/test/core/platform/platform_api_client_test.dart`

- [ ] **Step 1: Read the existing tenant ApiClient for the local Dio convention**

Read: `clients_apps/ncda/lib/core/api/api_client.dart` (note: `Dio` constructor, interceptors, timeouts). The new central client uses the same conventions but a different base URL and skips auth interceptors (this endpoint is public).

- [ ] **Step 2: Write the failing test**

Path: `clients_apps/ncda/test/core/platform/platform_api_client_test.dart`

```dart
import 'package:app/core/platform/platform_api_client.dart';
import 'package:app/core/platform/platform_config.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  late Dio dio;
  late PlatformApiClient client;

  setUp(() {
    dio = Dio(BaseOptions(baseUrl: 'https://fewaoms.com'));
    client = PlatformApiClient(dio: dio);
  });

  test('fetchTenantConfig parses success envelope', () async {
    dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) {
        expect(options.path, '/api/platform/v1/tenant-config/ncda');
        handler.resolve(Response(
          requestOptions: options,
          statusCode: 200,
          data: {
            'data': {
              'tenant_slug': 'ncda',
              'schema_version': 1,
              'ui': {'renewal_card_variant': 'progress_bar'},
            },
            'meta': {'request_id': 'abc'},
            'error': null,
          },
        ));
      },
    ));

    final cfg = await client.fetchTenantConfig('ncda');
    expect(cfg.renewalCardVariant, RenewalCardVariant.progressBar);
    expect(cfg.tenantSlug, 'ncda');
  });

  test('fetchTenantConfig throws on error envelope', () async {
    dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) {
        handler.resolve(Response(
          requestOptions: options,
          statusCode: 404,
          data: {
            'data': null,
            'meta': {'request_id': 'x'},
            'error': {'code': 'TENANT_NOT_FOUND', 'message': 'Unknown.'},
          },
        ));
      },
    ));

    expect(
      () => client.fetchTenantConfig('does-not-exist'),
      throwsA(isA<PlatformConfigFetchException>()),
    );
  });
}
```

- [ ] **Step 3: Run test (fails — file missing)**

Run: `cd clients_apps/ncda && flutter test test/core/platform/platform_api_client_test.dart`
Expected: FAIL — file not found.

- [ ] **Step 4: Implement the client**

Path: `clients_apps/ncda/lib/core/platform/platform_api_client.dart`

```dart
import 'package:app/core/config/tenant_constants.dart';
import 'package:app/core/platform/platform_config.dart';
import 'package:dio/dio.dart';

class PlatformConfigFetchException implements Exception {
  PlatformConfigFetchException(this.code, this.message);
  final String code;
  final String message;
  @override
  String toString() => 'PlatformConfigFetchException($code): $message';
}

/// HTTP client for the central platform-config API on `fewaoms.com`.
///
/// Intentionally separate from the tenant `ApiClient`: different base URL,
/// no auth interceptors, no tenant headers. Public endpoint.
class PlatformApiClient {
  PlatformApiClient({Dio? dio})
      : _dio = dio ??
            Dio(
              BaseOptions(
                baseUrl: TenantConstants.centralBaseUrl,
                connectTimeout: const Duration(seconds: 8),
                receiveTimeout: const Duration(seconds: 8),
                responseType: ResponseType.json,
              ),
            );

  final Dio _dio;

  Future<PlatformConfig> fetchTenantConfig(String slug) async {
    final response = await _dio.get<Map<String, dynamic>>(
      '/api/platform/v1/tenant-config/$slug',
    );

    final body = response.data ?? const <String, dynamic>{};
    final error = body['error'];
    if (error is Map) {
      throw PlatformConfigFetchException(
        (error['code'] as String?) ?? 'UNKNOWN',
        (error['message'] as String?) ?? 'Unknown error',
      );
    }

    final data = (body['data'] as Map?)?.cast<String, dynamic>();
    if (data == null) {
      throw PlatformConfigFetchException(
        'MALFORMED_ENVELOPE',
        'Response missing data field.',
      );
    }

    return PlatformConfig.fromJson(data);
  }
}
```

- [ ] **Step 5: Run tests — verify all pass**

Run: `cd clients_apps/ncda && flutter test test/core/platform/platform_api_client_test.dart`
Expected: PASS — both tests green.

- [ ] **Step 6: Commit**

```bash
git add clients_apps/ncda/lib/core/platform/platform_api_client.dart \
        clients_apps/ncda/test/core/platform/platform_api_client_test.dart
git commit -m "feat(app/core): PlatformApiClient bound to central fewaoms.com host"
git show --stat HEAD
```
Expected: 2 files changed.

---

### Task B3: `PlatformConfigRepository` (HTTP + SharedPreferences cache)

**Files:**
- Modify: `clients_apps/ncda/pubspec.yaml` (add `shared_preferences` if not present)
- Create: `clients_apps/ncda/lib/core/platform/platform_config_repository.dart`
- Create test: `clients_apps/ncda/test/core/platform/platform_config_repository_test.dart`

- [ ] **Step 1: Check pubspec for shared_preferences**

Run: `grep "shared_preferences" clients_apps/ncda/pubspec.yaml`
- If present → skip add step.
- If absent → in `dependencies:` section add `shared_preferences: ^2.2.0` (match NAMF version exactly: `grep "shared_preferences" clients_apps/NAMF/pubspec.yaml`).

Run: `cd clients_apps/ncda && flutter pub get`

- [ ] **Step 2: Write the failing test**

Path: `clients_apps/ncda/test/core/platform/platform_config_repository_test.dart`

```dart
import 'package:app/core/platform/platform_api_client.dart';
import 'package:app/core/platform/platform_config.dart';
import 'package:app/core/platform/platform_config_repository.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _MockClient extends Mock implements PlatformApiClient {}

void main() {
  setUpAll(() {
    registerFallbackValue('ncda');
  });

  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  test('readCached returns null when no cache exists', () async {
    final prefs = await SharedPreferences.getInstance();
    final repo = PlatformConfigRepository(
      client: _MockClient(),
      prefs: prefs,
      tenantSlug: 'ncda',
    );
    expect(repo.readCached(), isNull);
  });

  test('fetch caches the result for next read', () async {
    final client = _MockClient();
    when(() => client.fetchTenantConfig(any())).thenAnswer((_) async =>
        const PlatformConfig(
          tenantSlug: 'ncda',
          schemaVersion: 1,
          renewalCardVariant: RenewalCardVariant.statTiles,
        ));

    final prefs = await SharedPreferences.getInstance();
    final repo = PlatformConfigRepository(
      client: client,
      prefs: prefs,
      tenantSlug: 'ncda',
    );

    final fetched = await repo.fetch();
    expect(fetched.renewalCardVariant, RenewalCardVariant.statTiles);

    final cached = repo.readCached();
    expect(cached, isNotNull);
    expect(cached!.renewalCardVariant, RenewalCardVariant.statTiles);
  });

  test('fetch propagates exceptions and does not poison cache', () async {
    final client = _MockClient();
    when(() => client.fetchTenantConfig(any()))
        .thenThrow(PlatformConfigFetchException('X', 'boom'));

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(
      'platform.config.v1',
      // Pre-existing good cache
      '{"tenant_slug":"ncda","schema_version":1,"ui":{"renewal_card_variant":"progress_bar"}}',
    );

    final repo = PlatformConfigRepository(
      client: client,
      prefs: prefs,
      tenantSlug: 'ncda',
    );

    expect(() => repo.fetch(), throwsA(isA<PlatformConfigFetchException>()));
    expect(repo.readCached()!.renewalCardVariant,
        RenewalCardVariant.progressBar);
  });
}
```

- [ ] **Step 3: Run test (fails — repo doesn't exist)**

Run: `cd clients_apps/ncda && flutter test test/core/platform/platform_config_repository_test.dart`
Expected: FAIL — file missing.

- [ ] **Step 4: Implement the repository**

Path: `clients_apps/ncda/lib/core/platform/platform_config_repository.dart`

```dart
import 'dart:convert';

import 'package:app/core/platform/platform_api_client.dart';
import 'package:app/core/platform/platform_config.dart';
import 'package:shared_preferences/shared_preferences.dart';

class PlatformConfigRepository {
  PlatformConfigRepository({
    required PlatformApiClient client,
    required SharedPreferences prefs,
    required this.tenantSlug,
  })  : _client = client,
        _prefs = prefs;

  static const _cacheKey = 'platform.config.v1';

  final PlatformApiClient _client;
  final SharedPreferences _prefs;
  final String tenantSlug;

  /// Returns the last successfully fetched config, or null if nothing has
  /// been cached yet. Never throws.
  PlatformConfig? readCached() {
    final raw = _prefs.getString(_cacheKey);
    if (raw == null || raw.isEmpty) return null;
    try {
      final json = jsonDecode(raw) as Map<String, dynamic>;
      return PlatformConfig.fromJson(json);
    } catch (_) {
      // Corrupt cache — treat as empty. Don't clear here; let a fresh
      // fetch overwrite it.
      return null;
    }
  }

  /// Hits the central API. On success writes to cache and returns. On
  /// failure throws and **does not** mutate cache.
  Future<PlatformConfig> fetch() async {
    final config = await _client.fetchTenantConfig(tenantSlug);
    await _prefs.setString(_cacheKey, jsonEncode(config.toJson()));
    return config;
  }
}
```

- [ ] **Step 5: Run tests**

Run: `cd clients_apps/ncda && flutter test test/core/platform/platform_config_repository_test.dart`
Expected: PASS — 3 tests green.

- [ ] **Step 6: Commit**

```bash
git add clients_apps/ncda/lib/core/platform/platform_config_repository.dart \
        clients_apps/ncda/test/core/platform/platform_config_repository_test.dart \
        clients_apps/ncda/pubspec.yaml clients_apps/ncda/pubspec.lock
git commit -m "feat(app/core): PlatformConfigRepository with SharedPreferences cache"
git show --stat HEAD
```
Expected: 3-4 files changed (depending on whether pubspec/lock needed update).

---

### Task B4: `PlatformConfigCubit`

**Files:**
- Create: `clients_apps/ncda/lib/core/platform/platform_config_cubit.dart`
- Create test: `clients_apps/ncda/test/core/platform/platform_config_cubit_test.dart`

- [ ] **Step 1: Write the failing bloc test**

Path: `clients_apps/ncda/test/core/platform/platform_config_cubit_test.dart`

```dart
import 'package:app/core/platform/platform_api_client.dart';
import 'package:app/core/platform/platform_config.dart';
import 'package:app/core/platform/platform_config_cubit.dart';
import 'package:app/core/platform/platform_config_repository.dart';
import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';

class _MockRepo extends Mock implements PlatformConfigRepository {}

void main() {
  late _MockRepo repo;

  setUp(() {
    repo = _MockRepo();
    when(() => repo.tenantSlug).thenReturn('ncda');
  });

  blocTest<PlatformConfigCubit, PlatformConfigState>(
    'emits cached + refreshed when fetch succeeds',
    setUp: () {
      when(() => repo.readCached()).thenReturn(
        const PlatformConfig(
          tenantSlug: 'ncda',
          schemaVersion: 1,
          renewalCardVariant: RenewalCardVariant.progressBar,
        ),
      );
      when(() => repo.fetch()).thenAnswer((_) async => const PlatformConfig(
            tenantSlug: 'ncda',
            schemaVersion: 1,
            renewalCardVariant: RenewalCardVariant.statTiles,
          ));
    },
    build: () => PlatformConfigCubit(repository: repo),
    act: (cubit) => cubit.bootstrap(),
    expect: () => [
      isA<PlatformConfigState>()
          .having((s) => s.config.renewalCardVariant, 'variant',
              RenewalCardVariant.progressBar)
          .having((s) => s.status, 'status', PlatformConfigStatus.refreshing),
      isA<PlatformConfigState>()
          .having((s) => s.config.renewalCardVariant, 'variant',
              RenewalCardVariant.statTiles)
          .having((s) => s.status, 'status', PlatformConfigStatus.refreshed),
    ],
  );

  blocTest<PlatformConfigCubit, PlatformConfigState>(
    'keeps cached config when fetch fails',
    setUp: () {
      when(() => repo.readCached()).thenReturn(
        const PlatformConfig(
          tenantSlug: 'ncda',
          schemaVersion: 1,
          renewalCardVariant: RenewalCardVariant.progressBar,
        ),
      );
      when(() => repo.fetch())
          .thenThrow(PlatformConfigFetchException('X', 'boom'));
    },
    build: () => PlatformConfigCubit(repository: repo),
    act: (cubit) => cubit.bootstrap(),
    expect: () => [
      isA<PlatformConfigState>().having(
        (s) => s.status,
        'status',
        PlatformConfigStatus.refreshing,
      ),
      isA<PlatformConfigState>()
          .having((s) => s.config.renewalCardVariant, 'variant',
              RenewalCardVariant.progressBar)
          .having((s) => s.status, 'status', PlatformConfigStatus.failed),
    ],
  );

  blocTest<PlatformConfigCubit, PlatformConfigState>(
    'starts from defaultConfig when no cache exists',
    setUp: () {
      when(() => repo.readCached()).thenReturn(null);
      when(() => repo.fetch()).thenAnswer((_) async => const PlatformConfig(
            tenantSlug: 'ncda',
            schemaVersion: 1,
            renewalCardVariant: RenewalCardVariant.documentStyle,
          ));
    },
    build: () => PlatformConfigCubit(repository: repo),
    act: (cubit) => cubit.bootstrap(),
    verify: (cubit) {
      expect(cubit.state.config.renewalCardVariant,
          RenewalCardVariant.documentStyle);
    },
  );
}
```

- [ ] **Step 2: Run test (fails — cubit missing)**

Run: `cd clients_apps/ncda && flutter test test/core/platform/platform_config_cubit_test.dart`
Expected: FAIL — file missing.

- [ ] **Step 3: Implement the cubit**

Path: `clients_apps/ncda/lib/core/platform/platform_config_cubit.dart`

```dart
import 'package:app/core/platform/platform_config.dart';
import 'package:app/core/platform/platform_config_repository.dart';
import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

enum PlatformConfigStatus { initial, refreshing, refreshed, failed }

class PlatformConfigState extends Equatable {
  const PlatformConfigState({
    required this.config,
    required this.status,
    this.lastFetchedAt,
  });

  factory PlatformConfigState.initial(PlatformConfig config) =>
      PlatformConfigState(config: config, status: PlatformConfigStatus.initial);

  final PlatformConfig config;
  final PlatformConfigStatus status;
  final DateTime? lastFetchedAt;

  PlatformConfigState copyWith({
    PlatformConfig? config,
    PlatformConfigStatus? status,
    DateTime? lastFetchedAt,
  }) {
    return PlatformConfigState(
      config: config ?? this.config,
      status: status ?? this.status,
      lastFetchedAt: lastFetchedAt ?? this.lastFetchedAt,
    );
  }

  @override
  List<Object?> get props => [config, status, lastFetchedAt];
}

class PlatformConfigCubit extends Cubit<PlatformConfigState> {
  PlatformConfigCubit({required PlatformConfigRepository repository})
      : _repo = repository,
        super(PlatformConfigState.initial(
          repository.readCached() ??
              PlatformConfig.defaultConfig(tenantSlug: repository.tenantSlug),
        ));

  final PlatformConfigRepository _repo;

  /// Fire-and-forget background fetch. Safe to call from `App.initState`.
  /// Never throws. Never blocks. UI may render the existing state at any
  /// point before, during, or after this completes.
  Future<void> bootstrap() async {
    emit(state.copyWith(status: PlatformConfigStatus.refreshing));
    try {
      final config = await _repo.fetch();
      emit(state.copyWith(
        config: config,
        status: PlatformConfigStatus.refreshed,
        lastFetchedAt: DateTime.now(),
      ));
    } catch (_) {
      emit(state.copyWith(status: PlatformConfigStatus.failed));
    }
  }
}
```

- [ ] **Step 4: Run tests**

Run: `cd clients_apps/ncda && flutter test test/core/platform/platform_config_cubit_test.dart`
Expected: PASS — 3 tests green.

- [ ] **Step 5: Commit**

```bash
git add clients_apps/ncda/lib/core/platform/platform_config_cubit.dart \
        clients_apps/ncda/test/core/platform/platform_config_cubit_test.dart
git commit -m "feat(app/core): PlatformConfigCubit with cached-first bootstrap"
git show --stat HEAD
```
Expected: 2 files changed.

---

### Task B5: Wire `PlatformConfigCubit` into app bootstrap

**Files:**
- Modify: `clients_apps/ncda/lib/app/app.dart` (or equivalent root widget — verify path)

- [ ] **Step 1: Locate the app root**

Run: `grep -l "MultiBlocProvider\|MultiRepositoryProvider" clients_apps/ncda/lib/app/`
Expected: one file (likely `app.dart` or `app_view.dart`) — open it.

- [ ] **Step 2: Inject the repository at the root**

Find the existing `MultiRepositoryProvider` block. Add (preserving format / list ordering):

```dart
RepositoryProvider<PlatformConfigRepository>(
  create: (context) {
    final prefs = context.read<SharedPreferences>();
    return PlatformConfigRepository(
      client: PlatformApiClient(),
      prefs: prefs,
      tenantSlug: TenantConstants.slug,
    );
  },
),
```

If `SharedPreferences` is not already provided at the root, also add (above the platform repo, since it's a dep):

```dart
RepositoryProvider<SharedPreferences>.value(value: prefs),
```

…and load `prefs` in `main.dart` via `await SharedPreferences.getInstance()` before `runApp`.

- [ ] **Step 3: Wire the cubit + bootstrap call**

Find the existing `MultiBlocProvider`. Add:

```dart
BlocProvider<PlatformConfigCubit>(
  lazy: false,
  create: (context) => PlatformConfigCubit(
    repository: context.read<PlatformConfigRepository>(),
  )..bootstrap(),
),
```

`lazy: false` is critical: the cubit must construct on app start so the cached config is available the moment the home page mounts. `..bootstrap()` fires the network refresh in the background; never awaited.

- [ ] **Step 4: Verify the app still compiles + boots**

Run: `cd clients_apps/ncda && flutter run -d <your device>`
Expected: app launches; no `ProviderNotFoundException` in console; visit home page — should still render exactly the existing UI (variant wiring lands in Section C).

- [ ] **Step 5: Commit**

```bash
git add clients_apps/ncda/lib/app/app.dart clients_apps/ncda/lib/main_*.dart
git commit -m "feat(app): wire PlatformConfigCubit at app root, fire-and-forget bootstrap"
git show --stat HEAD
```
Expected: 1-4 files changed (root + main flavors).

---

## Section C — Mobile renewal card variants (NCDA)

### Task C1: `RenewalCardData` value object + shared widgets

**Files:**
- Create: `clients_apps/ncda/lib/features/home/widgets/renewal/_shared.dart`
- Create test: `clients_apps/ncda/test/features/home/widgets/renewal/shared_test.dart`

This task introduces the new directory and the shared building blocks. The dispatcher and variants land in C2 and C3+. The existing `home_membership_overview_card.dart` is **not** deleted yet — it stays as-is until C2 swaps it out atomically.

- [ ] **Step 1: Write a smoke widget test for the shared header**

Path: `clients_apps/ncda/test/features/home/widgets/renewal/shared_test.dart`

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('RenewalSharedHeader renders the greeting', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: RenewalSharedHeader(greeting: 'Good morning, Ramesh'),
        ),
      ),
    );

    expect(find.text('Good morning, Ramesh'), findsOneWidget);
  });

  testWidgets('RenewalGracePeriodBanner shows days when in grace',
      (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: RenewalGracePeriodBanner(daysRemaining: 7),
        ),
      ),
    );

    expect(find.textContaining('7'), findsOneWidget);
    expect(find.textContaining('due'), findsOneWidget);
  });

  testWidgets('RenewalRenewButton calls onRenew when tapped', (tester) async {
    var tapped = false;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: RenewalRenewButton(
            label: 'Renew Membership',
            icon: Icons.autorenew_rounded,
            onRenew: () => tapped = true,
          ),
        ),
      ),
    );

    await tester.tap(find.byType(FilledButton));
    expect(tapped, isTrue);
  });
}
```

- [ ] **Step 2: Run the test — expect failure**

Run: `cd clients_apps/ncda && flutter test test/features/home/widgets/renewal/shared_test.dart`
Expected: FAIL — file missing.

- [ ] **Step 3: Implement `_shared.dart`**

Path: `clients_apps/ncda/lib/features/home/widgets/renewal/_shared.dart`

```dart
import 'package:app/features/home/bloc/home_overview_cubit.dart';
import 'package:app/features/membership/models/membership_term.dart';
import 'package:flutter/material.dart';

/// Pre-computed bundle passed to every variant. The dispatcher computes
/// this once from HomeOverviewState + locale, so variants do no parsing.
class RenewalCardData {
  const RenewalCardData({
    required this.greeting,
    required this.membershipTypeLabel,
    required this.membershipTypeValue,
    required this.membershipCodeLabel,
    required this.membershipCodeValue,
    required this.renewalDateLabel,
    required this.renewalDateValue,
    required this.daysRemaining,
    required this.progress, // 0..1
    required this.term,
    required this.isInGrace,
    required this.graceDaysRemaining,
    required this.statusLevel,
    required this.statusLabel,
    required this.onRenew,
    required this.showRenewButton,
    required this.renewButtonLabel,
    required this.renewButtonIcon,
  });

  final String greeting;
  final String membershipTypeLabel;
  final String membershipTypeValue;
  final String membershipCodeLabel;
  final String membershipCodeValue;
  final String renewalDateLabel;
  final String renewalDateValue;
  final int? daysRemaining;
  final double progress;
  final MembershipTerm term;
  final bool isInGrace;
  final int? graceDaysRemaining;
  final RenewalStatusLevel statusLevel;
  final String statusLabel;
  final VoidCallback? onRenew;
  final bool showRenewButton;
  final String renewButtonLabel;
  final IconData renewButtonIcon;
}

enum RenewalStatusLevel { active, expiresSoon, expired }

extension RenewalStatusLevelX on RenewalStatusLevel {
  Color get color {
    switch (this) {
      case RenewalStatusLevel.active:
        return const Color(0xFF22C55E);
      case RenewalStatusLevel.expiresSoon:
        return const Color(0xFFF59E0B);
      case RenewalStatusLevel.expired:
        return const Color(0xFFEF4444);
    }
  }
}

/// Reusable card container with consistent corner radius + shadow.
class RenewalCardShell extends StatelessWidget {
  const RenewalCardShell({required this.child, this.padding, super.key});
  final Widget child;
  final EdgeInsetsGeometry? padding;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        boxShadow: const [
          BoxShadow(
            color: Color(0x14000000),
            blurRadius: 24,
            offset: Offset(0, 12),
          ),
        ],
      ),
      padding: padding ?? const EdgeInsets.all(20),
      child: child,
    );
  }
}

class RenewalSharedHeader extends StatelessWidget {
  const RenewalSharedHeader({required this.greeting, super.key});
  final String greeting;

  @override
  Widget build(BuildContext context) {
    return Text(
      greeting,
      style: Theme.of(context).textTheme.titleLarge?.copyWith(
            fontWeight: FontWeight.w700,
          ),
    );
  }
}

class RenewalStatusPill extends StatelessWidget {
  const RenewalStatusPill({
    required this.level,
    required this.label,
    super.key,
  });
  final RenewalStatusLevel level;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: level.color.withOpacity(0.12),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: level.color.withOpacity(0.5)),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: level.color,
          fontSize: 11,
          fontWeight: FontWeight.w700,
          letterSpacing: 0.5,
        ),
      ),
    );
  }
}

class RenewalGracePeriodBanner extends StatelessWidget {
  const RenewalGracePeriodBanner({required this.daysRemaining, super.key});
  final int daysRemaining;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: Colors.amber.shade50,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: Colors.amber.shade200),
      ),
      child: Row(
        children: [
          Icon(Icons.schedule_outlined,
              size: 18, color: Colors.amber.shade800),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              'Payment due in $daysRemaining days',
              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                    color: Colors.amber.shade900,
                    fontWeight: FontWeight.w600,
                  ),
            ),
          ),
        ],
      ),
    );
  }
}

class RenewalRenewButton extends StatelessWidget {
  const RenewalRenewButton({
    required this.label,
    required this.icon,
    required this.onRenew,
    super.key,
  });
  final String label;
  final IconData icon;
  final VoidCallback onRenew;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: double.infinity,
      child: FilledButton.icon(
        onPressed: onRenew,
        icon: Icon(icon, size: 18),
        label: Text(label),
      ),
    );
  }
}

/// Skeleton card shown while HomeOverviewState is loading. Variant-agnostic.
class RenewalLoadingSkeleton extends StatelessWidget {
  const RenewalLoadingSkeleton({super.key});

  @override
  Widget build(BuildContext context) {
    return RenewalCardShell(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _bar(width: double.infinity, height: 22),
          const SizedBox(height: 16),
          _bar(width: 120, height: 16),
          const SizedBox(height: 10),
          _bar(width: 200, height: 16),
          const SizedBox(height: 10),
          _bar(width: 160, height: 16),
        ],
      ),
    );
  }

  Widget _bar({required double width, required double height}) {
    return Container(
      width: width,
      height: height,
      decoration: BoxDecoration(
        color: Colors.grey.shade200,
        borderRadius: BorderRadius.circular(8),
      ),
    );
  }
}

class RenewalErrorCard extends StatelessWidget {
  const RenewalErrorCard({required this.onRetry, super.key});
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return RenewalCardShell(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Could not load your membership',
            style: Theme.of(context).textTheme.titleMedium?.copyWith(
                  color: Theme.of(context).colorScheme.error,
                  fontWeight: FontWeight.w600,
                ),
          ),
          const SizedBox(height: 8),
          const Text('Please check your connection and try again.'),
          const SizedBox(height: 16),
          FilledButton.tonal(onPressed: onRetry, child: const Text('Retry')),
        ],
      ),
    );
  }
}

class RenewalEmptyCard extends StatelessWidget {
  const RenewalEmptyCard({required this.onRetry, super.key});
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return RenewalCardShell(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('No active term yet',
              style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
          const Text('Once your membership is active, details appear here.'),
          const SizedBox(height: 16),
          FilledButton.tonal(onPressed: onRetry, child: const Text('Refresh')),
        ],
      ),
    );
  }
}
```

- [ ] **Step 4: Run the test — verify all pass**

Run: `cd clients_apps/ncda && flutter test test/features/home/widgets/renewal/shared_test.dart`
Expected: PASS — 3 tests green.

- [ ] **Step 5: Commit**

```bash
git add clients_apps/ncda/lib/features/home/widgets/renewal/_shared.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/shared_test.dart
git commit -m "feat(app/home): shared renewal card building blocks (data, header, pill, skeleton)"
git show --stat HEAD
```
Expected: 2 files changed.

---

### Task C2: Dispatcher (replacement `HomeMembershipOverviewCard`) + first variant (`status_stripe`, default)

**Files:**
- Create: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/status_stripe.dart`
- **Replace** `clients_apps/ncda/lib/features/home/widgets/home_membership_overview_card.dart` (full rewrite — dispatcher only)
- Create test: `clients_apps/ncda/test/features/home/widgets/renewal/variants/status_stripe_test.dart`
- Create test: `clients_apps/ncda/test/features/home/widgets/home_membership_overview_card_test.dart`

The dispatcher keeps the exact public class name + props so [home_page.dart](clients_apps/ncda/lib/features/home/view/home_page.dart) needs zero changes.

- [ ] **Step 1: Write the default variant**

Path: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/status_stripe.dart`

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:flutter/material.dart';

class StatusStripeVariant extends StatelessWidget {
  const StatusStripeVariant({required this.data, super.key});
  final RenewalCardData data;

  @override
  Widget build(BuildContext context) {
    return RenewalCardShell(
      padding: EdgeInsets.zero,
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(
              width: 6,
              decoration: BoxDecoration(
                color: data.statusLevel.color,
                borderRadius: const BorderRadius.only(
                  topLeft: Radius.circular(20),
                  bottomLeft: Radius.circular(20),
                ),
              ),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Flexible(
                          child: RenewalSharedHeader(greeting: data.greeting),
                        ),
                        const SizedBox(width: 12),
                        RenewalStatusPill(
                          level: data.statusLevel,
                          label: data.statusLabel,
                        ),
                      ],
                    ),
                    if (data.isInGrace &&
                        (data.graceDaysRemaining ?? 99) <= 15) ...[
                      const SizedBox(height: 10),
                      RenewalGracePeriodBanner(
                        daysRemaining: data.graceDaysRemaining ?? 0,
                      ),
                    ],
                    const SizedBox(height: 16),
                    Text(
                      _heroLine(),
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                    ),
                    const SizedBox(height: 16),
                    _Row(label: data.membershipTypeLabel, value: data.membershipTypeValue),
                    const SizedBox(height: 10),
                    _Row(label: data.membershipCodeLabel, value: data.membershipCodeValue),
                    const SizedBox(height: 10),
                    _Row(label: data.renewalDateLabel, value: data.renewalDateValue),
                    if (data.showRenewButton && data.onRenew != null) ...[
                      const SizedBox(height: 16),
                      RenewalRenewButton(
                        label: data.renewButtonLabel,
                        icon: data.renewButtonIcon,
                        onRenew: data.onRenew!,
                      ),
                    ],
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  String _heroLine() {
    final days = data.daysRemaining;
    if (days == null) return data.renewalDateValue;
    if (days <= 0) return 'Expired ${data.renewalDateValue}';
    return 'Expires ${data.renewalDateValue} · $days days remaining';
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 110,
          child: Text(
            label,
            style: theme.textTheme.labelMedium?.copyWith(
              color: theme.colorScheme.onSurfaceVariant,
              fontWeight: FontWeight.w600,
            ),
          ),
        ),
        Expanded(
          child: Text(
            value,
            style: theme.textTheme.bodyMedium
                ?.copyWith(fontWeight: FontWeight.w600),
          ),
        ),
      ],
    );
  }
}
```

- [ ] **Step 2: Write the dispatcher (replacing the old file)**

Open `clients_apps/ncda/lib/features/home/widgets/home_membership_overview_card.dart` and **replace the entire file** with:

```dart
import 'package:app/core/locale/models/app_locale.dart';
import 'package:app/core/platform/platform_config.dart';
import 'package:app/core/platform/platform_config_cubit.dart';
import 'package:app/features/home/bloc/home_overview_cubit.dart';
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:app/features/home/widgets/renewal/variants/status_stripe.dart';
import 'package:app/features/home/widgets/renewal/variants/progress_bar.dart';
import 'package:app/features/home/widgets/renewal/variants/stat_tiles.dart';
import 'package:app/features/home/widgets/renewal/variants/timeline_strip.dart';
import 'package:app/features/home/widgets/renewal/variants/premium_dark.dart';
import 'package:app/features/home/widgets/renewal/variants/compact_inline.dart';
import 'package:app/features/home/widgets/renewal/variants/document_style.dart';
import 'package:app/features/membership/models/membership_term.dart';
import 'package:app/l10n/l10n.dart';
import 'package:app/l10n/gen/app_localizations.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:intl/intl.dart';

/// Dispatcher widget — public API identical to the legacy single-variant
/// card. Picks one of 7 variants based on the active `PlatformConfigCubit`
/// state. Loading / empty / error are owned here (variant-agnostic).
class HomeMembershipOverviewCard extends StatelessWidget {
  const HomeMembershipOverviewCard({
    super.key,
    required this.state,
    required this.memberName,
    required this.locale,
    required this.onRetry,
    this.onRenew,
  });

  final HomeOverviewState state;
  final String memberName;
  final AppLocale locale;
  final VoidCallback onRetry;
  final VoidCallback? onRenew;

  @override
  Widget build(BuildContext context) {
    switch (state.status) {
      case HomeOverviewStatus.initial:
      case HomeOverviewStatus.loading:
        return const RenewalLoadingSkeleton();
      case HomeOverviewStatus.failure:
        return RenewalErrorCard(onRetry: onRetry);
      case HomeOverviewStatus.success:
        final term = state.term;
        if (term == null) {
          return RenewalEmptyCard(onRetry: onRetry);
        }

        final data = _composeData(context, term);
        final variant = context.watch<PlatformConfigCubit>()
            .state.config.renewalCardVariant;

        switch (variant) {
          case RenewalCardVariant.statusStripe:
            return StatusStripeVariant(data: data);
          case RenewalCardVariant.progressBar:
            return ProgressBarVariant(data: data);
          case RenewalCardVariant.statTiles:
            return StatTilesVariant(data: data);
          case RenewalCardVariant.timelineStrip:
            return TimelineStripVariant(data: data);
          case RenewalCardVariant.premiumDark:
            return PremiumDarkVariant(data: data);
          case RenewalCardVariant.compactInline:
            return CompactInlineVariant(data: data);
          case RenewalCardVariant.documentStyle:
            return DocumentStyleVariant(data: data);
        }
    }
  }

  RenewalCardData _composeData(BuildContext context, MembershipTerm term) {
    final l10n = context.l10n;
    final greeting = _resolveGreeting(l10n, state.period, memberName);
    final type = _resolveMembershipType(term, locale);
    final code = term.memberCode;
    final hasCode = code != null && code.isNotEmpty;
    final endDate = term.termEnd;
    final formattedDate = endDate == null
        ? '-'
        : DateFormat.yMMMMd(locale.languageCode).format(endDate.toLocal());

    final days = state.daysRemaining;
    final inGrace = state.isInGrace;
    final graceDays = state.graceDaysRemaining;

    final RenewalStatusLevel level;
    final String statusLabel;
    if (term.isExpired) {
      level = RenewalStatusLevel.expired;
      statusLabel = 'EXPIRED';
    } else if ((days != null && days <= 15) || (inGrace && (graceDays ?? 99) <= 15)) {
      level = RenewalStatusLevel.expiresSoon;
      statusLabel = 'EXPIRES SOON';
    } else {
      level = RenewalStatusLevel.active;
      statusLabel = 'ACTIVE';
    }

    final showButton = onRenew != null &&
        (term.isExpired ||
            (inGrace && (graceDays ?? 99) <= 15) ||
            (days != null && days <= 15));

    return RenewalCardData(
      greeting: greeting,
      membershipTypeLabel: l10n.homeMembershipTypeLabel,
      membershipTypeValue: type,
      membershipCodeLabel: l10n.homeMembershipCodeLabel,
      membershipCodeValue: hasCode ? code : l10n.homeMembershipCodePending,
      renewalDateLabel: l10n.homeRenewalDateLabel,
      renewalDateValue: formattedDate,
      daysRemaining: days,
      progress: (state.progress ?? 0).clamp(0.0, 1.0),
      term: term,
      isInGrace: inGrace,
      graceDaysRemaining: graceDays,
      statusLevel: level,
      statusLabel: statusLabel,
      onRenew: onRenew,
      showRenewButton: showButton,
      renewButtonLabel: inGrace ? 'Pay Now' : 'Renew Membership',
      renewButtonIcon:
          inGrace ? Icons.payment_outlined : Icons.autorenew_rounded,
    );
  }

  static String _resolveGreeting(
    AppLocalizations l10n,
    GreetingPeriod period,
    String memberName,
  ) {
    final name = memberName.isEmpty ? l10n.homeGreetingFallback : memberName;
    switch (period) {
      case GreetingPeriod.morning:
        return l10n.homeGreetingMorning(name);
      case GreetingPeriod.afternoon:
        return l10n.homeGreetingAfternoon(name);
      case GreetingPeriod.evening:
        return l10n.homeGreetingEvening(name);
      case GreetingPeriod.night:
        return l10n.homeGreetingNight(name);
    }
  }

  static String _resolveMembershipType(MembershipTerm term, AppLocale locale) {
    if (locale == AppLocale.nepali && term.membershipType.nameNe.isNotEmpty) {
      return term.membershipType.nameNe;
    }
    if (term.membershipType.nameEn.isNotEmpty) return term.membershipType.nameEn;
    if (term.membershipType.name.isNotEmpty) return term.membershipType.name;
    return '-';
  }
}
```

- [ ] **Step 3: Create 6 placeholder stubs for the other variants**

Each variant file must exist for the dispatcher imports to compile. Create these 6 files with a temporary fallback body (`StatusStripeVariant(data: data)`). They'll be filled in starting Task C3.

Path: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/progress_bar.dart`

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:app/features/home/widgets/renewal/variants/status_stripe.dart';
import 'package:flutter/material.dart';

class ProgressBarVariant extends StatelessWidget {
  const ProgressBarVariant({required this.data, super.key});
  final RenewalCardData data;
  @override
  Widget build(BuildContext context) => StatusStripeVariant(data: data); // placeholder
}
```

Repeat the same skeleton substituting the class names for the other 5: `StatTilesVariant`, `TimelineStripVariant`, `PremiumDarkVariant`, `CompactInlineVariant`, `DocumentStyleVariant`. (Filename = snake_case of the class name.) Each placeholder returns `StatusStripeVariant(data: data)` until its dedicated task fills it in.

- [ ] **Step 4: Write a golden test for `status_stripe` at sm/md/lg**

The dispatcher integration test (covering all 7 variants + skeleton/error/empty states) lands in Task C9. For this task, the variant's own golden test is the compile guard for the dispatcher.

Path: `clients_apps/ncda/test/features/home/widgets/renewal/variants/status_stripe_test.dart`

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:app/features/home/widgets/renewal/variants/status_stripe.dart';
import 'package:app/features/membership/models/membership_term.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:golden_toolkit/golden_toolkit.dart';

RenewalCardData _fixtureActive() {
  final term = MembershipTerm.placeholder(); // adjust to project's factory
  return RenewalCardData(
    greeting: 'Good morning, Ramesh',
    membershipTypeLabel: 'Type',
    membershipTypeValue: 'Board · Code 050',
    membershipCodeLabel: 'Code',
    membershipCodeValue: 'OMS-2025-011',
    renewalDateLabel: 'Renewal',
    renewalDateValue: 'January 11, 2027',
    daysRemaining: 127,
    progress: 0.65,
    term: term,
    isInGrace: false,
    graceDaysRemaining: null,
    statusLevel: RenewalStatusLevel.active,
    statusLabel: 'ACTIVE',
    onRenew: () {},
    showRenewButton: false,
    renewButtonLabel: 'Renew Membership',
    renewButtonIcon: Icons.autorenew_rounded,
  );
}

void main() {
  testGoldens('StatusStripeVariant — active', (tester) async {
    final builder = DeviceBuilder()
      ..overrideDevicesForAllScenarios(
          devices: [Device.phone, Device.tabletPortrait])
      ..addScenario(
        widget: Padding(
          padding: const EdgeInsets.all(16),
          child: StatusStripeVariant(data: _fixtureActive()),
        ),
        name: 'active',
      );

    await tester.pumpDeviceBuilder(builder);
    await screenMatchesGolden(tester, 'status_stripe_active');
  });
}
```

(If `MembershipTerm.placeholder()` doesn't exist in the project, replace with the project's actual factory or a minimal stub — search for existing `MembershipTerm` test usage with `grep -rn "MembershipTerm(" clients_apps/ncda/test`.)

- [ ] **Step 5: Generate the golden + run all tests**

Run:
```
cd clients_apps/ncda
flutter test --update-goldens test/features/home/widgets/renewal/variants/status_stripe_test.dart
flutter test
```
Expected: all tests pass; one new file under `test/features/home/widgets/renewal/variants/goldens/status_stripe_active.png`.

- [ ] **Step 6: Commit**

```bash
git add clients_apps/ncda/lib/features/home/widgets/renewal/variants/ \
        clients_apps/ncda/lib/features/home/widgets/home_membership_overview_card.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/status_stripe_test.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/goldens
git commit -m "feat(app/home): variant dispatcher + status_stripe variant (default)"
git show --stat HEAD
```
Expected: ~11 files changed (1 dispatcher, 7 variant files, 1 test, 1 golden, plus the deleted skeleton legacy code that lived in the old dispatcher file).

---

### Task C3: `progress_bar` variant (A)

**Files:**
- Modify: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/progress_bar.dart`
- Create test: `clients_apps/ncda/test/features/home/widgets/renewal/variants/progress_bar_test.dart`

- [ ] **Step 1: Implement the variant**

Open `clients_apps/ncda/lib/features/home/widgets/renewal/variants/progress_bar.dart` and **replace the placeholder** with:

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:flutter/material.dart';

class ProgressBarVariant extends StatelessWidget {
  const ProgressBarVariant({required this.data, super.key});
  final RenewalCardData data;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return RenewalCardShell(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Flexible(child: RenewalSharedHeader(greeting: data.greeting)),
              const SizedBox(width: 12),
              RenewalStatusPill(level: data.statusLevel, label: data.statusLabel),
            ],
          ),
          const SizedBox(height: 16),
          Text(
            data.daysRemaining == null
                ? '-'
                : '${data.daysRemaining} days left',
            style: theme.textTheme.headlineMedium?.copyWith(
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 10),
          ClipRRect(
            borderRadius: BorderRadius.circular(2),
            child: LinearProgressIndicator(
              value: data.progress,
              minHeight: 4,
              backgroundColor: Colors.grey.shade200,
              valueColor: AlwaysStoppedAnimation(data.statusLevel.color),
            ),
          ),
          const SizedBox(height: 18),
          GridView.count(
            crossAxisCount: 2,
            mainAxisSpacing: 12,
            crossAxisSpacing: 12,
            childAspectRatio: 3.4,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            children: [
              _Cell(label: data.membershipTypeLabel, value: data.membershipTypeValue),
              _Cell(label: data.membershipCodeLabel, value: data.membershipCodeValue),
              _Cell(label: data.renewalDateLabel, value: data.renewalDateValue),
              if (data.isInGrace && (data.graceDaysRemaining ?? 99) <= 15)
                _Cell(label: 'Payment due', value: '${data.graceDaysRemaining ?? 0} days'),
            ],
          ),
          if (data.showRenewButton && data.onRenew != null) ...[
            const SizedBox(height: 16),
            RenewalRenewButton(
              label: data.renewButtonLabel,
              icon: data.renewButtonIcon,
              onRenew: data.onRenew!,
            ),
          ],
        ],
      ),
    );
  }
}

class _Cell extends StatelessWidget {
  const _Cell({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Text(
          label,
          style: theme.textTheme.labelSmall?.copyWith(
            color: theme.colorScheme.onSurfaceVariant,
            fontWeight: FontWeight.w600,
          ),
        ),
        Text(
          value,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: theme.textTheme.bodyMedium?.copyWith(
            fontWeight: FontWeight.w700,
          ),
        ),
      ],
    );
  }
}
```

- [ ] **Step 2: Golden test (template for the remaining 5 variants — full body, no shortcuts)**

Path: `clients_apps/ncda/test/features/home/widgets/renewal/variants/progress_bar_test.dart`

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:app/features/home/widgets/renewal/variants/progress_bar.dart';
import 'package:app/features/membership/models/membership_term.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:golden_toolkit/golden_toolkit.dart';

RenewalCardData _fixture() {
  final term = MembershipTerm.placeholder(); // adapt to project factory
  return RenewalCardData(
    greeting: 'Good morning, Ramesh',
    membershipTypeLabel: 'Type',
    membershipTypeValue: 'Board · Code 050',
    membershipCodeLabel: 'Code',
    membershipCodeValue: 'OMS-2025-011',
    renewalDateLabel: 'Renewal',
    renewalDateValue: 'January 11, 2027',
    daysRemaining: 127,
    progress: 0.65,
    term: term,
    isInGrace: false,
    graceDaysRemaining: null,
    statusLevel: RenewalStatusLevel.active,
    statusLabel: 'ACTIVE',
    onRenew: () {},
    showRenewButton: false,
    renewButtonLabel: 'Renew Membership',
    renewButtonIcon: Icons.autorenew_rounded,
  );
}

void main() {
  testGoldens('ProgressBarVariant — active', (tester) async {
    final builder = DeviceBuilder()
      ..overrideDevicesForAllScenarios(
          devices: [Device.phone, Device.tabletPortrait])
      ..addScenario(
        widget: Padding(
          padding: const EdgeInsets.all(16),
          child: ProgressBarVariant(data: _fixture()),
        ),
        name: 'active',
      );

    await tester.pumpDeviceBuilder(builder);
    await screenMatchesGolden(tester, 'progress_bar_active');
  });
}
```

**This file is the template** that Tasks C4–C8 clone via `cp` + `sed`. Keep `_fixture()` fully populated here so the clones inherit a working fixture without any "paste from another file" step.

- [ ] **Step 3: Generate the golden + test**

Run:
```
cd clients_apps/ncda
flutter test --update-goldens test/features/home/widgets/renewal/variants/progress_bar_test.dart
flutter test test/features/home/widgets/renewal/variants/progress_bar_test.dart
```
Expected: pass; new golden saved.

- [ ] **Step 4: Commit**

```bash
git add clients_apps/ncda/lib/features/home/widgets/renewal/variants/progress_bar.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/progress_bar_test.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/goldens/progress_bar_active.png
git commit -m "feat(app/home): progress_bar variant (A — horizontal progress)"
git show --stat HEAD
```
Expected: 3 files changed.

---

### Task C4: `stat_tiles` variant (B — minimal)

**Files:**
- Modify: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/stat_tiles.dart`
- Create test: `clients_apps/ncda/test/features/home/widgets/renewal/variants/stat_tiles_test.dart`

- [ ] **Step 1: Implement the variant (replace placeholder)**

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:flutter/material.dart';

class StatTilesVariant extends StatelessWidget {
  const StatTilesVariant({required this.data, super.key});
  final RenewalCardData data;

  @override
  Widget build(BuildContext context) {
    return RenewalCardShell(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Flexible(child: RenewalSharedHeader(greeting: data.greeting)),
              const SizedBox(width: 12),
              RenewalStatusPill(level: data.statusLevel, label: data.statusLabel),
            ],
          ),
          if (data.isInGrace && (data.graceDaysRemaining ?? 99) <= 15) ...[
            const SizedBox(height: 10),
            RenewalGracePeriodBanner(daysRemaining: data.graceDaysRemaining ?? 0),
          ],
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: _Tile(
                  primary: data.daysRemaining?.toString() ?? '-',
                  caption: 'Days left',
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _Tile(
                  primary: data.membershipTypeValue,
                  caption: data.membershipTypeLabel,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _Tile(
                  primary: data.membershipCodeValue,
                  caption: data.membershipCodeLabel,
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          Text(
            'Valid through ${data.renewalDateValue}',
            style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                ),
          ),
          if (data.showRenewButton && data.onRenew != null) ...[
            const SizedBox(height: 16),
            RenewalRenewButton(
              label: data.renewButtonLabel,
              icon: data.renewButtonIcon,
              onRenew: data.onRenew!,
            ),
          ],
        ],
      ),
    );
  }
}

class _Tile extends StatelessWidget {
  const _Tile({required this.primary, required this.caption});
  final String primary;
  final String caption;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.grey.shade50,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: Colors.grey.shade200),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            primary,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.titleMedium?.copyWith(
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            caption,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.labelSmall?.copyWith(
              color: theme.colorScheme.onSurfaceVariant,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}
```

- [ ] **Step 2: Create the golden test by cloning progress_bar_test.dart**

```bash
cd clients_apps/ncda
cp test/features/home/widgets/renewal/variants/progress_bar_test.dart \
   test/features/home/widgets/renewal/variants/stat_tiles_test.dart
sed -i 's/progress_bar/stat_tiles/g; s/ProgressBarVariant/StatTilesVariant/g' \
   test/features/home/widgets/renewal/variants/stat_tiles_test.dart
```

Verify the test file compiles and the swapped name is `StatTilesVariant`:

```
flutter analyze test/features/home/widgets/renewal/variants/stat_tiles_test.dart
```
Expected: no errors.

- [ ] **Step 3: Generate the golden + run the test**

```
flutter test --update-goldens test/features/home/widgets/renewal/variants/stat_tiles_test.dart
flutter test test/features/home/widgets/renewal/variants/stat_tiles_test.dart
```
Expected: pass; new golden at `test/features/home/widgets/renewal/variants/goldens/stat_tiles_active.png`.

- [ ] **Step 4: Commit**

```bash
git add clients_apps/ncda/lib/features/home/widgets/renewal/variants/stat_tiles.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/stat_tiles_test.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/goldens/stat_tiles_active.png
git commit -m "feat(app/home): stat_tiles variant (B — minimal, no chart)"
git show --stat HEAD
```

---

### Task C5: `timeline_strip` variant (D — milestones)

**Files:**
- Modify: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/timeline_strip.dart`
- Create test: `clients_apps/ncda/test/features/home/widgets/renewal/variants/timeline_strip_test.dart`

- [ ] **Step 1: Implement (replace placeholder)**

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:flutter/material.dart';

class TimelineStripVariant extends StatelessWidget {
  const TimelineStripVariant({required this.data, super.key});
  final RenewalCardData data;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final progress = data.progress.clamp(0.0, 1.0);

    return RenewalCardShell(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Flexible(child: RenewalSharedHeader(greeting: data.greeting)),
              const SizedBox(width: 12),
              RenewalStatusPill(level: data.statusLevel, label: data.statusLabel),
            ],
          ),
          const SizedBox(height: 18),
          LayoutBuilder(
            builder: (context, c) {
              final w = c.maxWidth;
              final markerX = (w - 16) * progress;
              return SizedBox(
                height: 38,
                child: Stack(
                  children: [
                    Positioned(
                      top: 18,
                      left: 4,
                      right: 4,
                      child: Container(
                          height: 2, color: Colors.grey.shade300),
                    ),
                    // Start marker (square, never circle)
                    Positioned(
                      left: 0,
                      top: 14,
                      child: Container(
                          width: 8, height: 10, color: Colors.grey.shade500),
                    ),
                    // Today marker (filled square, colored)
                    Positioned(
                      left: markerX,
                      top: 10,
                      child: Container(
                        width: 10,
                        height: 18,
                        decoration: BoxDecoration(
                          color: data.statusLevel.color,
                          borderRadius: BorderRadius.circular(2),
                        ),
                      ),
                    ),
                    // End marker
                    Positioned(
                      right: 0,
                      top: 14,
                      child: Container(
                          width: 8, height: 10, color: Colors.grey.shade500),
                    ),
                  ],
                ),
              );
            },
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              Expanded(
                child: Text('Term start',
                    style: theme.textTheme.labelSmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    )),
              ),
              Expanded(
                child: Text('Today',
                    textAlign: TextAlign.center,
                    style: theme.textTheme.labelSmall?.copyWith(
                      color: data.statusLevel.color,
                      fontWeight: FontWeight.w700,
                    )),
              ),
              Expanded(
                child: Text('Expiry',
                    textAlign: TextAlign.right,
                    style: theme.textTheme.labelSmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    )),
              ),
            ],
          ),
          const SizedBox(height: 18),
          Text(
            data.daysRemaining == null
                ? data.renewalDateValue
                : '${data.daysRemaining} days remaining · expires ${data.renewalDateValue}',
            style: theme.textTheme.titleSmall?.copyWith(
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 10),
          _Row(label: data.membershipTypeLabel, value: data.membershipTypeValue),
          const SizedBox(height: 6),
          _Row(label: data.membershipCodeLabel, value: data.membershipCodeValue),
          if (data.showRenewButton && data.onRenew != null) ...[
            const SizedBox(height: 16),
            RenewalRenewButton(
              label: data.renewButtonLabel,
              icon: data.renewButtonIcon,
              onRenew: data.onRenew!,
            ),
          ],
        ],
      ),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Row(
      children: [
        SizedBox(
          width: 80,
          child: Text(label,
              style: theme.textTheme.labelSmall?.copyWith(
                color: theme.colorScheme.onSurfaceVariant,
              )),
        ),
        Expanded(
          child: Text(value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: theme.textTheme.bodyMedium
                  ?.copyWith(fontWeight: FontWeight.w600)),
        ),
      ],
    );
  }
}
```

- [ ] **Step 2: Create the golden test by cloning progress_bar_test.dart**

```bash
cd clients_apps/ncda
cp test/features/home/widgets/renewal/variants/progress_bar_test.dart \
   test/features/home/widgets/renewal/variants/timeline_strip_test.dart
sed -i 's/progress_bar/timeline_strip/g; s/ProgressBarVariant/TimelineStripVariant/g' \
   test/features/home/widgets/renewal/variants/timeline_strip_test.dart
flutter analyze test/features/home/widgets/renewal/variants/timeline_strip_test.dart
```

- [ ] **Step 3: Generate the golden + run the test**

```
flutter test --update-goldens test/features/home/widgets/renewal/variants/timeline_strip_test.dart
flutter test test/features/home/widgets/renewal/variants/timeline_strip_test.dart
```
Expected: pass; new golden file.

- [ ] **Step 4: Commit**

```bash
git add clients_apps/ncda/lib/features/home/widgets/renewal/variants/timeline_strip.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/timeline_strip_test.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/goldens/timeline_strip_active.png
git commit -m "feat(app/home): timeline_strip variant (D — milestones, no circles)"
git show --stat HEAD
```

---

### Task C6: `premium_dark` variant (E)

**Files:**
- Modify: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/premium_dark.dart`
- Create test: matching

- [ ] **Step 1: Implement (replace placeholder)**

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:flutter/material.dart';

class PremiumDarkVariant extends StatelessWidget {
  const PremiumDarkVariant({required this.data, super.key});
  final RenewalCardData data;

  @override
  Widget build(BuildContext context) {
    const charcoal = Color(0xFF111827);
    const accent = Color(0xFFD4AF37); // muted gold
    return Container(
      decoration: BoxDecoration(
        color: charcoal,
        borderRadius: BorderRadius.circular(20),
        boxShadow: const [
          BoxShadow(
            color: Color(0x33000000),
            blurRadius: 24,
            offset: Offset(0, 12),
          ),
        ],
      ),
      padding: const EdgeInsets.all(22),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'MEMBER',
                style: TextStyle(
                  color: accent,
                  fontSize: 11,
                  fontWeight: FontWeight.w800,
                  letterSpacing: 3,
                ),
              ),
              Text(
                data.statusLabel,
                style: TextStyle(
                  color: data.statusLevel == RenewalStatusLevel.expired
                      ? const Color(0xFFFCA5A5)
                      : Colors.white.withOpacity(0.65),
                  fontSize: 10,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 1.5,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            data.greeting,
            style: const TextStyle(
              color: Colors.white,
              fontFamily: 'serif',
              fontSize: 20,
              fontWeight: FontWeight.w700,
            ),
          ),
          Container(
            margin: const EdgeInsets.only(top: 10),
            width: 56,
            height: 2,
            color: accent,
          ),
          const SizedBox(height: 18),
          Text(
            data.daysRemaining == null
                ? data.renewalDateValue
                : '${data.daysRemaining} days · expires ${data.renewalDateValue}',
            style: const TextStyle(
              color: Colors.white,
              fontSize: 14,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 14),
          _DarkRow(
              label: data.membershipTypeLabel,
              value: data.membershipTypeValue),
          _DarkRow(
              label: data.membershipCodeLabel,
              value: data.membershipCodeValue),
          if (data.showRenewButton && data.onRenew != null) ...[
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                onPressed: data.onRenew,
                icon: Icon(data.renewButtonIcon, size: 18, color: accent),
                label: Text(
                  data.renewButtonLabel,
                  style: const TextStyle(color: Colors.white),
                ),
                style: OutlinedButton.styleFrom(
                  side: BorderSide(color: accent),
                  padding: const EdgeInsets.symmetric(vertical: 12),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _DarkRow extends StatelessWidget {
  const _DarkRow({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        children: [
          SizedBox(
            width: 90,
            child: Text(
              label.toUpperCase(),
              style: TextStyle(
                color: Colors.white.withOpacity(0.45),
                fontSize: 10,
                fontWeight: FontWeight.w700,
                letterSpacing: 1,
              ),
            ),
          ),
          Expanded(
            child: Text(
              value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 13,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
```

- [ ] **Step 2: Create the golden test by cloning progress_bar_test.dart**

```bash
cd clients_apps/ncda
cp test/features/home/widgets/renewal/variants/progress_bar_test.dart \
   test/features/home/widgets/renewal/variants/premium_dark_test.dart
sed -i 's/progress_bar/premium_dark/g; s/ProgressBarVariant/PremiumDarkVariant/g' \
   test/features/home/widgets/renewal/variants/premium_dark_test.dart
flutter analyze test/features/home/widgets/renewal/variants/premium_dark_test.dart
```

- [ ] **Step 3: Generate the golden + run the test**

```
flutter test --update-goldens test/features/home/widgets/renewal/variants/premium_dark_test.dart
flutter test test/features/home/widgets/renewal/variants/premium_dark_test.dart
```

- [ ] **Step 4: Commit**

```bash
git add clients_apps/ncda/lib/features/home/widgets/renewal/variants/premium_dark.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/premium_dark_test.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/goldens/premium_dark_active.png
git commit -m "feat(app/home): premium_dark variant (E — charcoal with gold accent)"
git show --stat HEAD
```

---

### Task C7: `compact_inline` variant (F)

**Files:**
- Modify: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/compact_inline.dart`
- Create test: matching

- [ ] **Step 1: Implement (replace placeholder)**

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:flutter/material.dart';

class CompactInlineVariant extends StatelessWidget {
  const CompactInlineVariant({required this.data, super.key});
  final RenewalCardData data;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final color = data.statusLevel.color;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: color.withOpacity(0.08),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: color.withOpacity(0.35)),
      ),
      child: Row(
        children: [
          Icon(
            data.statusLevel == RenewalStatusLevel.active
                ? Icons.verified_outlined
                : Icons.warning_amber_rounded,
            color: color,
            size: 20,
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              data.daysRemaining == null
                  ? 'Renewal: ${data.renewalDateValue}'
                  : '${data.statusLabel.toLowerCase().contains('expired') ? 'Expired' : 'Expires in'} '
                      '${data.daysRemaining} days · ${data.renewalDateValue}',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: theme.textTheme.bodyMedium?.copyWith(
                fontWeight: FontWeight.w600,
                color: color,
              ),
            ),
          ),
          if (data.showRenewButton && data.onRenew != null)
            TextButton(
              onPressed: data.onRenew,
              child: Text(
                data.renewButtonLabel,
                style: TextStyle(
                  fontWeight: FontWeight.w700,
                  color: color,
                ),
              ),
            ),
        ],
      ),
    );
  }
}
```

- [ ] **Step 2: Create the golden test by cloning progress_bar_test.dart**

```bash
cd clients_apps/ncda
cp test/features/home/widgets/renewal/variants/progress_bar_test.dart \
   test/features/home/widgets/renewal/variants/compact_inline_test.dart
sed -i 's/progress_bar/compact_inline/g; s/ProgressBarVariant/CompactInlineVariant/g' \
   test/features/home/widgets/renewal/variants/compact_inline_test.dart
flutter analyze test/features/home/widgets/renewal/variants/compact_inline_test.dart
```

- [ ] **Step 3: Generate the golden + run the test**

```
flutter test --update-goldens test/features/home/widgets/renewal/variants/compact_inline_test.dart
flutter test test/features/home/widgets/renewal/variants/compact_inline_test.dart
```

- [ ] **Step 4: Commit**

```bash
git add clients_apps/ncda/lib/features/home/widgets/renewal/variants/compact_inline.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/compact_inline_test.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/goldens/compact_inline_active.png
git commit -m "feat(app/home): compact_inline variant (F — single-row banner)"
git show --stat HEAD
```

---

### Task C8: `document_style` variant (G — certificate)

**Files:**
- Modify: `clients_apps/ncda/lib/features/home/widgets/renewal/variants/document_style.dart`
- Create test: matching

- [ ] **Step 1: Implement (replace placeholder)**

```dart
import 'package:app/features/home/widgets/renewal/_shared.dart';
import 'package:flutter/material.dart';

class DocumentStyleVariant extends StatelessWidget {
  const DocumentStyleVariant({required this.data, super.key});
  final RenewalCardData data;

  @override
  Widget build(BuildContext context) {
    const paper = Color(0xFFFDFBF3);
    const ink = Color(0xFF3F2E14);
    const accent = Color(0xFFA16207);

    return Container(
      decoration: BoxDecoration(
        color: paper,
        borderRadius: BorderRadius.circular(4),
        border: Border.all(color: const Color(0xFFE9DEB6)),
        boxShadow: const [
          BoxShadow(
            color: Color(0x14000000),
            blurRadius: 18,
            offset: Offset(0, 8),
          ),
        ],
      ),
      padding: const EdgeInsets.fromLTRB(22, 22, 22, 18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'CERTIFICATE OF MEMBERSHIP',
                style: TextStyle(
                  color: accent,
                  fontSize: 10,
                  fontWeight: FontWeight.w800,
                  letterSpacing: 2,
                  fontFamily: 'serif',
                ),
              ),
              _Stamp(label: data.statusLabel, color: accent),
            ],
          ),
          const SizedBox(height: 18),
          Text(
            data.greeting.replaceAll(RegExp(r'^Good \w+, '), ''),
            style: const TextStyle(
              color: ink,
              fontFamily: 'serif',
              fontSize: 22,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 6),
          Container(width: 80, height: 1, color: accent.withOpacity(0.5)),
          const SizedBox(height: 16),
          _Line(label: data.membershipTypeLabel, value: data.membershipTypeValue, ink: ink),
          const SizedBox(height: 8),
          _Line(label: data.membershipCodeLabel, value: data.membershipCodeValue, ink: ink),
          const SizedBox(height: 8),
          _Line(
              label: 'VALID THROUGH',
              value: data.renewalDateValue,
              ink: ink,
              uppercase: true),
          if (data.showRenewButton && data.onRenew != null) ...[
            const SizedBox(height: 18),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton(
                onPressed: data.onRenew,
                style: OutlinedButton.styleFrom(
                  foregroundColor: accent,
                  side: BorderSide(color: accent),
                  padding: const EdgeInsets.symmetric(vertical: 12),
                ),
                child: Text(data.renewButtonLabel.toUpperCase()),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _Stamp extends StatelessWidget {
  const _Stamp({required this.label, required this.color});
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Transform.rotate(
      angle: -0.12,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
        decoration: BoxDecoration(
          color: color.withOpacity(0.06),
          border: Border.all(color: color, width: 1.4),
          borderRadius: BorderRadius.circular(2),
        ),
        child: Text(
          label,
          style: TextStyle(
            color: color,
            fontSize: 9,
            fontWeight: FontWeight.w800,
            letterSpacing: 1.2,
          ),
        ),
      ),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line({
    required this.label,
    required this.value,
    required this.ink,
    this.uppercase = false,
  });
  final String label;
  final String value;
  final Color ink;
  final bool uppercase;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        SizedBox(
          width: 110,
          child: Text(
            uppercase ? label.toUpperCase() : label,
            style: TextStyle(
              color: ink.withOpacity(0.6),
              fontSize: 10,
              fontWeight: FontWeight.w700,
              letterSpacing: 1,
            ),
          ),
        ),
        Expanded(
          child: Text(
            value,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              color: ink,
              fontSize: 13,
              fontWeight: FontWeight.w600,
            ),
          ),
        ),
      ],
    );
  }
}
```

- [ ] **Step 2: Create the golden test by cloning progress_bar_test.dart**

```bash
cd clients_apps/ncda
cp test/features/home/widgets/renewal/variants/progress_bar_test.dart \
   test/features/home/widgets/renewal/variants/document_style_test.dart
sed -i 's/progress_bar/document_style/g; s/ProgressBarVariant/DocumentStyleVariant/g' \
   test/features/home/widgets/renewal/variants/document_style_test.dart
flutter analyze test/features/home/widgets/renewal/variants/document_style_test.dart
```

- [ ] **Step 3: Generate the golden + run the test**

```
flutter test --update-goldens test/features/home/widgets/renewal/variants/document_style_test.dart
flutter test test/features/home/widgets/renewal/variants/document_style_test.dart
```

- [ ] **Step 4: Commit**

```bash
git add clients_apps/ncda/lib/features/home/widgets/renewal/variants/document_style.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/document_style_test.dart \
        clients_apps/ncda/test/features/home/widgets/renewal/variants/goldens/document_style_active.png
git commit -m "feat(app/home): document_style variant (G — certificate aesthetic)"
git show --stat HEAD
```

---

### Task C9: Dispatcher integration test (covering all variants + non-success states)

**Files:**
- Create: `clients_apps/ncda/test/features/home/widgets/home_membership_overview_card_test.dart`

- [ ] **Step 1: Write the dispatcher test**

The test renders the dispatcher with a fake `PlatformConfigCubit` and asserts the right variant class appears. The fixture builder for `HomeOverviewState` should mirror what the variant tests already do.

```dart
import 'package:app/core/locale/models/app_locale.dart';
import 'package:app/core/platform/platform_config.dart';
import 'package:app/core/platform/platform_config_cubit.dart';
import 'package:app/features/home/bloc/home_overview_cubit.dart';
import 'package:app/features/home/widgets/home_membership_overview_card.dart';
import 'package:app/features/home/widgets/renewal/variants/status_stripe.dart';
import 'package:app/features/home/widgets/renewal/variants/progress_bar.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeCubit extends Cubit<PlatformConfigState> implements PlatformConfigCubit {
  _FakeCubit(RenewalCardVariant variant)
      : super(PlatformConfigState(
          config: PlatformConfig(
            tenantSlug: 'ncda',
            schemaVersion: 1,
            renewalCardVariant: variant,
          ),
          status: PlatformConfigStatus.refreshed,
        ));
  @override
  Future<void> bootstrap() async {}
}

void main() {
  testWidgets('renders StatusStripeVariant when config says status_stripe',
      (tester) async {
    await _pump(tester, RenewalCardVariant.statusStripe);
    expect(find.byType(StatusStripeVariant), findsOneWidget);
    expect(find.byType(ProgressBarVariant), findsNothing);
  });

  testWidgets('renders ProgressBarVariant when config says progress_bar',
      (tester) async {
    await _pump(tester, RenewalCardVariant.progressBar);
    expect(find.byType(ProgressBarVariant), findsOneWidget);
    expect(find.byType(StatusStripeVariant), findsNothing);
  });

  testWidgets('renders skeleton during loading', (tester) async {
    await _pump(tester, RenewalCardVariant.statusStripe,
        status: HomeOverviewStatus.loading);
    // Skeleton has no variant — just assert variant widgets are absent.
    expect(find.byType(StatusStripeVariant), findsNothing);
    expect(find.byType(ProgressBarVariant), findsNothing);
  });
}

Future<void> _pump(
  WidgetTester tester,
  RenewalCardVariant variant, {
  HomeOverviewStatus status = HomeOverviewStatus.success,
}) async {
  // Build a minimal HomeOverviewState fixture matching project conventions —
  // adapt to actual constructor in HomeOverviewCubit.
  final state = HomeOverviewState(
    status: status,
    // Fill remaining required fields based on the real constructor.
  );

  await tester.pumpWidget(
    MaterialApp(
      home: BlocProvider<PlatformConfigCubit>.value(
        value: _FakeCubit(variant),
        child: Scaffold(
          body: HomeMembershipOverviewCard(
            state: state,
            memberName: 'Ramesh',
            locale: AppLocale.english,
            onRetry: () {},
          ),
        ),
      ),
    ),
  );
}
```

(Adapt the `HomeOverviewState` constructor call to the real one — see `clients_apps/ncda/lib/features/home/bloc/home_overview_cubit.dart`.)

- [ ] **Step 2: Run all tests**

Run: `cd clients_apps/ncda && flutter test`
Expected: full suite passes.

- [ ] **Step 3: Commit**

```bash
git add clients_apps/ncda/test/features/home/widgets/home_membership_overview_card_test.dart
git commit -m "test(app/home): dispatcher integration tests covering all variants"
git show --stat HEAD
```
Expected: 1 file changed.

---

## Section D — NAMF → NCDA You-page port

### Task D1: Add `gal` dependency

**Files:**
- Modify: `clients_apps/ncda/pubspec.yaml` / `pubspec.lock`

- [ ] **Step 1: Match the NAMF version exactly**

Run: `grep "^  gal:" clients_apps/NAMF/pubspec.yaml`
Note the exact version constraint, e.g. `gal: ^2.3.0`.

- [ ] **Step 2: Add to NCDA pubspec.yaml**

In `clients_apps/ncda/pubspec.yaml`, under `dependencies:`, add the line (preserve alphabetical sort if used):

```yaml
  gal: ^2.3.0
```

(Replace the version with the one observed in NAMF.)

- [ ] **Step 3: Sync platform manifests**

Run: `cd clients_apps/ncda && flutter pub get`
Expected: lockfile updates, no errors.

The `gal` package needs platform permission declarations. Mirror NAMF's existing entries:

```
diff -u clients_apps/NAMF/ios/Runner/Info.plist clients_apps/ncda/ios/Runner/Info.plist
diff -u clients_apps/NAMF/android/app/src/main/AndroidManifest.xml clients_apps/ncda/android/app/src/main/AndroidManifest.xml
```

Copy the photo-permission keys (look for `NSPhotoLibraryAddUsageDescription` on iOS and `WRITE_EXTERNAL_STORAGE` / no-op on modern Android) verbatim into NCDA.

- [ ] **Step 4: Commit**

```bash
git add clients_apps/ncda/pubspec.yaml clients_apps/ncda/pubspec.lock \
        clients_apps/ncda/ios/Runner/Info.plist \
        clients_apps/ncda/android/app/src/main/AndroidManifest.xml
git commit -m "feat(app): add gal dep + photo permission entries (for ID card download)"
git show --stat HEAD
```

---

### Task D2: Port `captureIdCardImages` helper + `_CardBackBody` refactor

**Files:**
- Modify: `clients_apps/ncda/lib/features/you/widgets/profile_id_card.dart`

- [ ] **Step 1: Add missing imports at the top of the file**

Open NCDA's `profile_id_card.dart`. Ensure these imports are present at the top (some already are):

```dart
import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:app/core/theme/app_colors.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
```

- [ ] **Step 2: Split `_CardBack` to expose `_CardBackBody`**

Find the existing `_CardBack` class (which currently does the back rendering wrapped in `Transform.rotate(angle: math.pi)`). Replace it with two classes:

```dart
class _CardBack extends StatelessWidget {
  const _CardBack({required this.data});
  final ProfileIdCardData data;

  @override
  Widget build(BuildContext context) {
    return Transform(
      alignment: Alignment.center,
      transform: Matrix4.identity()..rotateY(math.pi),
      child: _CardBackBody(data: data),
    );
  }
}

class _CardBackBody extends StatelessWidget {
  const _CardBackBody({required this.data});
  final ProfileIdCardData data;

  @override
  Widget build(BuildContext context) {
    // PASTE the body that was previously inside _CardBack here (the
    // Container -> Stack -> ... layout), but without the Transform wrap.
    // Copy verbatim from NAMF's profile_id_card.dart lines 434-590.
  }
}
```

Reference: `clients_apps/NAMF/lib/features/you/widgets/profile_id_card.dart` lines 416-590.

- [ ] **Step 3: Append the `captureIdCardImages` helper at the end of the file**

Append after the `_QrCodePainter` class:

```dart
/// Captures the front and back of the ID card as PNG byte buffers.
Future<({Uint8List front, Uint8List back})> captureIdCardImages(
  BuildContext context,
  ProfileIdCardData data, {
  double pixelRatio = 3.0,
}) async {
  final overlay = Overlay.of(context);
  final frontKey = GlobalKey();
  final backKey = GlobalKey();

  final entry = OverlayEntry(
    builder: (_) {
      return Positioned(
        left: -10000,
        top: -10000,
        child: Material(
          type: MaterialType.transparency,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              RepaintBoundary(key: frontKey, child: _CardFront(data: data)),
              const SizedBox(height: 10),
              RepaintBoundary(key: backKey, child: _CardBackBody(data: data)),
            ],
          ),
        ),
      );
    },
  );

  overlay.insert(entry);

  try {
    await WidgetsBinding.instance.endOfFrame;
    await WidgetsBinding.instance.endOfFrame;

    final frontBoundary =
        frontKey.currentContext!.findRenderObject()! as RenderRepaintBoundary;
    final backBoundary =
        backKey.currentContext!.findRenderObject()! as RenderRepaintBoundary;

    final frontImage = await frontBoundary.toImage(pixelRatio: pixelRatio);
    final backImage = await backBoundary.toImage(pixelRatio: pixelRatio);

    final frontByteData =
        await frontImage.toByteData(format: ui.ImageByteFormat.png);
    final backByteData =
        await backImage.toByteData(format: ui.ImageByteFormat.png);

    if (frontByteData == null || backByteData == null) {
      throw StateError('Could not encode card image to PNG.');
    }

    return (
      front: frontByteData.buffer.asUint8List(),
      back: backByteData.buffer.asUint8List(),
    );
  } finally {
    entry.remove();
  }
}
```

- [ ] **Step 4: Compile-check**

Run: `cd clients_apps/ncda && flutter analyze lib/features/you/widgets/profile_id_card.dart`
Expected: no errors.

- [ ] **Step 5: Commit**

```bash
git add clients_apps/ncda/lib/features/you/widgets/profile_id_card.dart
git commit -m "feat(app/you): port captureIdCardImages helper + _CardBackBody split from NAMF"
git show --stat HEAD
```
Expected: 1 file changed.

---

### Task D3: Port `YouOverviewCubit` + state

**Files:**
- Create: `clients_apps/ncda/lib/features/you/bloc/you_overview_cubit.dart`
- Create: `clients_apps/ncda/lib/features/you/bloc/you_overview_state.dart`

- [ ] **Step 1: Copy from NAMF**

```bash
cp clients_apps/NAMF/lib/features/you/bloc/you_overview_cubit.dart \
   clients_apps/ncda/lib/features/you/bloc/you_overview_cubit.dart
cp clients_apps/NAMF/lib/features/you/bloc/you_overview_state.dart \
   clients_apps/ncda/lib/features/you/bloc/you_overview_state.dart
```

- [ ] **Step 2: Verify imports compile**

Run: `cd clients_apps/ncda && flutter analyze lib/features/you/bloc/`
Expected: no errors. If any imports reference NAMF-specific paths, replace with NCDA equivalents (the imports use `package:app/...` and both apps use `app` as their package name — so usually no edit needed).

- [ ] **Step 3: Commit (no functional change yet — view doesn't use these)**

```bash
git add clients_apps/ncda/lib/features/you/bloc/you_overview_cubit.dart \
        clients_apps/ncda/lib/features/you/bloc/you_overview_state.dart
git commit -m "feat(app/you): port YouOverviewCubit + state from NAMF"
git show --stat HEAD
```

---

### Task D4: Rewrite `you_page.dart` to use real data

**Files:**
- Replace: `clients_apps/ncda/lib/features/you/view/you_page.dart`

- [ ] **Step 1: Copy from NAMF as starting point**

```bash
cp clients_apps/NAMF/lib/features/you/view/you_page.dart \
   clients_apps/ncda/lib/features/you/view/you_page.dart
```

- [ ] **Step 2: Verify the file compiles**

Run: `cd clients_apps/ncda && flutter analyze lib/features/you/view/you_page.dart`
Expected: most errors are gone. Any failures: the import for `you_overview_cubit.dart` and the 3 repos should already resolve since NCDA has them all.

- [ ] **Step 3: Delete obsolete bloc/cubit files**

```bash
rm clients_apps/ncda/lib/features/you/bloc/you_bloc.dart
rm clients_apps/ncda/lib/features/you/bloc/you_event.dart
rm clients_apps/ncda/lib/features/you/bloc/you_state.dart
rm clients_apps/ncda/lib/features/you/bloc/you_preview_cubit.dart
```

- [ ] **Step 4: Update barrel exports**

In `clients_apps/ncda/lib/features/you/you.dart`, remove exports for the deleted files and add the new ones. Diff against NAMF's `you.dart` for the canonical shape:

```bash
diff -u clients_apps/NAMF/lib/features/you/you.dart \
        clients_apps/ncda/lib/features/you/you.dart
```

- [ ] **Step 5: Run analyze + tests**

Run: `cd clients_apps/ncda && flutter analyze && flutter test`
Expected: clean analysis, all existing You-page tests either pass or fail predictably (if any test depended on the deleted placeholder data — update those tests to match real data shape, or skip them with a one-line TODO + ticket).

- [ ] **Step 6: Manual sanity check**

Run: `cd clients_apps/ncda && flutter run -d <device>`
- Log in as the test NCDA member (per `reference_test_credentials.md` memory).
- Open the You tab.
- Verify: real name + member code shown, RefreshIndicator works, snackbar fires after refresh, Download button under ID card saves both sides to gallery (Photos app on iOS / DCIM on Android).

- [ ] **Step 7: Commit**

```bash
git add clients_apps/ncda/lib/features/you/view/you_page.dart \
        clients_apps/ncda/lib/features/you/you.dart
git rm clients_apps/ncda/lib/features/you/bloc/you_bloc.dart \
       clients_apps/ncda/lib/features/you/bloc/you_event.dart \
       clients_apps/ncda/lib/features/you/bloc/you_state.dart \
       clients_apps/ncda/lib/features/you/bloc/you_preview_cubit.dart
git commit -m "feat(app/you): rewire NCDA You page to real APIs + gallery download (NAMF parity)"
git show --stat HEAD
```
Expected: 2 added/modified, 4 deleted.

---

## Section E — Verification + finalization

### Task E1: Full-suite green run (web + mobile)

- [ ] **Step 1: Web tests**

```
cd web && composer test
```
Expected: full suite green.

- [ ] **Step 2: Mobile tests**

```
cd clients_apps/ncda && flutter test
```
Expected: full suite green, including all golden tests.

- [ ] **Step 3: Mobile analyze**

```
cd clients_apps/ncda && flutter analyze
```
Expected: no issues.

- [ ] **Step 4: Manual end-to-end sanity**

1. In superadmin web, switch the variant for the `ncda` tenant to each of the 7 values, save between each.
2. In the NCDA app, kill + relaunch (cached config reads the previous value; background fetch updates within ~10 s).
3. Verify each variant renders correctly on the home screen, gracefully handles a logged-in member with a soon-to-expire term, and that the "Renew" button appears within 15 days of expiry.
4. Verify You-page ID-card download saves both sides of the card.

### Task E2: Branch cleanup

- [ ] **Step 1: Verify branch state**

```
git log --oneline feature/renewal-card-variants-and-you-port ^main
```
Expected: ~14 commits (4 web + 9 mobile + 1 verification fix-up budget).

- [ ] **Step 2: Push and open PR**

```
git push -u origin feature/renewal-card-variants-and-you-port
gh pr create --title "Renewal-card variants + NAMF You-page port" \
  --body "$(cat <<'EOF'
## Summary
- 7 home-page renewal-card variants selectable per-tenant from superadmin
- Public central API GET /api/platform/v1/tenant-config/{slug}
- NCDA You page backported from NAMF (real-data wiring, gallery download)

Specs: docs/specs/2026-05-14-mobile-ui-platform-config-design.md
       clients_apps/ncda/docs/findings/findings-2026-05-14-renewal-card-variants.md
Plan: docs/plans/2026-05-14-renewal-card-variants-and-you-port.md

## Test plan
- [ ] composer test (web) — green
- [ ] flutter test (clients_apps/ncda) — green incl. goldens
- [ ] flutter analyze (clients_apps/ncda) — clean
- [ ] Superadmin Mobile UI tab — switch variant, verify persistence
- [ ] App home page — each variant renders correctly across 3 states (active / expires-soon / expired)
- [ ] You page — refresh works, snackbar fires, ID card downloads to gallery

🤖 Generated with [Claude Code](https://claude.com/claude-code)
EOF
)"
```

- [ ] **Step 3: Verify CI**

```
gh pr checks
```
Expected: green (or `UNSTABLE` if applicable — per the `feedback_ci_unstable_non_blocking` memory, UNSTABLE is non-blocking).

---

## Out of scope (recap from spec)

- Per-user variant overrides
- Live Flutter previews in admin (static SVG only)
- A/B testing infrastructure
- Push-based invalidation (cache TTL only)
- Backporting renewal-card variants to NAMF — separate follow-up branch using the same files
