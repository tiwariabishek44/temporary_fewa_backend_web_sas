# NCDA Business Directory Fork — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Duplicate the `business_directory` module into a fully self-contained `ncda_business_directory` module (new namespace, new `ncda_business_*` tables, fresh routes/paths) that is enabled for the NCDA tenant only, replaces the generic module for NCDA, and carries NCDA's existing listings across via a one-time idempotent copy.

**Architecture:** Full physical duplication — every model, service, controller, Livewire component, view, event, listener, resource, factory, and test is copied into an `Ncda…`-prefixed / `NcdaBusinessDirectory`-namespaced twin backed by parallel `ncda_business_*` tables, sharing **zero** code or routes with the original. Tenant-exclusivity is enforced by a new `only_tenants` manifest key checked in two chokepoints (`Settings::isModuleEnabled()` for runtime, `ModuleStateService::guardSectorAllowsModule()` for install-eligibility). A data-migration artisan command copies NCDA's live rows id-for-id; a cutover command flips module state (enable fork, later disable generic).

**Tech Stack:** Laravel 12, Livewire 3, Sanctum, stancl/tenancy (separate DB per tenant), MySQL, Tailwind 4, PHPUnit.

## Global Constraints

- **Tenant identity:** NCDA is identified by `tenant()?->slug === 'ncda'` (first-class central column). Never hardcode a tenant id.
- **New module key:** `ncda_business_directory` everywhere (config, permissions, middleware `module:ncda_business_directory`, settings prefix `ncda_business_directory.`, lang namespace `ncda_business_directory`).
- **Fresh public/API paths** (the original's are globally registered and cannot be reused): web `/directory`, `/directory/{listing:slug}`, `/you/my-directory-listing`, `/admin/ncda-business-directory/{tab?}`; API `/api/v1/ncda-businesses*`, `/api/v1/me/ncda-business-listing`, `/api/v1/ncda-business-directory/nearby/gps`.
- **Storage subpath is REUSED unchanged:** the fork's image store writes to `business-directory/{id}` on the `public` disk (NOT a renamed path). Rationale: the data migration copies `banner_path`/`profile_image_path`/`value_image_path` strings verbatim, so they stay valid with zero file copying; the generic module is uninstalled for NCDA so nothing else writes there; the fork's `ncda_business_listings` auto-increment continues past the migrated max id, so new uploads never collide with a dormant original dir. Add a code comment explaining this at the reuse site.
- **Tenant DB only:** all 5 migrations live in `database/migrations/tenant/` and create tables in every tenant DB (empty for non-NCDA — consistent with the original module). Models declare no `$connection`.
- **API Tester Sync (non-negotiable):** every new `/api/v1/*` route gets a matching row appended to `database/seeders/ApiEndpointDescriptionsSeeder.php::descriptions()`, then `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`.
- **Bilingual:** all `_en`/`_ne` fields preserved.
- **Commits:** every commit chains a branch guard in the SAME bash invocation and stages explicit paths (never `git add -A`/`.`):
  `[ "$(git -C <worktree> branch --show-current)" = "feature/ncda-business-directory" ] || { echo ABORT; exit 1; }` — worktree is `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/web/.worktrees/feature-ncda-business-directory`.
- **Pint:** run `vendor/bin/pint` on all new/changed files before each commit.
- **Out of scope (do NOT build):** category-typed behaviour (medicine list/request, linking, fixed-category set); `product_listings` integration (NCDA doesn't use it — the forked public controller DROPS the product-listings block); mobile app code.

---

## Naming & Transformation Ruleset

Every "copy" task copies the named source file(s) verbatim, then applies **only** these exact identifier/string substitutions. Do NOT rename anything not on these lists (leave shared tables/models like `users`, `admin_users`, `provinces`, `districts`, `local_levels`, `Province`, `District`, `LocalLevel`, `AdminUser`, `User`, `ProductListing` untouched).

**Class-name renames (exact, whole-identifier):**

| Source class | Fork class |
|---|---|
| `BusinessListing` | `NcdaBusinessListing` |
| `BusinessCategory` | `NcdaBusinessCategory` |
| `BusinessListingFieldDefinition` | `NcdaBusinessListingFieldDefinition` |
| `BusinessListingFieldValue` | `NcdaBusinessListingFieldValue` |
| `BusinessDirectoryAuditLog` | `NcdaBusinessDirectoryAuditLog` |
| `BusinessListingPolicy` | `NcdaBusinessListingPolicy` |
| `BusinessListingFactory` | `NcdaBusinessListingFactory` |
| `BusinessCategoryFactory` | `NcdaBusinessCategoryFactory` |
| `BusinessListingResource` | `NcdaBusinessListingResource` |
| `NearbyBusinessResource` | `NcdaNearbyBusinessResource` |
| `BusinessFieldDefinitionResource` | `NcdaBusinessFieldDefinitionResource` |
| `PublicBusinessShowController` | `PublicNcdaBusinessShowController` |
| `BusinessDirectoryController` (API) | `NcdaBusinessDirectoryController` |
| `MyBusinessListingController` | `MyNcdaBusinessListingController` |
| `NearbyBusinessController` | `NearbyNcdaBusinessController` |
| `StoreMyBusinessListingRequest` | `StoreMyNcdaBusinessListingRequest` |
| `BusinessDirectoryPage` (Livewire) | `NcdaBusinessDirectoryPage` |
| `BusinessListingSubmitted` / `…Approved` / `…Rejected` (events) | `NcdaBusinessListingSubmitted` / `…Approved` / `…Rejected` |
| `SendBusinessListingSubmittedNotification` / `…Approved…` / `…Rejected…` | `SendNcdaBusinessListingSubmittedNotification` / … |
| `SeedBusinessDirectoryDefaultsOnInstall` | `SeedNcdaBusinessDirectoryDefaultsOnInstall` |

Livewire inner components (`Index`, `Detail`, `Create`, `CategoriesIndex`, `FieldsConfig`, `Settings`, `Form`) and service/support classes (`ListingService`, `SlugGenerator`, `ListingImageStore`, `SeedDefaultFieldDefinitions`, `SeedDefaultCategories`, `AutoApproveResolver`, `RegistrationEligibilityResolver`) **keep their simple names** — only their **namespace** changes (below), so no collision.

**Namespace renames:**

| Source namespace | Fork namespace |
|---|---|
| `App\Models` (the 5 business models) | `App\Models` (renamed classes, still flat) |
| `App\Policies\BusinessListingPolicy` | `App\Policies\NcdaBusinessListingPolicy` |
| `App\Services\BusinessDirectory` | `App\Services\NcdaBusinessDirectory` |
| `App\Support\BusinessDirectory` | `App\Support\NcdaBusinessDirectory` |
| `App\Livewire\Admin\BusinessDirectory` | `App\Livewire\Admin\NcdaBusinessDirectory` |
| `App\Livewire\Public\BusinessDirectory` | `App\Livewire\Public\NcdaBusinessDirectory` |
| `App\Livewire\User\BusinessListing` | `App\Livewire\User\NcdaBusinessListing` |
| `App\Http\Controllers\Api\V1\BusinessDirectory` | `App\Http\Controllers\Api\V1\NcdaBusinessDirectory` |
| `App\Http\Requests\Api\V1\BusinessDirectory` | `App\Http\Requests\Api\V1\NcdaBusinessDirectory` |

**Table-name renames (whole string, in models/migrations/queries only):**

| Source | Fork |
|---|---|
| `business_listings` | `ncda_business_listings` |
| `business_categories` | `ncda_business_categories` |
| `business_listing_field_definitions` | `ncda_business_listing_field_definitions` |
| `business_listing_field_values` | `ncda_business_listing_field_values` |
| `business_directory_audit_logs` | `ncda_business_directory_audit_logs` |

**String-token renames (in strings: route names, middleware, permissions, settings keys, lang keys, view paths):**

| Source token | Fork token |
|---|---|
| `module:business_directory` | `module:ncda_business_directory` |
| `business_directory.` (permission/settings/lang prefixes) | `ncda_business_directory.` |
| `business_directory` (module key, SDUI/nav/menu keys) | `ncda_business_directory` |
| route names `public.business-directory.` / `admin.business-directory.` / `user.business-listing.` | `public.ncda-business-directory.` / `admin.ncda-business-directory.` / `user.ncda-business-listing.` |
| API route names `api.v1.businesses.` / `api.v1.me.business-listing.` / `api.v1.business-directory.` | `api.v1.ncda-businesses.` / `api.v1.me.ncda-business-listing.` / `api.v1.ncda-business-directory.` |
| view namespaces `livewire/admin/business-directory` / `livewire/public/business-directory` / `livewire/user/business-listing` / `public/businesses` / `components/business-directory` | `livewire/admin/ncda-business-directory` / `livewire/public/ncda-business-directory` / `livewire/user/ncda-business-listing` / `public/ncda-businesses` / `components/ncda-business-directory` |
| URL segments `/businesses` → `/directory`, `/you/my-business-listing` → `/you/my-directory-listing`, `/admin/business-directory` → `/admin/ncda-business-directory`, `api/v1/businesses` → `api/v1/ncda-businesses`, `api/v1/me/business-listing` → `api/v1/me/ncda-business-listing`, `api/v1/business-directory` → `api/v1/ncda-business-directory` | (as shown) |

**Storage path:** do NOT transform `business-directory/{id}` — it is deliberately reused (see Global Constraints).

**Deliberate deviations from a pure copy (apply these):**
1. **Public show controller** (`PublicNcdaBusinessShowController`): DELETE the product-listings block — the `use App\Models\ProductListing;` + `use App\Services\ProductListings\ProductListingSettings;` imports, the `$products = …` query (orig L117-121), and the `'products' => $products` view key (orig L134). The fork view must not reference `$products`.
2. **Admin settings + fields as fork-page tabs:** the fork does NOT integrate settings/fields into the shared global `SettingsPage`. Instead `NcdaBusinessDirectoryPage` carries tabs `listings|categories|fields|settings`, mounting the forked `FieldsConfig` and `Settings` components as the `fields`/`settings` tab panels. No edits to the shared `SettingsPage`, its blade, or the `admin.settings` route whereclause. No redirect routes.
3. **Seed-on-install is empty-guarded:** the forked `SeedNcdaBusinessDirectoryDefaultsOnInstall` listener (or the SeedDefault* services it calls) must no-op when `NcdaBusinessCategory::exists()` (or field defs exist), so that enabling the module AFTER the data migration does not add stray default rows on top of migrated data.

---

## File Mapping Table

Source paths are relative to repo root `web/`. Fork paths likewise. `.blade.php` views copy 1:1 with the view-path token renames.

| # | Source | Fork |
|---|---|---|
| Models | `app/Models/BusinessListing.php` | `app/Models/NcdaBusinessListing.php` |
| | `app/Models/BusinessCategory.php` | `app/Models/NcdaBusinessCategory.php` |
| | `app/Models/BusinessListingFieldDefinition.php` | `app/Models/NcdaBusinessListingFieldDefinition.php` |
| | `app/Models/BusinessListingFieldValue.php` | `app/Models/NcdaBusinessListingFieldValue.php` |
| | `app/Models/BusinessDirectoryAuditLog.php` | `app/Models/NcdaBusinessDirectoryAuditLog.php` |
| Policy | `app/Policies/BusinessListingPolicy.php` | `app/Policies/NcdaBusinessListingPolicy.php` |
| Factories | `database/factories/BusinessListingFactory.php` | `database/factories/NcdaBusinessListingFactory.php` |
| | `database/factories/BusinessCategoryFactory.php` | `database/factories/NcdaBusinessCategoryFactory.php` |
| Services | `app/Services/BusinessDirectory/*.php` (ListingService, SlugGenerator, ListingImageStore, SeedDefaultFieldDefinitions, SeedDefaultCategories) | `app/Services/NcdaBusinessDirectory/*.php` |
| Support | `app/Support/BusinessDirectory/*.php` (AutoApproveResolver, RegistrationEligibilityResolver) | `app/Support/NcdaBusinessDirectory/*.php` |
| Events | `app/Events/BusinessListing{Submitted,Approved,Rejected}.php` | `app/Events/NcdaBusinessListing{Submitted,Approved,Rejected}.php` |
| Listeners | `app/Listeners/SendBusinessListing{Submitted,Approved,Rejected}Notification.php` | `app/Listeners/SendNcdaBusinessListing{…}Notification.php` |
| | `app/Listeners/SeedBusinessDirectoryDefaultsOnInstall.php` | `app/Listeners/SeedNcdaBusinessDirectoryDefaultsOnInstall.php` |
| API ctrl | `app/Http/Controllers/Api/V1/BusinessDirectory/{BusinessDirectoryController,MyBusinessListingController,NearbyBusinessController}.php` | `app/Http/Controllers/Api/V1/NcdaBusinessDirectory/{NcdaBusinessDirectoryController,MyNcdaBusinessListingController,NearbyNcdaBusinessController}.php` |
| API req | `app/Http/Requests/Api/V1/BusinessDirectory/StoreMyBusinessListingRequest.php` | `app/Http/Requests/Api/V1/NcdaBusinessDirectory/StoreMyNcdaBusinessListingRequest.php` |
| Resources | `app/Http/Resources/{BusinessListingResource,NearbyBusinessResource,BusinessFieldDefinitionResource}.php` | `app/Http/Resources/{NcdaBusinessListingResource,NcdaNearbyBusinessResource,NcdaBusinessFieldDefinitionResource}.php` |
| Public ctrl | `app/Http/Controllers/Web/PublicBusinessShowController.php` | `app/Http/Controllers/Web/PublicNcdaBusinessShowController.php` |
| Admin LW | `app/Livewire/Admin/BusinessDirectory/*.php` | `app/Livewire/Admin/NcdaBusinessDirectory/*.php` (`BusinessDirectoryPage`→`NcdaBusinessDirectoryPage`) |
| Public LW | `app/Livewire/Public/BusinessDirectory/Index.php` | `app/Livewire/Public/NcdaBusinessDirectory/Index.php` |
| User LW | `app/Livewire/User/BusinessListing/Form.php` | `app/Livewire/User/NcdaBusinessListing/Form.php` |
| Admin views | `resources/views/livewire/admin/business-directory/*.blade.php` | `resources/views/livewire/admin/ncda-business-directory/*.blade.php` |
| Public views | `resources/views/livewire/public/business-directory/index.blade.php`; `resources/views/public/businesses/show.blade.php` | `resources/views/livewire/public/ncda-business-directory/index.blade.php`; `resources/views/public/ncda-businesses/show.blade.php` |
| User views | `resources/views/livewire/user/business-listing/{form,blocked}.blade.php` | `resources/views/livewire/user/ncda-business-listing/{form,blocked}.blade.php` |
| Components | `resources/views/components/business-directory/{listing-form-fields,admin-tabs}.blade.php` | `resources/views/components/ncda-business-directory/{listing-form-fields,admin-tabs}.blade.php` |
| Lang | `lang/en/business_directory.php`, `lang/ne/business_directory.php` | `lang/en/ncda_business_directory.php`, `lang/ne/ncda_business_directory.php` |
| Tests | `tests/**/BusinessDirectory/**`, `tests/Feature/BusinessDirectory/**`, `tests/Feature/User/BusinessListing/**`, `tests/Unit/Models/BusinessListingTest.php`, `tests/Feature/Modules/BusinessDirectoryInstallTest.php`, `tests/Feature/Events/BusinessListingNotificationEventTest.php`, `tests/Feature/Listeners/SendBusinessListingNotificationsTest.php`, `tests/Unit/Http/Requests/Api/V1/BusinessDirectory/StoreMyBusinessListingRequestTest.php` | Parallel `Ncda…` paths |

---

## Task 1: `only_tenants` on the Module value object

**Files:**
- Modify: `app/Support/Modules/Module.php`
- Test: `tests/Unit/Support/Modules/ModuleOnlyTenantsTest.php` (create)

**Interfaces:**
- Produces: `Module::$onlyTenants` (`readonly array`, default `[]`), parsed from manifest key `only_tenants`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Modules;

use App\Support\Modules\Module;
use PHPUnit\Framework\TestCase;

class ModuleOnlyTenantsTest extends TestCase
{
    public function test_only_tenants_defaults_to_empty_array(): void
    {
        $m = Module::fromArray('x', ['name' => 'X']);
        $this->assertSame([], $m->onlyTenants);
    }

    public function test_only_tenants_parsed_from_manifest(): void
    {
        $m = Module::fromArray('x', ['name' => 'X', 'only_tenants' => ['ncda']]);
        $this->assertSame(['ncda'], $m->onlyTenants);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Support/Modules/ModuleOnlyTenantsTest.php`
Expected: FAIL — `Undefined property $onlyTenants` / unknown named arg.

- [ ] **Step 3: Add the property + parse**

In `Module.php`, add a constructor-promoted property after `planCapability` and a parse line in `fromArray()`:

```php
        public readonly ?string $planCapability,
        public readonly array $onlyTenants = [],
    ) {}
```
```php
            planCapability:  $data['plan_capability'] ?? null,
            onlyTenants:     $data['only_tenants'] ?? [],
        );
```

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Support/Modules/ModuleOnlyTenantsTest.php`
Expected: PASS.

- [ ] **Step 5: Pint + commit**

```bash
vendor/bin/pint app/Support/Modules/Module.php tests/Unit/Support/Modules/ModuleOnlyTenantsTest.php
git -C <worktree> add app/Support/Modules/Module.php tests/Unit/Support/Modules/ModuleOnlyTenantsTest.php
git -C <worktree> commit -m "feat(modules): add only_tenants manifest key to Module value object"
```

---

## Task 2: Manifest entry + runtime `only_tenants` gate in `isModuleEnabled()`

**Files:**
- Modify: `config/modules.php`
- Modify: `app/Support/Settings/Settings.php`
- Test: `tests/Feature/Modules/NcdaBusinessDirectoryGateTest.php` (create)

**Interfaces:**
- Consumes: `Module::$onlyTenants` (Task 1).
- Produces: `Settings::isModuleEnabled('ncda_business_directory')` returns `true` only when installed AND `tenant()?->slug === 'ncda'`.

- [ ] **Step 1: Add the manifest entry** in `config/modules.php` (place immediately after the `business_directory` entry):

```php
    'ncda_business_directory' => [
        'name' => 'NCDA Business Directory',
        'icon' => 'building-storefront',
        'color' => 'teal',
        'category' => 'Content',
        'default_sectors' => [],
        'default_install' => false,
        'only_tenants' => ['ncda'],
        'plan_capability' => 'content',
    ],
```

- [ ] **Step 2: Write the failing test** (tenant context via the repo's tenant test helpers — mirror `BusinessDirectoryInstallTest` setup for creating a tenant with a given slug and initializing tenancy):

```php
<?php

namespace Tests\Feature\Modules;

use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Tests\TestCase;

class NcdaBusinessDirectoryGateTest extends TestCase
{
    public function test_enabled_for_installed_ncda_tenant(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'ncda']); // adjust to repo tenant factory/helper
        TenantModule::create(['tenant_id' => $tenant->id, 'module_key' => 'ncda_business_directory', 'is_installed' => true]);

        tenancy()->initialize($tenant);
        try {
            $this->assertTrue(Settings::isModuleEnabled('ncda_business_directory'));
        } finally {
            tenancy()->end();
        }
    }

    public function test_blocked_for_non_ncda_tenant_even_if_installed(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'othertenant']);
        TenantModule::create(['tenant_id' => $tenant->id, 'module_key' => 'ncda_business_directory', 'is_installed' => true]);

        tenancy()->initialize($tenant);
        try {
            $this->assertFalse(Settings::isModuleEnabled('ncda_business_directory'));
        } finally {
            tenancy()->end();
        }
    }
}
```

> If the repo lacks a `Tenant::factory()`, use the exact tenant-creation helper used in `tests/Feature/Modules/BusinessDirectoryInstallTest.php` (open it and mirror). Include a `slug`.

- [ ] **Step 3: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Feature/Modules/NcdaBusinessDirectoryGateTest.php`
Expected: `test_blocked_for_non_ncda_tenant…` FAILS (returns true — no gate yet).

- [ ] **Step 4: Insert the gate** in `Settings::isModuleEnabled()`, immediately after the `moduleInstalledState` check and before the `default_install` core-exempt check:

```php
        if (! self::moduleInstalledState($module)) {
            return false;
        }

        // Tenant-exclusive modules: hard-lock to the allowlisted tenant slugs,
        // regardless of install state or sector. Applies in tenant context only;
        // central context (no tenant) treats an only_tenants module as disabled.
        $only = config("modules.{$module}.only_tenants", []);
        if (is_array($only) && $only !== []) {
            $tenant = tenant();
            $slug = $tenant instanceof Tenant ? $tenant->slug : null;
            if ($slug === null || ! in_array($slug, $only, true)) {
                return false;
            }
        }

        // Core modules (default_install=true) are exempt from the sector gate.
        if ((bool) config("modules.{$module}.default_install", false) === true) {
```

- [ ] **Step 5: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Feature/Modules/NcdaBusinessDirectoryGateTest.php`
Expected: PASS (both).

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint config/modules.php app/Support/Settings/Settings.php tests/Feature/Modules/NcdaBusinessDirectoryGateTest.php
git -C <worktree> add config/modules.php app/Support/Settings/Settings.php tests/Feature/Modules/NcdaBusinessDirectoryGateTest.php
git -C <worktree> commit -m "feat(modules): ncda_business_directory manifest entry + only_tenants runtime gate"
```

---

## Task 3: Install-eligibility gate in `ModuleStateService::guardSectorAllowsModule()`

**Files:**
- Modify: `app/Services/Modules/ModuleStateService.php`
- Test: `tests/Feature/Modules/NcdaBusinessDirectoryInstallGuardTest.php` (create)

**Interfaces:**
- Consumes: `ModuleRegistry::get($key)?->onlyTenants` (Task 1), `SectorDoesNotAllowException`.
- Produces: `setInstalled($tenant, 'ncda_business_directory', true)` succeeds iff `$tenant->slug` is in `only_tenants`; throws `SectorDoesNotAllowException` otherwise.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Modules;

use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Modules\Exceptions\SectorDoesNotAllowException;
use App\Services\Modules\ModuleStateService;
use Tests\TestCase;

class NcdaBusinessDirectoryInstallGuardTest extends TestCase
{
    public function test_ncda_can_install_fork_regardless_of_sector(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'ncda']);
        app(ModuleStateService::class)->setInstalled($tenant, 'ncda_business_directory', true);
        $this->assertDatabaseHas('tenant_module', [
            'tenant_id' => $tenant->id, 'module_key' => 'ncda_business_directory', 'is_installed' => true,
        ]);
    }

    public function test_non_ncda_tenant_refused(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'othertenant']);
        $this->expectException(SectorDoesNotAllowException::class);
        app(ModuleStateService::class)->setInstalled($tenant, 'ncda_business_directory', true);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Feature/Modules/NcdaBusinessDirectoryInstallGuardTest.php`
Expected: FAIL — NCDA install throws (sector doesn't allow) and/or non-NCDA doesn't throw the expected type.

- [ ] **Step 3: Add the `only_tenants` branch** at the TOP of `guardSectorAllowsModule()`:

```php
    private function guardSectorAllowsModule(Tenant $tenant, string $key): void
    {
        // Tenant-exclusive modules bypass sector gating: only allowlisted
        // tenant(s) may install; everyone else is refused.
        $onlyTenants = ModuleRegistry::get($key)?->onlyTenants ?? [];
        if ($onlyTenants !== []) {
            if (in_array($tenant->slug, $onlyTenants, true)) {
                return;
            }
            throw new SectorDoesNotAllowException($key, $tenant->sector?->key);
        }

        if ($tenant->sectorAllowsModule($key)) {
            return;
        }
        // ... existing sector logic unchanged ...
    }
```

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Feature/Modules/NcdaBusinessDirectoryInstallGuardTest.php`
Expected: PASS.

- [ ] **Step 5: Pint + commit**

```bash
vendor/bin/pint app/Services/Modules/ModuleStateService.php tests/Feature/Modules/NcdaBusinessDirectoryInstallGuardTest.php
git -C <worktree> add app/Services/Modules/ModuleStateService.php tests/Feature/Modules/NcdaBusinessDirectoryInstallGuardTest.php
git -C <worktree> commit -m "feat(modules): only_tenants install-eligibility guard in ModuleStateService"
```

---

## Task 4: Permissions

**Files:**
- Modify: `database/seeders/RolesAndPermissionsSeeder.php`
- Test: `tests/Feature/Modules/NcdaBusinessDirectoryPermissionsTest.php` (create)

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Modules;

use App\Models\Permission;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class NcdaBusinessDirectoryPermissionsTest extends TestCase
{
    public function test_seeds_ncda_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        foreach ([
            'ncda_business_directory.view', 'ncda_business_directory.moderate',
            'ncda_business_directory.fields.manage', 'ncda_business_directory.settings.manage',
            'ncda_business_directory.categories.view', 'ncda_business_directory.categories.manage',
        ] as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name]);
        }
    }
}
```
> Adjust `Permission` model / `permissions` table name to the repo's actual RBAC (mirror how `BusinessDirectoryInstallTest` or existing perm tests assert).

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Feature/Modules/NcdaBusinessDirectoryPermissionsTest.php`
Expected: FAIL — permissions absent.

- [ ] **Step 3: Add the block** in `RolesAndPermissionsSeeder.php` immediately after the `business_directory` block (mirror its exact array shape):

```php
            // NCDA Business Directory module (tenant-exclusive fork)
            ['name' => 'ncda_business_directory.view', 'display_name' => 'View NCDA business directory', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.moderate', 'display_name' => 'Moderate NCDA business listings', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.fields.manage', 'display_name' => 'Manage NCDA business directory custom fields', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.settings.manage', 'display_name' => 'Manage NCDA business directory settings', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.categories.view', 'display_name' => 'View NCDA business categories', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.categories.manage', 'display_name' => 'Manage NCDA business categories', 'group' => 'ncda_business_directory'],
```

- [ ] **Step 4: Run test to verify it passes** → PASS.

- [ ] **Step 5: Pint + commit**

```bash
vendor/bin/pint database/seeders/RolesAndPermissionsSeeder.php tests/Feature/Modules/NcdaBusinessDirectoryPermissionsTest.php
git -C <worktree> add database/seeders/RolesAndPermissionsSeeder.php tests/Feature/Modules/NcdaBusinessDirectoryPermissionsTest.php
git -C <worktree> commit -m "feat(ncda-bd): ncda_business_directory permissions"
```

---

## Task 5: The 5 consolidated tenant migrations

**Files (create, in `database/migrations/tenant/`):**
- `2026_07_03_100000_create_ncda_business_categories_table.php`
- `2026_07_03_100100_create_ncda_business_listing_field_definitions_table.php`
- `2026_07_03_100200_create_ncda_business_listings_table.php`
- `2026_07_03_100300_create_ncda_business_listing_field_values_table.php`
- `2026_07_03_100400_create_ncda_business_directory_audit_logs_table.php`
- Test: `tests/Feature/NcdaBusinessDirectory/SchemaTest.php` (create)

**Interfaces:**
- Produces: tables `ncda_business_categories`, `ncda_business_listing_field_definitions`, `ncda_business_listings`, `ncda_business_listing_field_values`, `ncda_business_directory_audit_logs` — column-identical to the current live `business_*` tables (this identity is what makes the Task 13 copy a straight column map).

- [ ] **Step 1: Write the failing schema test** (run in tenant context — mirror `tests/Feature/BusinessDirectory/SchemaTest.php`):

```php
<?php

namespace Tests\Feature\NcdaBusinessDirectory;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase; // use the tenant-aware base the original SchemaTest uses

class SchemaTest extends TestCase
{
    public function test_tables_and_key_columns_exist(): void
    {
        $this->assertTrue(Schema::hasTable('ncda_business_listings'));
        $this->assertTrue(Schema::hasColumns('ncda_business_listings', [
            'user_id','business_name','slug','phone_primary','province_id','district_id',
            'local_level_id','category_id','gps_lat','gps_lng','banner_path','profile_image_path',
            'status','submitted_at','approved_at','approved_by','rejected_at','rejected_by',
            'reject_reason','unlisted_at','unlisted_by','unlist_reason',
        ]));
        $this->assertTrue(Schema::hasTable('ncda_business_categories'));
        $this->assertTrue(Schema::hasTable('ncda_business_listing_field_definitions'));
        $this->assertTrue(Schema::hasColumns('ncda_business_listing_field_definitions', ['key','label_en','label_ne','type','is_required','is_public','options_json','sort_order','created_by']));
        $this->assertTrue(Schema::hasTable('ncda_business_listing_field_values'));
        $this->assertTrue(Schema::hasColumns('ncda_business_listing_field_values', ['listing_id','field_definition_id','value_text','value_number','value_image_path']));
        $this->assertTrue(Schema::hasTable('ncda_business_directory_audit_logs'));
        $this->assertTrue(Schema::hasColumns('ncda_business_directory_audit_logs', ['listing_id','actor_admin_id','actor_user_id','action','meta_json','created_at']));
    }
}
```

- [ ] **Step 2: Run to verify it fails** → tables absent.

- [ ] **Step 3: Write the migrations.** Each is `return new class extends Migration { public function up() {…} public function down(): void { Schema::dropIfExists('…'); } };`.

`…create_ncda_business_categories_table.php` up():
```php
        Schema::create('ncda_business_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name_en', 120);
            $table->string('name_ne', 120);
            $table->string('slug', 140)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
```

`…create_ncda_business_listing_field_definitions_table.php` up():
```php
        Schema::create('ncda_business_listing_field_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('label_en', 160);
            $table->string('label_ne', 160);
            $table->enum('type', ['text', 'email', 'number', 'select', 'image', 'url', 'textarea', 'phone']);
            $table->boolean('is_required')->default(false);
            $table->boolean('is_public')->default(true);
            $table->json('options_json')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->index('sort_order', 'ncda_biz_field_defs_sort_idx');
        });
```

`…create_ncda_business_listings_table.php` up() (column order matches the live table; note `constrained('ncda_business_categories')`):
```php
        Schema::create('ncda_business_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('business_name', 160);
            $table->string('slug', 180)->unique();
            $table->string('phone_primary', 32);
            $table->foreignId('province_id')->nullable()->constrained();
            $table->foreignId('district_id')->nullable()->constrained();
            $table->foreignId('local_level_id')->nullable()->constrained();
            $table->foreignId('category_id')->nullable()->constrained('ncda_business_categories')->nullOnDelete();
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->string('banner_path', 255)->nullable();
            $table->string('profile_image_path', 255)->nullable();
            $table->enum('status', ['pending', 'active', 'rejected', 'unlisted'])->default('pending');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('reject_reason')->nullable();
            $table->timestamp('unlisted_at')->nullable();
            $table->foreignId('unlisted_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('unlist_reason', 255)->nullable();
            $table->timestamps();

            $table->unique('user_id', 'ncda_biz_listings_user_unique');
            $table->index(['status', 'created_at'], 'ncda_biz_listings_status_idx');
            $table->index(['province_id', 'district_id', 'local_level_id'], 'ncda_biz_listings_location_idx');
        });
```

`…create_ncda_business_listing_field_values_table.php` up():
```php
        Schema::create('ncda_business_listing_field_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('ncda_business_listings')->cascadeOnDelete();
            $table->foreignId('field_definition_id')->constrained('ncda_business_listing_field_definitions')->cascadeOnDelete();
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 20, 4)->nullable();
            $table->string('value_image_path', 255)->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'field_definition_id'], 'ncda_biz_field_values_unique');
        });
```

`…create_ncda_business_directory_audit_logs_table.php` up() (append-only — no `updated_at`):
```php
        Schema::create('ncda_business_directory_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('ncda_business_listings')->cascadeOnDelete();
            $table->foreignId('actor_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('action', ['unlisted', 'relisted', 'submitted', 'approved', 'rejected', 'member_edited', 'member_resubmitted', 'created_by_admin']);
            $table->json('meta_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['listing_id', 'created_at'], 'ncda_biz_audit_listing_idx');
        });
```

Each migration needs `use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;` and a `down()` that `Schema::dropIfExists('<its table>')`.

- [ ] **Step 4: Migrate tenant DB + run test** → PASS. (Use the repo's tenant-test migration path; the tenant test base runs tenant migrations. If running manually: `php artisan tenants:migrate`.)

- [ ] **Step 5: Regenerate tenant schema dump** (per project rule — never hand-edit it): `php artisan tenants:dump-schema` and include the regenerated `database/schema/tenant-schema.sql` in the commit.

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint database/migrations/tenant/2026_07_03_1000*_*.php tests/Feature/NcdaBusinessDirectory/SchemaTest.php
git -C <worktree> add database/migrations/tenant/2026_07_03_1000*_*.php database/schema/tenant-schema.sql tests/Feature/NcdaBusinessDirectory/SchemaTest.php
git -C <worktree> commit -m "feat(ncda-bd): consolidated ncda_business_* tenant migrations"
```

---

## Task 6: Models, factories, policy

**Files:** per the mapping table (5 models, 2 factories, 1 policy) + modify `app/Providers/AppServiceProvider.php` (register policy) + copy `tests/Unit/Models/BusinessListingTest.php` → `NcdaBusinessListingTest.php`.

**Interfaces:**
- Produces: `App\Models\NcdaBusinessListing` (table `ncda_business_listings`, relations `user/province/district/localLevel/category/approvedBy/rejectedBy/unlistedBy/fieldValues/auditLogs`, scopes `pending()/active()`, `isActive()`, `unique(user_id)`), `NcdaBusinessCategory`, `NcdaBusinessListingFieldDefinition` (with `TYPE_IMAGE` and other type consts), `NcdaBusinessListingFieldValue`, `NcdaBusinessDirectoryAuditLog`. Factories `NcdaBusinessListingFactory`, `NcdaBusinessCategoryFactory`.

- [ ] **Step 1: Copy the 5 models + 2 factories + policy** per the mapping table, applying the Ruleset. In each model, ensure the relation targets point at the FORK models (`NcdaBusinessCategory`, `NcdaBusinessListingFieldValue`, etc.) and the `$table` (explicit or inferred) resolves to the `ncda_…` name — set `protected $table = 'ncda_business_listings';` explicitly if the original relied on convention (original `BusinessListing` → `business_listings` was convention-based; the fork class `NcdaBusinessListing` would infer `ncda_business_listings` which is correct, but set it explicitly for clarity).

- [ ] **Step 2: Register the policy** in `AppServiceProvider.php` next to the existing one:

```php
use App\Models\NcdaBusinessListing;
use App\Policies\NcdaBusinessListingPolicy;
// ...
        Gate::policy(NcdaBusinessListing::class, NcdaBusinessListingPolicy::class);
```

- [ ] **Step 3: Copy + transform the model test** → `tests/Unit/Models/NcdaBusinessListingTest.php`.

- [ ] **Step 4: Run** `vendor/bin/phpunit tests/Unit/Models/NcdaBusinessListingTest.php` → PASS (fix any relation/table references the Ruleset missed).

- [ ] **Step 5: Pint + commit**

```bash
vendor/bin/pint app/Models/NcdaBusiness*.php database/factories/Ncda*Factory.php app/Policies/NcdaBusinessListingPolicy.php app/Providers/AppServiceProvider.php tests/Unit/Models/NcdaBusinessListingTest.php
git -C <worktree> add app/Models/NcdaBusiness*.php database/factories/Ncda*Factory.php app/Policies/NcdaBusinessListingPolicy.php app/Providers/AppServiceProvider.php tests/Unit/Models/NcdaBusinessListingTest.php
git -C <worktree> commit -m "feat(ncda-bd): fork models, factories, and policy"
```

---

## Task 7: Services, support resolvers, events, listeners

**Files:** per mapping (5 services, 2 support, 3 events, 4 listeners) + event-listener wiring + copy service/event/listener tests.

**Interfaces:**
- Produces: `App\Services\NcdaBusinessDirectory\{ListingService, SlugGenerator, ListingImageStore, SeedDefaultFieldDefinitions, SeedDefaultCategories}`, `App\Support\NcdaBusinessDirectory\{AutoApproveResolver, RegistrationEligibilityResolver}`, `App\Events\NcdaBusinessListing{Submitted,Approved,Rejected}`, `App\Listeners\SendNcdaBusinessListing{…}Notification`, `App\Listeners\SeedNcdaBusinessDirectoryDefaultsOnInstall`.

- [ ] **Step 1: Copy all service/support/event/listener files** per the mapping, applying the Ruleset. In `ListingService`, verify every reference (`BusinessListing`→`NcdaBusinessListing`, audit-log model, events dispatched, `ListingImageStore`, settings keys `business_directory.*`→`ncda_business_directory.*`).

- [ ] **Step 2: Reuse storage subpath in `ListingImageStore`** — leave `DISK = 'public'` and the `business-directory/{$listing->id}` path UNCHANGED. Add a comment: `// Intentionally reuses the generic module's subpath — see plan Global Constraints (migrated path strings stay valid; generic module is uninstalled for NCDA).`

- [ ] **Step 3: Empty-guard the install-defaults listener.** In `SeedNcdaBusinessDirectoryDefaultsOnInstall`: it must fire only for `moduleKey === 'ncda_business_directory' && isInstalled`, and the seeding must no-op if data already exists. Add at the top of its seeding path:

```php
        if (\App\Models\NcdaBusinessCategory::query()->exists()
            || \App\Models\NcdaBusinessListingFieldDefinition::query()->exists()) {
            return; // migrated data present — do not add default rows on top
        }
```
(Run inside `$event->tenant->run(...)` exactly as the original does.)

- [ ] **Step 4: Wire the events→listeners.** Open the original's registration site (check `app/Providers/EventServiceProvider.php` for a `$listen` array, or `AppServiceProvider`/attribute-based auto-discovery). If explicit, add parallel entries mapping the 3 fork events to their fork listeners AND `ModuleStateChanged` → `SeedNcdaBusinessDirectoryDefaultsOnInstall`. If the repo uses Laravel auto-discovery (no explicit map), the forked listeners are discovered automatically — confirm by checking the original listeners aren't in an explicit map.

- [ ] **Step 5: Copy + transform the tests** → `tests/Feature/Events/NcdaBusinessListingNotificationEventTest.php`, `tests/Feature/Listeners/SendNcdaBusinessListingNotificationsTest.php`, `tests/Unit/Services/NcdaBusinessDirectory/{ListingServiceTest,SeedDefaultCategoriesTest,SeedDefaultFieldDefinitionsTest}.php`, `tests/Feature/Services/NcdaBusinessDirectory/ListingServiceNotificationTest.php`.

- [ ] **Step 6: Run** `vendor/bin/phpunit tests/Unit/Services/NcdaBusinessDirectory tests/Feature/Services/NcdaBusinessDirectory tests/Feature/Events/NcdaBusinessListingNotificationEventTest.php tests/Feature/Listeners/SendNcdaBusinessListingNotificationsTest.php` → PASS.

- [ ] **Step 7: Pint + commit** (stage explicit fork paths only)

```bash
vendor/bin/pint app/Services/NcdaBusinessDirectory app/Support/NcdaBusinessDirectory app/Events/NcdaBusinessListing*.php app/Listeners/SendNcdaBusinessListing*.php app/Listeners/SeedNcdaBusinessDirectoryDefaultsOnInstall.php
git -C <worktree> add app/Services/NcdaBusinessDirectory app/Support/NcdaBusinessDirectory app/Events/NcdaBusinessListing*.php app/Listeners/SendNcdaBusinessListing*.php app/Listeners/SeedNcdaBusinessDirectoryDefaultsOnInstall.php app/Providers/EventServiceProvider.php tests/Unit/Services/NcdaBusinessDirectory tests/Feature/Services/NcdaBusinessDirectory tests/Feature/Events/NcdaBusinessListingNotificationEventTest.php tests/Feature/Listeners/SendNcdaBusinessListingNotificationsTest.php
git -C <worktree> commit -m "feat(ncda-bd): fork services, resolvers, events, listeners"
```
> Omit `EventServiceProvider.php` from the `add` if auto-discovery made it unnecessary.

---

## Task 8: API controllers, request, resources

**Files:** per mapping (3 API controllers, 1 request, 3 resources).

**Interfaces:**
- Produces: `App\Http\Controllers\Api\V1\NcdaBusinessDirectory\{NcdaBusinessDirectoryController(index/fields/categories/show), MyNcdaBusinessListingController(show/store/update/destroy), NearbyNcdaBusinessController(__invoke)}`, `StoreMyNcdaBusinessListingRequest`, `NcdaBusinessListingResource`, `NcdaNearbyBusinessResource`, `NcdaBusinessFieldDefinitionResource`.

- [ ] **Step 1: Copy the 3 controllers + request + 3 resources** per mapping, applying the Ruleset (models, resources, services, settings keys, request class). Route-model binding params: the original binds `{businessListing}` (implicit `BusinessListing`); the fork binds `{ncdaBusinessListing}` typed `NcdaBusinessListing` — update the controller method signatures accordingly (e.g. `show(NcdaBusinessListing $ncdaBusinessListing)`).

- [ ] **Step 2: Copy + transform the API tests** → `tests/Feature/Api/V1/NcdaBusinessDirectory/{NcdaBusinessDirectoryApiTest,MyNcdaBusinessListingApiTest,MyNcdaBusinessListingFieldsPersistenceTest,NearbyNcdaBusinessApiTest,AudienceScopeRetrofitTest}.php` and `tests/Unit/Http/Requests/Api/V1/NcdaBusinessDirectory/StoreMyNcdaBusinessListingRequestTest.php`. (These will fail until routes exist — that's Task 9; the request unit test can pass now.)

- [ ] **Step 3: Run the request unit test** `vendor/bin/phpunit tests/Unit/Http/Requests/Api/V1/NcdaBusinessDirectory/StoreMyNcdaBusinessListingRequestTest.php` → PASS.

- [ ] **Step 4: Pint + commit**

```bash
vendor/bin/pint app/Http/Controllers/Api/V1/NcdaBusinessDirectory app/Http/Requests/Api/V1/NcdaBusinessDirectory app/Http/Resources/Ncda*.php
git -C <worktree> add app/Http/Controllers/Api/V1/NcdaBusinessDirectory app/Http/Requests/Api/V1/NcdaBusinessDirectory app/Http/Resources/Ncda*.php tests/Feature/Api/V1/NcdaBusinessDirectory tests/Unit/Http/Requests/Api/V1/NcdaBusinessDirectory
git -C <worktree> commit -m "feat(ncda-bd): fork API controllers, request, resources"
```

---

## Task 9: API routes + API-tester sync

**Files:**
- Modify: `routes/tenant-api.php`
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`

- [ ] **Step 1: Add imports + route blocks** in `routes/tenant-api.php`. Add `use App\Http\Controllers\Api\V1\NcdaBusinessDirectory\NearbyNcdaBusinessController;` near the existing import. Inside the public `throttle:100,1,api` group (next to the originals):

```php
        // NCDA Business Directory — public discovery (module-gated; kill-switch in controller)
        Route::middleware('module:ncda_business_directory')->prefix('ncda-businesses')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Api\V1\NcdaBusinessDirectory\NcdaBusinessDirectoryController::class, 'index'])
                ->name('api.v1.ncda-businesses.index');
            Route::get('fields', [\App\Http\Controllers\Api\V1\NcdaBusinessDirectory\NcdaBusinessDirectoryController::class, 'fields'])
                ->name('api.v1.ncda-businesses.fields');
            Route::get('categories', [\App\Http\Controllers\Api\V1\NcdaBusinessDirectory\NcdaBusinessDirectoryController::class, 'categories'])
                ->name('api.v1.ncda-businesses.categories');
            Route::get('{ncdaBusinessListing}', [\App\Http\Controllers\Api\V1\NcdaBusinessDirectory\NcdaBusinessDirectoryController::class, 'show'])
                ->whereNumber('ncdaBusinessListing')
                ->name('api.v1.ncda-businesses.show');
        });

        // NCDA Business Directory — nearby GPS (module-gated; kill-switch in controller)
        Route::middleware('module:ncda_business_directory')->prefix('ncda-business-directory')->group(function (): void {
            Route::get('nearby/gps', NearbyNcdaBusinessController::class)
                ->name('api.v1.ncda-business-directory.nearby.gps');
        });
