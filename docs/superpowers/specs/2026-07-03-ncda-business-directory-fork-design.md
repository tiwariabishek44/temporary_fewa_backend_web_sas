# NCDA Business Directory — tenant-exclusive fork of `business_directory`

**Date:** 2026-07-03
**Status:** Approved design → ready for implementation plan
**Module key:** `ncda_business_directory`
**Scope:** Faithful 1:1 fork of the `business_directory` module, gated to the **NCDA tenant only**, replacing the generic module for NCDA, with a one-time copy of NCDA's existing data. Category-typed behaviour (medicine list/request, linking, fixed categories) is explicitly a **later pass**.

---

## 1. Goal & rationale

NCDA needs to evolve the business-directory feature with its own category-driven logic (e.g. a "medicine" category that can list *or request* items, other categories that "link", a fixed set of business categories with room for an "other" bucket). Baking that domain logic into the shared `business_directory` module would leak NCDA's rules onto every other tenant.

The solution is a **full physical fork**: duplicate the entire module into a new namespace with new tables under a new module key, and make that key available to **NCDA only**. NCDA runs the fork; every other tenant keeps the untouched generic module. Future NCDA changes land in the fork and cannot affect anyone else.

### Decisions locked during brainstorming

| Decision | Choice |
|---|---|
| Module key | `ncda_business_directory` (superadmin name "NCDA Business Directory"; NCDA nav label "Business Directory") |
| For NCDA | **Replaces** the generic `business_directory` (generic uninstalled for NCDA, fork installed) |
| Other tenants | Untouched — keep the generic module; the fork is invisible/un-installable to them |
| Existing data | **Migrate** NCDA's current listings into the fork's tables (one-time, idempotent, non-destructive) |
| API paths | **Fresh** `/api/v1/ncda-*` paths; NCDA mobile app repointed as a follow-up (separate mobile-repo PR/release) |
| Scope now | **Faithful 1:1 fork only** — parity; no new behaviour |
| Isolation strategy | **Full duplication** (no shared base class, no feature flags) — the price of "update without affecting" |
| Gate mechanism | New `only_tenants` manifest allowlist enforced in `Settings::isModuleEnabled()` |
| `product_listings` | NCDA does **not** use it → generic module uninstalls cleanly (no dependent blocker) |
| Storage subpath | **Reuse** the existing `business-directory/` subpath (zero file copying) |
| Cutover | **Dual-run window** kept short; old module's writes frozen during it to avoid split-brain |

---

## 2. The NCDA-only gate (`only_tenants`)

There is no per-tenant allowlist in the system today — module availability is `manifest → sector → install`, and a sector is a one-to-many broadcast shared by multiple tenants. NCDA sits on a shared/custom sector that cannot be verified from the repo, so **sector gating cannot guarantee exclusivity**.

We add a new first-class manifest concept, `only_tenants`, that *bypasses* sector gating and hard-locks a module to named tenant slugs. Enforcement is centralised at the single chokepoint every route/nav/API check funnels through: `Settings::isModuleEnabled()`.

### Touch points

1. **`config/modules.php`** — new entry:
   ```php
   'ncda_business_directory' => [
       'name' => 'NCDA Business Directory',
       'icon' => 'building-storefront',
       'color' => 'teal',
       'category' => 'Content',
       'default_sectors' => [],            // never broadcast to any sector
       'default_install' => false,
       'only_tenants' => ['ncda'],         // NEW — hard allowlist by tenant slug
       'plan_capability' => 'content',
   ],
   ```
2. **`Settings::isModuleEnabled()`** (`app/Support/Settings/Settings.php`) — after the install-state gate and before the sector gate:
   ```php
   $only = config("modules.{$module}.only_tenants");
   if (is_array($only) && $only !== []) {
       $slug = tenant()?->slug;
       if ($slug === null || ! in_array($slug, $only, true)) {
           return false;                    // hard runtime gate: routes 404, nav hidden, API 403
       }
   }
   ```
3. **`Module::fromArray()`** (`app/Support/Modules/Module.php`) — parse `only_tenants` onto the value object (default `[]`).
4. **`ModuleStateService::guardSectorAllowsModule()`** (`app/Services/Modules/ModuleStateService.php`) — a module with a non-empty `only_tenants`:
   - is **install-eligible** for a listed tenant *without* requiring a `module_sector` row, and
   - is **refused** for any tenant whose slug is not listed.
5. **App Store & superadmin availability** — `AppStorePage` / `AppStoreDetailPage` and superadmin `Tenants\TenantDetail` module tab filter out `only_tenants` modules unless the current/target tenant slug matches, so the module never appears for other tenants even if they share a matching sector.