```

Inside the authenticated `['auth:sanctum','throttle:60,1']` group:

```php
        // My NCDA business directory listing (singular — unique(user_id) on ncda_business_listings)
        Route::middleware('module:ncda_business_directory')->group(function (): void {
            Route::get('me/ncda-business-listing', [\App\Http\Controllers\Api\V1\NcdaBusinessDirectory\MyNcdaBusinessListingController::class, 'show'])
                ->name('api.v1.me.ncda-business-listing.show');
            Route::post('me/ncda-business-listing', [\App\Http\Controllers\Api\V1\NcdaBusinessDirectory\MyNcdaBusinessListingController::class, 'store'])
                ->name('api.v1.me.ncda-business-listing.store');
            Route::patch('me/ncda-business-listing', [\App\Http\Controllers\Api\V1\NcdaBusinessDirectory\MyNcdaBusinessListingController::class, 'update'])
                ->name('api.v1.me.ncda-business-listing.update');
            Route::delete('me/ncda-business-listing', [\App\Http\Controllers\Api\V1\NcdaBusinessDirectory\MyNcdaBusinessListingController::class, 'destroy'])
                ->name('api.v1.me.ncda-business-listing.destroy');
        });
```
(Preserve ordering: `fields`/`categories` before `{ncdaBusinessListing}`.)

- [ ] **Step 2: Append the API-tester block** to `descriptions()` in `ApiEndpointDescriptionsSeeder.php`. Copy the verbatim `business_directory` block (the 8 rows) and apply these path substitutions in each `'uri'`: `api/v1/businesses` → `api/v1/ncda-businesses`, `api/v1/me/business-listing` → `api/v1/me/ncda-business-listing`, `api/v1/business-directory/nearby/gps` → `api/v1/ncda-business-directory/nearby/gps`; and in each `'description'` prose, `business_directory.` settings references → `ncda_business_directory.`. Prefix the block comment `// === NCDA Business Directory (module-gated: ncda_business_directory) ===`.

- [ ] **Step 3: Sync + seed**

```bash
php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

- [ ] **Step 4: Run the API tests** (now that routes exist) `vendor/bin/phpunit tests/Feature/Api/V1/NcdaBusinessDirectory` → PASS.

> Note: per project memory, tenant-API `getJson('/api/v1/*')` can 404 without tenant context locally — mirror exactly how the original `BusinessDirectoryApiTest` establishes tenant context (it passes today, so the forked copy will too once routes + module-enabled are set up in the test).

- [ ] **Step 5: Pint + commit**

```bash
vendor/bin/pint routes/tenant-api.php database/seeders/ApiEndpointDescriptionsSeeder.php
git -C <worktree> add routes/tenant-api.php database/seeders/ApiEndpointDescriptionsSeeder.php
git -C <worktree> commit -m "feat(ncda-bd): fork API routes + api-tester entries"
```

---

## Task 10: Admin Livewire (page with listings|categories|fields|settings tabs) + views

**Files:** per mapping (7 admin Livewire components + 7 admin views + 2 shared components).

**Interfaces:**
- Produces: `App\Livewire\Admin\NcdaBusinessDirectory\{NcdaBusinessDirectoryPage(tabbed shell), Index, Detail, Create, CategoriesIndex, FieldsConfig, Settings}` and their blade views under `resources/views/livewire/admin/ncda-business-directory/`.

- [ ] **Step 1: Copy the 7 admin components + views + 2 shared components** per mapping, applying the Ruleset.

- [ ] **Step 2: Extend the fork page's tabs to 4.** In `NcdaBusinessDirectoryPage` (copied from `BusinessDirectoryPage`), make its tab set `listings|categories|fields|settings` and render the forked `FieldsConfig` and `Settings` components as the `fields`/`settings` tab panels in `ncda-business-directory-page.blade.php` (per deliberate-deviation #2). Do NOT create redirect routes or touch the global settings page.

- [ ] **Step 3: Copy + transform the admin tests** → `tests/Feature/Admin/NcdaBusinessDirectory/{IndexTest,DetailTest,CreateTest,CategoriesIndexTest,FieldsConfigTest,SettingsTest}.php` and `tests/Feature/Admin/NcdaBusinessDirectoryPageTest.php`. Update any assertions that referenced global-settings-tab hosting to the fork-page tab hosting.

- [ ] **Step 4: Run** `vendor/bin/phpunit tests/Feature/Admin/NcdaBusinessDirectory tests/Feature/Admin/NcdaBusinessDirectoryPageTest.php` → PASS. (Admin Livewire routes come in Task 12; these tests use `Livewire::test(Component::class)` which does not need routes — per project memory, full-page route rendering is a separate smoke concern handled in Task 12.)

- [ ] **Step 5: Pint + commit**

```bash
vendor/bin/pint app/Livewire/Admin/NcdaBusinessDirectory resources/views/livewire/admin/ncda-business-directory resources/views/components/ncda-business-directory
git -C <worktree> add app/Livewire/Admin/NcdaBusinessDirectory resources/views/livewire/admin/ncda-business-directory resources/views/components/ncda-business-directory tests/Feature/Admin/NcdaBusinessDirectory tests/Feature/Admin/NcdaBusinessDirectoryPageTest.php
git -C <worktree> commit -m "feat(ncda-bd): fork admin Livewire + views (settings/fields as own-page tabs)"
```

---

## Task 11: Public + user Livewire, public controller, views, lang

**Files:** per mapping (public Index LW + view; user Form LW + form/blocked views; `PublicNcdaBusinessShowController` + `public/ncda-businesses/show.blade.php`; lang en/ne).

- [ ] **Step 1: Copy** the public `Index` component + view, the user `Form` component + `form`/`blocked` views, and the lang files, applying the Ruleset.

- [ ] **Step 2: Fork the public show controller** with deliberate-deviation #1 applied: copy `PublicBusinessShowController` → `PublicNcdaBusinessShowController`, apply the Ruleset (model `NcdaBusinessListing`, `NcdaBusinessListingFieldDefinition::TYPE_IMAGE`, settings key `ncda_business_directory`, view `public.ncda-businesses.show`), and **remove** the `ProductListing`/`ProductListingSettings` imports, the `$products` query, and the `'products'` view key. Ensure `public/ncda-businesses/show.blade.php` does not reference `$products`.

- [ ] **Step 3: Copy + transform tests** → `tests/Feature/NcdaBusinessDirectory/{PublicNcdaBusinessShowTest,RegistrationEligibilityResolverTest,DemoSeederTest}.php` (skip/adapt any demo-seeder test if not forking the demo seeder — see note), and `tests/Feature/User/NcdaBusinessListing/FormTest.php`.

- [ ] **Step 4: Run** `vendor/bin/phpunit tests/Feature/NcdaBusinessDirectory tests/Feature/User/NcdaBusinessListing/FormTest.php` → PASS.

- [ ] **Step 5: Pint + commit**

```bash
vendor/bin/pint app/Livewire/Public/NcdaBusinessDirectory app/Livewire/User/NcdaBusinessListing app/Http/Controllers/Web/PublicNcdaBusinessShowController.php resources/views/livewire/public/ncda-business-directory resources/views/livewire/user/ncda-business-listing resources/views/public/ncda-businesses lang/en/ncda_business_directory.php lang/ne/ncda_business_directory.php
git -C <worktree> add app/Livewire/Public/NcdaBusinessDirectory app/Livewire/User/NcdaBusinessListing app/Http/Controllers/Web/PublicNcdaBusinessShowController.php resources/views/livewire/public/ncda-business-directory resources/views/livewire/user/ncda-business-listing resources/views/public/ncda-businesses lang/en/ncda_business_directory.php lang/ne/ncda_business_directory.php tests/Feature/NcdaBusinessDirectory tests/Feature/User/NcdaBusinessListing/FormTest.php
git -C <worktree> commit -m "feat(ncda-bd): fork public + user Livewire, show controller (no product-listings), views, lang"
```

---

## Task 12: Web routes + nav + public menu + SDUI

**Files:**
- Modify: `routes/tenant-web.php`
- Modify: `app/Support/Navigation/AdminNavBuilder.php`
- Modify: `app/Support/Cms/MenuTree.php`
- Modify: `app/Services/Sdui/SduiComposer.php`

- [ ] **Step 1: Add web routes** in `routes/tenant-web.php`. Imports:
```php
use App\Http\Controllers\Web\PublicNcdaBusinessShowController;
use App\Livewire\Admin\NcdaBusinessDirectory\NcdaBusinessDirectoryPage;
use App\Livewire\Admin\NcdaBusinessDirectory\Create as NcdaBusinessDirectoryCreate;
use App\Livewire\Admin\NcdaBusinessDirectory\Detail as NcdaBusinessDirectoryDetail;
use App\Livewire\User\NcdaBusinessListing\Form as NcdaBusinessListingForm;
```
Member self-service block:
```php
Route::middleware(['auth:web', 'module:ncda_business_directory'])->group(function (): void {
    Route::get('/you/my-directory-listing', NcdaBusinessListingForm::class)
        ->name('user.ncda-business-listing.form');
});
```
Public block:
```php
Route::middleware('module:ncda_business_directory')->group(function (): void {
    Route::get('/directory', \App\Livewire\Public\NcdaBusinessDirectory\Index::class)
        ->name('public.ncda-business-directory.index');
    Route::get('/directory/{listing:slug}', PublicNcdaBusinessShowController::class)
        ->name('public.ncda-business-directory.show');
});
```
Admin block (4 tabs; no redirect routes; `create` before numeric `{listing}`):
```php
    Route::middleware('module:ncda_business_directory')->group(function (): void {
        Route::get('/admin/ncda-business-directory/{tab?}', NcdaBusinessDirectoryPage::class)
            ->middleware('admin.permission:ncda_business_directory.view')
            ->where('tab', 'listings|categories|fields|settings')
            ->name('admin.ncda-business-directory.index');
        Route::get('/admin/ncda-business-directory/create', NcdaBusinessDirectoryCreate::class)
            ->middleware('admin.permission:ncda_business_directory.moderate')
            ->name('admin.ncda-business-directory.create');
        Route::get('/admin/ncda-business-directory/{listing}', NcdaBusinessDirectoryDetail::class)
            ->whereNumber('listing')
            ->middleware('admin.permission:ncda_business_directory.view')
            ->name('admin.ncda-business-directory.show');
    });