### Why this is robust
Because `default_sectors => []`, the module is never seeded into any sector; the allowlist is the sole path in. The gate therefore does **not** depend on unknown production sector data. `only_tenants` is reusable for any future single-tenant module.

### NCDA identification
NCDA is identified by **`tenant()?->slug === 'ncda'`** (a first-class central column). No code constant exists today; this is the reliable, net-new pattern. (Do not rely on `tenant()->id`, which is not guaranteed to equal the slug for normally-provisioned tenants.)

---

## 3. Schema & namespaces (full duplication)

### Tables (tenant DB) — identical columns to originals, `ncda_` prefixed

| Original | Fork |
|---|---|
| `business_listings` | `ncda_business_listings` |
| `business_categories` | `ncda_business_categories` |
| `business_listing_field_definitions` | `ncda_business_listing_field_definitions` |
| `business_listing_field_values` | `ncda_business_listing_field_values` |
| `business_directory_audit_logs` | `ncda_business_directory_audit_logs` |

**Migrations:** author **5 fresh consolidated create-migrations** in `database/migrations/tenant/`, each producing the table's *current final shape* (folding in the 13 originals' incremental moderation/category/image/nullable ALTERs). They run for every tenant (empty tables everywhere; only NCDA populates them — consistent with how the original module already behaves). Keeping columns identical to the originals makes the data copy a straight `INSERT … SELECT`.

### Code (new namespaces, zero shared code)

| Layer | Original | Fork |
|---|---|---|
| Models | `App\Models\BusinessListing`, `BusinessCategory`, `BusinessListingFieldDefinition`, `BusinessListingFieldValue`, `BusinessDirectoryAuditLog` | `App\Models\NcdaBusinessListing`, `NcdaBusinessCategory`, `NcdaBusinessListingFieldDefinition`, `NcdaBusinessListingFieldValue`, `NcdaBusinessDirectoryAuditLog` |
| Services | `App\Services\BusinessDirectory\{ListingService, SlugGenerator, ListingImageStore, SeedDefaultFieldDefinitions, SeedDefaultCategories}` | `App\Services\NcdaBusinessDirectory\*` |
| Support | `App\Support\BusinessDirectory\{AutoApproveResolver, RegistrationEligibilityResolver}` | `App\Support\NcdaBusinessDirectory\*` |
| Livewire (admin) | `App\Livewire\Admin\BusinessDirectory\{BusinessDirectoryPage, Index, Detail, Create, CategoriesIndex, FieldsConfig, Settings}` | `App\Livewire\Admin\NcdaBusinessDirectory\*` |
| Livewire (public) | `App\Livewire\Public\BusinessDirectory\Index` | `App\Livewire\Public\NcdaBusinessDirectory\Index` |
| Livewire (user) | `App\Livewire\User\BusinessListing\Form` | `App\Livewire\User\NcdaBusinessListing\Form` |
| Public controller | `App\Http\Controllers\Web\PublicBusinessShowController` | `App\Http\Controllers\Web\PublicNcdaBusinessShowController` |
| API controllers | `App\Http\Controllers\Api\V1\BusinessDirectory\{BusinessDirectoryController, MyBusinessListingController, NearbyBusinessController}` | `App\Http\Controllers\Api\V1\NcdaBusinessDirectory\*` |
| API request | `StoreMyBusinessListingRequest` | `StoreMyNcdaBusinessListingRequest` |
| Resources | `BusinessListingResource`, `NearbyBusinessResource`, `BusinessFieldDefinitionResource` | `NcdaBusinessListingResource`, `NcdaNearbyBusinessResource`, `NcdaBusinessFieldDefinitionResource` |
| Events | `BusinessListing{Submitted,Approved,Rejected}` | `NcdaBusinessListing{Submitted,Approved,Rejected}` |
| Listeners | `SendBusinessListing{Submitted,Approved,Rejected}Notification`, `SeedBusinessDirectoryDefaultsOnInstall` | `Ncda…` equivalents |
| Policy | `BusinessListingPolicy` | `NcdaBusinessListingPolicy` (registered in `AppServiceProvider`) |
| Views | `resources/views/livewire/{admin,public,user}/…business-directory…`, `components/business-directory/*` | `…/ncda-business-directory/…`, `components/ncda-business-directory/*` |
| Lang | `lang/en/business_directory.php`, `lang/ne/business_directory.php` | `lang/en/ncda_business_directory.php`, `lang/ne/ncda_business_directory.php` |
| Factories | `BusinessListingFactory`, `BusinessCategoryFactory` | `NcdaBusinessListingFactory`, `NcdaBusinessCategoryFactory` |