```
(Do NOT modify the `admin.settings` route whereclause.)

- [ ] **Step 2: Add the admin nav block** in `AdminNavBuilder.php` as a sibling of the `business_directory` block:
```php
            if ($modules['ncda_business_directory'] ?? false) {
                $rawGroups[] = [
                    'title' => __('Business Directory'),
                    'items' => [
                        ['label' => __('Business Listings'), 'route' => 'admin.ncda-business-directory.index', 'permission' => 'ncda_business_directory.view', 'icon' => 'nav-admin-business-directory'],
                    ],
                ];
            }
```

- [ ] **Step 3: Add MenuTree entries** in `MenuTree.php` (mirror the three `business_directory`/`businesses` spots): a default navbar page entry keyed `ncda-directory` (label "Business Directory" / "व्यापार निर्देशिका", module `ncda_business_directory`, placement navbar), a page-key→route map entry `'ncda-directory' => ['route' => 'public.ncda-business-directory.index', 'active_pattern' => 'public.ncda-business-directory.*']`, and a route-name→module map entry `'public.ncda-business-directory.show' => 'ncda_business_directory'`.

- [ ] **Step 4: Add the SDUI nav mapping** in `SduiComposer.php` `NAV_MODULE` const: add `'ncda_business' => 'ncda_business_directory',`.

- [ ] **Step 5: Smoke test the routes** — write `tests/Feature/NcdaBusinessDirectory/RouteRegistrationTest.php`:
```php
<?php

namespace Tests\Feature\NcdaBusinessDirectory;

use Tests\TestCase;

class RouteRegistrationTest extends TestCase
{
    public function test_fork_routes_are_registered(): void
    {
        foreach ([
            'public.ncda-business-directory.index', 'public.ncda-business-directory.show',
            'user.ncda-business-listing.form', 'admin.ncda-business-directory.index',
            'admin.ncda-business-directory.create', 'admin.ncda-business-directory.show',
            'api.v1.ncda-businesses.index', 'api.v1.ncda-businesses.show',
            'api.v1.me.ncda-business-listing.show', 'api.v1.ncda-business-directory.nearby.gps',
        ] as $name) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has($name), "missing route: {$name}");
        }
    }
}
```
Run: `vendor/bin/phpunit tests/Feature/NcdaBusinessDirectory/RouteRegistrationTest.php` → PASS.

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint routes/tenant-web.php app/Support/Navigation/AdminNavBuilder.php app/Support/Cms/MenuTree.php app/Services/Sdui/SduiComposer.php tests/Feature/NcdaBusinessDirectory/RouteRegistrationTest.php
git -C <worktree> add routes/tenant-web.php app/Support/Navigation/AdminNavBuilder.php app/Support/Cms/MenuTree.php app/Services/Sdui/SduiComposer.php tests/Feature/NcdaBusinessDirectory/RouteRegistrationTest.php
git -C <worktree> commit -m "feat(ncda-bd): fork web routes, admin nav, public menu, SDUI mapping"
```