### Permissions (`RolesAndPermissionsSeeder`)
Six new permissions, group `ncda_business_directory`:
`ncda_business_directory.view`, `.moderate`, `.fields.manage`, `.settings.manage`, `.categories.view`, `.categories.manage`.

### App-settings keys (tenant `app_settings`, prefix `ncda_business_directory.`)
`public_enabled`, `audience_scope`, `registration_eligibility`, `auto_approve`, `gps_enabled`, `location_required_depth` — mirrored from the originals; defaults seeded on install by the forked `SeedNcdaBusinessDirectoryDefaultsOnInstall` listener.

### Visibility wiring
- `AdminNavBuilder` — new `if ($modules['ncda_business_directory'] ?? false)` block → "Business Directory" nav item, perm `ncda_business_directory.view`.
- `MenuTree` — public navbar page key for the fork's `/directory` route.
- `SduiComposer` — NCDA-aware mapping so any SDUI "business" section for NCDA resolves to the fork (verify/adjust the `'business' => 'business_directory'` map).

---

## 4. Routes (fresh paths — required)

Laravel resolves a URI+method to exactly one route **before** middleware runs, so the fork cannot reuse `/businesses`, `/you/my-business-listing`, or `/api/v1/businesses` (those routes are registered once, globally). The fork uses distinct paths, each gated `middleware('module:ncda_business_directory')` (which, via `only_tenants`, 404s/403s for non-NCDA):

**Web (`routes/tenant-web.php`):**
- `GET /directory` → `Public\NcdaBusinessDirectory\Index` — `public.ncda-business-directory.index`
- `GET /directory/{listing:slug}` → `PublicNcdaBusinessShowController` — `public.ncda-business-directory.show`
- `GET /you/my-directory-listing` → `User\NcdaBusinessListing\Form` — `user.ncda-business-listing.form` (middleware `auth:web` + `module:ncda_business_directory`)
- `GET /admin/ncda-business-directory/{tab?}` → `Admin\NcdaBusinessDirectory\NcdaBusinessDirectoryPage` — `admin.ncda-business-directory.index` (perm `ncda_business_directory.view`)
- `.../create` (perm `ncda_business_directory.moderate`), `.../{listing}` detail
- Admin settings tabs whitelist gains `ncda-business-directory` and `ncda-business-directory-fields`.

**API (`routes/tenant-api.php`):**
- `prefix('ncda-businesses')`: `index`, `fields`, `categories`, `show {ncdaBusinessListing}` → `api.v1.ncda-businesses.*`
- `prefix('ncda-business-directory')`: `nearby/gps` → `api.v1.ncda-business-directory.nearby.gps`
- Authenticated: `GET|POST|PATCH|DELETE /api/v1/me/ncda-business-listing` → `api.v1.me.ncda-business-listing.{show,store,update,destroy}`

**`ApiEndpointDescriptionsSeeder`:** add a new `// === NCDA Business Directory (module-gated: ncda_business_directory) ===` block describing every fork endpoint (mandatory per repo convention; run `php artisan apis:sync`).

---

## 5. Data migration (NCDA existing listings → fork tables)

A tenant-scoped artisan command **`php artisan ncda:business-directory:migrate`** (copy logic, not a blind schema migration):

- **Guarded:** aborts unless `tenant()?->slug === 'ncda'`.
- **Idempotent:** `updateOrCreate` keyed by the original row id, **preserving ids** so foreign keys stay intact across tables.
- **FK order,** one DB transaction: `business_categories` → `business_listing_field_definitions` → `business_listings` → `business_listing_field_values` → `business_directory_audit_logs`, each into its `ncda_` counterpart.
- **Images:** the fork's `NcdaListingImageStore` **reuses the same relative storage subpath** (`business-directory/…` within NCDA's per-tenant disk), so migrated `banner_path`/`profile_path` strings remain valid with **zero file copying**. New uploads by the fork write to the same subdir; since the generic module is disabled for NCDA, nothing conflicts, and other tenants never touch it (storage is per-tenant).
- **Non-destructive:** source `business_*` rows are left intact as a rollback safety net.
- `--dry-run` prints counts without writing.

**Alternative considered (rejected for now):** new `ncda-business-directory/` storage subpath + a file-copy step. Cleaner physical separation but adds file-copy risk; chosen only if physical footprint separation later becomes a requirement.

---

## 6. Replace cutover (NCDA only) — ordered to protect the live mobile app