---

## Task 13: Data-migration + cutover commands

**Files:**
- Create: `app/Console/Commands/MigrateNcdaBusinessDirectoryCommand.php`
- Create: `app/Console/Commands/CutoverNcdaBusinessDirectoryCommand.php`
- Test: `tests/Feature/NcdaBusinessDirectory/MigrateCommandTest.php`, `tests/Feature/NcdaBusinessDirectory/CutoverCommandTest.php`

**Interfaces:**
- Produces: `php artisan ncda:business-directory:migrate --tenant=ncda [--dry-run]` (idempotent id-preserving copy `business_* → ncda_business_*`); `php artisan ncda:business-directory:cutover --tenant=ncda [--enable-fork] [--disable-generic]`.

- [ ] **Step 1: Write the failing migrate-command test** (tenant context; seed a few `business_*` rows via the ORIGINAL factories, run the command, assert `ncda_*` rows appear with identical ids; run twice, assert idempotent):

```php
<?php

namespace Tests\Feature\NcdaBusinessDirectory;

use App\Models\BusinessCategory;
use App\Models\BusinessListing;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use Tests\TestCase; // tenant-aware base

class MigrateCommandTest extends TestCase
{
    public function test_copies_rows_id_for_id_and_is_idempotent(): void
    {
        // Arrange: create source rows in the generic tables for the ncda tenant context.
        $cat = BusinessCategory::factory()->create();
        $listing = BusinessListing::factory()->create(['category_id' => $cat->id]);

        // Act
        $this->artisan('ncda:business-directory:migrate', ['--tenant' => 'ncda'])->assertExitCode(0);
        $this->artisan('ncda:business-directory:migrate', ['--tenant' => 'ncda'])->assertExitCode(0); // idempotent

        // Assert
        $this->assertDatabaseHas('ncda_business_categories', ['id' => $cat->id, 'slug' => $cat->slug]);
        $this->assertDatabaseHas('ncda_business_listings', ['id' => $listing->id, 'slug' => $listing->slug, 'category_id' => $cat->id]);
        $this->assertSame(1, NcdaBusinessCategory::count());
        $this->assertSame(1, NcdaBusinessListing::count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        BusinessListing::factory()->create();
        $this->artisan('ncda:business-directory:migrate', ['--tenant' => 'ncda', '--dry-run' => true])->assertExitCode(0);
        $this->assertSame(0, NcdaBusinessListing::count());
    }
}
```
> This test must run in the NCDA tenant context (slug `ncda`). Mirror the tenant setup used by `tests/Feature/BusinessDirectory/SchemaTest.php` and force the tenant slug to `ncda`.