The new `/api/v1/ncda-*` endpoints don't exist until the backend deploys, and the old endpoints stop for NCDA once the generic module is disabled. That creates an unavoidable **dual-run window** where NCDA briefly has both modules enabled. Sequence keeps mobile alive throughout:

1. **Deploy backend** — fork code live; generic still on for NCDA. Empty `ncda_*` tables now exist in every tenant DB.
2. **Run `ncda:business-directory:migrate`** in NCDA context → `ncda_*` populated from `business_*`.
3. **Enable fork for NCDA** — superadmin `Tenants → NCDA → Modules → install ncda_business_directory` (install-eligible via `only_tenants`). *Dual-run window opens.*
4. **Verify** the fork end-to-end for NCDA (admin CRUD/moderation, public `/directory`, member self-service, `/api/v1/ncda-*`) against the migrated data.
5. **Release NCDA mobile** repointed to `/api/v1/ncda-*` (separate mobile-repo PR/release).
6. **Disable generic for NCDA** — `ModuleStateService::setInstalled(NCDA, 'business_directory', false)`. Clean (NCDA has no `product_listings` dependent). Old `/businesses` routes now 404 for NCDA; its nav item disappears. *Window closes; replace complete.*

**Split-brain guard during the window:** freeze the generic module's writes for NCDA by turning off its `business_directory.registration_eligibility` / edit path (or `public_enabled`) so no new data lands in the old tables while both are visible. Re-run the migration just before step 6 to sweep any stragglers.

---

## 7. Testing

- **Parity suite:** duplicate the existing Business Directory tests into `tests/**/NcdaBusinessDirectory/`, adapted to the new namespace, routes, tables, and `ncda_business_directory.*` permissions. Covers admin (Index/Detail/Create/CategoriesIndex/FieldsConfig/Settings), API (directory/my-listing/nearby/audience-scope), public show, user form, install listener, events/listeners, services, and model.
- **New tests:**
  - `only_tenants` gate — NCDA gets the module (routes 200, nav shown, installable); a non-NCDA tenant gets 404 on the routes and cannot install it (`guardSectorAllowsModule` refuses).
  - `ncda:business-directory:migrate` — idempotent (second run no-ops), id-preserving, correct FK order, `--dry-run` writes nothing.
  - Replace cutover — after enabling fork and disabling generic, NCDA sees only the fork; generic `/businesses` 404s for NCDA.
- **Conventions:** follow the repo's tenant-test patterns (isolated per-worktree test DB, own vendor + `dump-autoload` in the worktree per project memory, tenant context via the established helpers).

---

## 8. Explicitly out of scope (later passes)

- **Category-typed behaviour** — the medicine list/request, "link", and fixed-category-set logic. Phase 2, "when needed." This fork delivers the isolated foundation only.
- **NCDA mobile app code** — a separate mobile-repo PR/release repoints the app to `/api/v1/ncda-*`. This spec provides the endpoints, `ApiEndpointDescriptionsSeeder` entries, and a hand-off note.
- **`product_listings`** — NCDA doesn't use it; untouched.

---

## 9. Execution model & control gates

Per the project's subagent-orchestration and feature-lifecycle rules:

- **Isolation:** all work in the `feature/ncda-business-directory` worktree/branch (already created). Commits chain a branch guard (`[ "$(git branch --show-current)" = "feature/ncda-business-directory" ]`) and stage **explicit paths only** (never `git add -A`/`.`), because `web/main` carries unrelated untracked WIP.
- **Parallel implementer subagents** (independent slices): (a) models + 5 migrations + factories; (b) services + support + events/listeners + policy; (c) Livewire admin/public/user + views + lang; (d) API controllers + requests + resources + routes + `ApiEndpointDescriptionsSeeder`; (e) config/modules + `only_tenants` gate wiring (Settings/Module/ModuleStateService/AppStore) + permissions + nav/menu/SDUI; (f) `ncda:business-directory:migrate` command; (g) the test suite.
- **Review gate:** an adversarial review agent must pass on the diff before merge (green tests alone are insufficient).
- **Merge/deploy gate:** confirm with the user before merge; the NCDA rollout (§6) reaches production and requires explicit per-step approval.
- **Downstream check at rollout:** confirm NCDA has no `product_listings` installed (expected: none) before step 6.

---

## 10. Open items to confirm at rollout (non-blocking for build)

- NCDA's actual `sector_id` — not needed for the gate (allowlist bypasses sector), but good to record.
- Exact NCDA tenant slug is `ncda` (verify against central `tenants.slug`).
- Timing of the mobile release relative to step 6 (keep the dual-run window short).