- [ ] **Step 2: Run → fails** (command missing).

- [ ] **Step 3: Implement the migrate command:**

```php
<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateNcdaBusinessDirectoryCommand extends Command
{
    protected $signature = 'ncda:business-directory:migrate {--tenant=ncda : Tenant slug} {--dry-run : Count only, write nothing}';

    protected $description = 'One-time idempotent copy of NCDA business_* rows into ncda_business_* tables.';

    /** Source → fork table map, in FK-safe insertion order. */
    private const TABLES = [
        'business_categories' => 'ncda_business_categories',
        'business_listing_field_definitions' => 'ncda_business_listing_field_definitions',
        'business_listings' => 'ncda_business_listings',
        'business_listing_field_values' => 'ncda_business_listing_field_values',
        'business_directory_audit_logs' => 'ncda_business_directory_audit_logs',
    ];

    public function handle(): int
    {
        $slug = (string) $this->option('tenant');
        if ($slug !== 'ncda') {
            $this->error("Refusing to run for tenant '{$slug}': this fork is NCDA-only.");

            return self::FAILURE;
        }

        $tenant = Tenant::where('slug', $slug)->first();
        if ($tenant === null) {
            $this->error("Tenant '{$slug}' not found.");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $tenant->run(function () use ($dryRun): void {
            foreach (self::TABLES as $src => $dest) {
                $rows = DB::table($src)->get();
                $this->line(($dryRun ? '[dry-run] ' : '')."{$src} → {$dest}: {$rows->count()} rows");
                if ($dryRun || $rows->isEmpty()) {
                    continue;
                }

                $records = $rows->map(fn ($r) => (array) $r)->all();
                $columns = array_keys($records[0]);
                $update = array_values(array_diff($columns, ['id']));

                foreach (array_chunk($records, 500) as $chunk) {
                    DB::table($dest)->upsert($chunk, ['id'], $update);
                }
            }
        });

        $this->info($dryRun ? 'Dry run complete — no rows written.' : 'NCDA business-directory data copied.');

        return self::SUCCESS;
    }
}
```
> `upsert(..., ['id'], $update)` preserves ids (INSERT … ON DUPLICATE KEY UPDATE keyed on the PK), so it is idempotent and also captures edits. FK-safe order comes from the `TABLES` constant.

- [ ] **Step 4: Run migrate-command test → PASS.**

- [ ] **Step 5: Write the failing cutover-command test:**

```php
    public function test_enable_fork_installs_module(): void
    {
        $this->artisan('ncda:business-directory:cutover', ['--tenant' => 'ncda', '--enable-fork' => true])->assertExitCode(0);
        $tenant = \App\Models\Tenant::where('slug', 'ncda')->first();
        $this->assertDatabaseHas('tenant_module', ['tenant_id' => $tenant->id, 'module_key' => 'ncda_business_directory', 'is_installed' => true]);
    }

    public function test_disable_generic_uninstalls_module(): void
    {
        $tenant = \App\Models\Tenant::where('slug', 'ncda')->first();
        app(\App\Services\Modules\ModuleStateService::class)->setInstalled($tenant, 'business_directory', true);
        $this->artisan('ncda:business-directory:cutover', ['--tenant' => 'ncda', '--disable-generic' => true])->assertExitCode(0);
        $this->assertDatabaseHas('tenant_module', ['tenant_id' => $tenant->id, 'module_key' => 'business_directory', 'is_installed' => false]);
    }
```
(Place in `CutoverCommandTest.php` with appropriate NCDA-tenant setup.)

- [ ] **Step 6: Implement the cutover command:**

```php
<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Modules\ModuleStateService;
use Illuminate\Console\Command;

class CutoverNcdaBusinessDirectoryCommand extends Command
{
    protected $signature = 'ncda:business-directory:cutover {--tenant=ncda : Tenant slug} {--enable-fork : Install ncda_business_directory} {--disable-generic : Uninstall business_directory}';

    protected $description = 'Flip NCDA module state: enable the fork and/or disable the generic business_directory.';

    public function handle(ModuleStateService $modules): int
    {
        $slug = (string) $this->option('tenant');
        if ($slug !== 'ncda') {
            $this->error("Refusing to run for tenant '{$slug}': this fork is NCDA-only.");

            return self::FAILURE;
        }

        $tenant = Tenant::where('slug', $slug)->first();
        if ($tenant === null) {
            $this->error("Tenant '{$slug}' not found.");

            return self::FAILURE;
        }

        if (! $this->option('enable-fork') && ! $this->option('disable-generic')) {
            $this->error('Nothing to do — pass --enable-fork and/or --disable-generic.');

            return self::FAILURE;
        }

        if ($this->option('enable-fork')) {
            $modules->setInstalled($tenant, 'ncda_business_directory', true);
            $this->info('Enabled ncda_business_directory for NCDA.');
        }

        if ($this->option('disable-generic')) {
            $modules->setInstalled($tenant, 'business_directory', false);
            $this->info('Disabled business_directory for NCDA.');
        }

        return self::SUCCESS;
    }
}
```

- [ ] **Step 7: Run cutover-command test → PASS.**

- [ ] **Step 8: Pint + commit**

```bash
vendor/bin/pint app/Console/Commands/MigrateNcdaBusinessDirectoryCommand.php app/Console/Commands/CutoverNcdaBusinessDirectoryCommand.php tests/Feature/NcdaBusinessDirectory/MigrateCommandTest.php tests/Feature/NcdaBusinessDirectory/CutoverCommandTest.php
git -C <worktree> add app/Console/Commands/MigrateNcdaBusinessDirectoryCommand.php app/Console/Commands/CutoverNcdaBusinessDirectoryCommand.php tests/Feature/NcdaBusinessDirectory/MigrateCommandTest.php tests/Feature/NcdaBusinessDirectory/CutoverCommandTest.php
git -C <worktree> commit -m "feat(ncda-bd): data-migration + cutover artisan commands"
```

---

## Task 14: Full suite, Pint, adversarial review

- [ ] **Step 1: Full suite** — `composer test` (or `php artisan test`). All green. Investigate any failure; do not proceed with reds.
- [ ] **Step 2: Pint (whole diff)** — `vendor/bin/pint --dirty` clean.
- [ ] **Step 3: Route list sanity** — `php artisan route:list --name=ncda-business` and `--path=directory` show the fork routes with `module:ncda_business_directory` middleware.
- [ ] **Step 4: Adversarial review gate** — dispatch a review agent over the full diff (bugs, missed Ruleset spots, leftover `business_directory` references that should be `ncda_`, leftover product-listings coupling, FK targets pointing at generic tables, index-name collisions, event/listener wiring, API-tester parity). Fix findings before merge.
- [ ] **Step 5: Commit any review fixes**, then this branch is ready for the PR + merge/deploy gate (confirm with the user before merge — reaches production) and the runbook below.

---

## Rollout runbook (post-merge, production — requires per-step user approval)

1. Deploy backend (fork live; generic still on for NCDA; `ncda_*` tables created empty in every tenant DB by the migrations).
2. `php artisan ncda:business-directory:migrate --tenant=ncda --dry-run` → review counts.
3. `php artisan ncda:business-directory:migrate --tenant=ncda` → populate `ncda_*`.
4. `php artisan ncda:business-directory:cutover --tenant=ncda --enable-fork` → fork installed. **Dual-run window opens.**
5. Verify NCDA end-to-end (admin `/admin/ncda-business-directory`, public `/directory`, member `/you/my-directory-listing`, API `/api/v1/ncda-*`) against migrated data.
6. Freeze the generic module's writes for NCDA (set its `business_directory.registration_eligibility`/edit off) to prevent split-brain; release the NCDA mobile app repointed to `/api/v1/ncda-*`.
7. Re-run step 3 to sweep stragglers, then `php artisan ncda:business-directory:cutover --tenant=ncda --disable-generic`. **Window closes.**
8. Confirm NCDA has no `product_listings` installed (expected: none) so step 7 is unblocked.

---

## Self-Review

**Spec coverage:**
- Gate (spec §2) → Tasks 1-3. Schema/namespaces (§3) → Tasks 5-8, 10-11 + Ruleset/mapping. Routes (§4) → Tasks 9, 12. Data migration (§5) → Task 13 migrate cmd. Cutover (§6) → Task 13 cutover cmd + runbook. Testing (§7) → every task's tests + Task 14. Out-of-scope (§8) → deliberate deviations + Global Constraints. Execution model (§9) → per-task commits + Task 14 review gate. ✓ All spec sections mapped.
- Refinements vs spec (recorded): App Store/superadmin UI filtering dropped (unnecessary — `default_sectors => []` already hides it); settings/fields hosted in the fork's own admin page (cleaner isolation). Both are strict improvements, documented in deliberate deviations.

**Placeholder scan:** net-new code (Module diff, config entry, gate inserts, 5 migrations, 2 commands, route blocks, nav/menu/SDUI, permissions) is shown in full. Copy tasks reference exact source→dest + the Ruleset (implementers read source) — not placeholders. Test bodies for net-new are complete; copied tests are transformed copies.

**Type/name consistency:** table names (`ncda_business_*`), route names (`api.v1.ncda-businesses.*`, `public.ncda-business-directory.*`), permission strings, module key, and class renames are consistent across the Ruleset, migrations, routes, and commands. Migrate command's `TABLES` map matches the 5 migration table names exactly. Cutover installs `ncda_business_directory` / disables `business_directory` — matching the gate and manifest keys.
