# Saving Schemes Module — Design Spec

**Date:** 2026-06-07
**Module key:** `saving_schemes`
**Branch:** `worktree-feature+saving-schemes` (based on `origin/main` at `e0495b8`)
**Sector:** existing `cooperative` sector (no new sector required)
**Reference module:** `professionals` (mirrored end-to-end) + `loans` (manifest/Finance conventions)

## Purpose

A tenant-scoped catalogue of **savings schemes** (बचत किसिम) that a cooperative offers to its members — e.g. नियमित बचत, अनिवार्य बचत, मुद्दती बचत, बाल बचत. Each scheme records its name, type/category, annual interest rate, deposit/maturity duration, and a description, in both English and Nepali. Schemes are managed by tenant admins and published to a public website page and a public REST API for the mobile app, mirroring the official **"बचत किसिमको सर्त सम्बन्धी विवरण"** sheet cooperatives publish.

Reference screenshot lives at `saving_schema.png` (repo root, untracked) and `/tmp/saving_schema.png`.

## Scope (in)

- New `saving_schemes` module attached to the existing `cooperative` sector (Finance category).
- Admin-configurable **scheme categories** (per-tenant CRUD).
- **Fixed-column** scheme model — no JSON custom fields; six bilingual/typed content fields + meta.
- **Single annual interest rate** as a typed decimal (sortable by the mobile app).
- **One free-text bilingual "deposit duration" field** (पुगिकरण अवधि) — replaces structured min-balance/deposit/tenure columns by explicit user decision.
- **Draft / active / closed** lifecycle + `is_published` visibility flag (no approval workflow, no cron).
- Tenant admin Livewire UI: schemes list/create/edit + categories list/edit, under one admin section with a tab nav.
- Admin sidebar **menu item** (module-gated) in `resources/views/layouts/dashboard.blade.php`.
- Public **REST API** (no auth, module-gated): list schemes, show scheme, list categories.
- Public **website page** (`/saving-schemes` card grid → `/saving-schemes/{id}` detail) on the tenant subdomain.
- **App-integration markdown doc** for the Flutter team.
- Fast test suite (~12 tests) — feature + unit only; no goldens, no browser, no end-to-end mobile.

## Scope (out)

- Member-level savings **accounts / balances / transactions / passbooks** — this module describes scheme *terms*, it does not track individual member deposits. (A future `savings_accounts` module would own that.)
- Interest **calculation method**, **compounding/payout frequency**, **minimum balance**, **minimum/monthly deposit amounts**, **numeric tenure** — explicitly dropped by the user; only the free-text deposit-duration field remains.
- Per-scheme **FAQ / Q&A** repeater and a bilingual **conditions/सर्त** field — dropped by the user (description field is sufficient).
- Per-scheme **image / icon** — text-only by user decision; no media handling.
- Rich-text (Trix/HTML) bodies — description & deposit-duration are **plain multiline text** to keep public pages safe and Alpine-free.
- Authenticated/member-only API access — schemes are public info.
- Interest **rate ranges** or **tiered rate tables** — single fixed % only.
- SQL filtering by anything other than the fixed columns (category, status, name search).

## Architecture

### 1. Module wiring

**`config/modules.php` entry** (added near `loans`, in the Finance group), shape mirrors `loans`:

```php
'saving_schemes' => [
    'name' => 'Saving Schemes',
    'description' => 'Cooperative savings-scheme catalogue (बचत किसिम) — types, interest rates, and deposit terms.',
    'icon' => 'bank',
    'color' => '#0F766E',
    'category' => 'Finance',
    'default_sectors' => ['cooperative'],
    'default_install' => false,
    'plan_capability' => 'finance',
    'permissions' => [
        'saving_schemes.view',
        'saving_schemes.create',
        'saving_schemes.update',
        'saving_schemes.delete',
    ],
    'routes' => [
        'admin_prefix' => 'admin/saving-schemes',
        'api_prefix' => 'api/v1/saving-schemes',
    ],
    'version' => '1.0',
],
```

**Sector attachment.** `cooperative` already exists and is referenced by 8+ modules, so **no sector migration is needed**. The module joins the sector via the manifest `default_sectors` key; existing tenants pick it up through the standard config→DB module-sync path (the same mechanism that syncs `module_sector` / `tenant_module`). Build sequence includes running the project's module-sync seeder/command so the module appears in the superadmin App Store for `cooperative` tenants. *(Implementer: confirm the exact sync command — it is the one already used when a manifest entry is added; do not hand-edit pivots.)*

**Permissions** (`saving_schemes.view|create|update|delete`) are registered from the manifest `permissions` key through the existing permission-registration path and assigned to the tenant admin role by the roles/permissions seeder. Categories management reuses the same `create|update|delete` permissions (no separate category permission set). `view` gates read-only admin pages.

**Module gating.** All admin, API, and public routes are wrapped in `Route::middleware('module:saving_schemes')`; disabled tenants get 404 (existing `CheckModuleEnabled` behaviour: plan ∧ tenant_module → allow, else 404).

### 2. Database schema (2 migrations, tenant-scoped)

Both migrations live in `database/migrations/tenant/` (per-tenant module tables, same location as `loans` and `professionals`). Reversible `down()` drops tables in reverse FK order.

#### 2.1 `2026_06_07_000001_create_saving_scheme_categories_table.php`
```
id                bigint pk
name_en           string(150)
name_ne           string(150)
description_en    text     nullable
description_ne    text     nullable
position          unsignedSmallInt default 0
is_active         bool             default true
created_at, updated_at

index (is_active, position)
```

#### 2.2 `2026_06_07_000002_create_saving_schemes_table.php`
```
id                        bigint pk
saving_scheme_category_id fk -> saving_scheme_categories  (restrictOnDelete)
name_en                   string(200)
name_ne                   string(200)
interest_rate             decimal(5,2)                    (annual %, e.g. 8.50)
deposit_terms_en          text     nullable               (deposit/maturity duration — पुगिकरण अवधि, free text)
deposit_terms_ne          text     nullable
description_en            text     nullable
description_ne            text     nullable
status                    enum('draft','active','closed') default 'active'
is_published              bool                            default false
published_at              timestamp nullable
sort_order                unsignedInteger                 default 0
created_by_admin_id       fk -> admin_users  nullable (nullOnDelete)
created_at, updated_at, deleted_at  (soft deletes)

indexes:
  (saving_scheme_category_id, is_published)
  (status, is_published)
  (sort_order)
```

**Public scope** (used by the API + public site): `is_published = true AND status = 'active'`, ordered by `sort_order`, then `id desc`.

### 3. Backend layer

**Models** (`app/Models/`):
- `SavingScheme` — `use SoftDeletes`. Relations: `category()` (BelongsTo `SavingSchemeCategory`), `creator()` (BelongsTo `AdminUser`, `created_by_admin_id`). Casts: `interest_rate` → `decimal:2`, `is_published` → `bool`, `published_at` → `datetime`. Status consts `STATUS_DRAFT|ACTIVE|CLOSED`. Scopes: `published()` (`is_published = true`), `active()` (`status = active`), `publicVisible()` (= `published()->active()`), `byCategory($id)`, `search($term)` (LIKE over `CONCAT(name_en,' ',name_ne)`), `ordered()` (`sort_order`, `id desc`). A `markPublishState()` mutator-helper sets `published_at` when `is_published` flips true (cleared when false).
- `SavingSchemeCategory` — Relations: `schemes()` (HasMany, ordered by `sort_order`). Casts: `is_active` → `bool`, `position` → `int`. Scope: `active()` (`is_active = true`, ordered by `position`).

**No service layer required** — CRUD is thin enough to live in the Livewire components and API controllers directly (matches the simplest modules; avoids YAGNI service classes). Validation lives in Form Requests for the API and inline `$this->validate()` rules in Livewire.

### 4. Tenant admin UI (Livewire)

Routes under `Route::middleware('module:saving_schemes')->prefix('admin/saving-schemes')->name('admin.saving-schemes.')` in `routes/tenant-web.php`:

| Page | Component | Permission |
|---|---|---|
| `/admin/saving-schemes` | `SavingSchemeTable` (list, filter by category + status, search) | `saving_schemes.view` |
| `/admin/saving-schemes/create` | `SavingSchemeCreate` | `saving_schemes.create` |
| `/admin/saving-schemes/{id}/edit` | `SavingSchemeEdit` | `saving_schemes.update` |
| `/admin/saving-schemes/categories` | `SavingSchemeCategoryTable` | `saving_schemes.view` |
| `/admin/saving-schemes/categories/create` | `SavingSchemeCategoryCreate` | `saving_schemes.create` |
| `/admin/saving-schemes/categories/{id}/edit` | `SavingSchemeCategoryEdit` | `saving_schemes.update` |

Both the schemes list and the categories list render the same **tab nav** at the top ("Schemes" | "Categories") so they read as one admin section. Delete is a row action on each table guarded by `saving_schemes.delete`; deleting a category that still has schemes is blocked (FK `restrictOnDelete`) with a friendly "N schemes use this category" message rather than a 500.

Form fields:
- **Bilingual pairs** side-by-side (EN / NE) for `name`, `deposit_terms`, `description`.
- **Category** `<select>` (active categories), **interest_rate** numeric input (step 0.01, 0–100), **status** select (draft/active/closed), **is_published** toggle, **sort_order** numeric.

All admin views use theme tokens per project convention: `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`. Sharp edges, no `dark:` variants. Components gate on permissions in `mount()` via `PermissionHelper::adminCan($admin, 'saving_schemes.*')` in addition to the route middleware.

### 5. Admin sidebar menu

Add a module-gated group to the `$rawGroups` array in `resources/views/layouts/dashboard.blade.php` (same shape as the `loans` block at lines ~259-274):

```php
if ($modules['saving_schemes'] ?? false) {
    $rawGroups[] = [
        'title' => __('nav.admin.saving_schemes'),
        'icon' => 'nav-admin-saving-schemes',
        'items' => [
            ['label' => __('nav.admin.saving_schemes_list'), 'route' => 'admin.saving-schemes.index', 'permission' => 'saving_schemes.view', 'icon' => 'nav-admin-saving-schemes'],
            ['label' => __('nav.admin.saving_scheme_categories'), 'route' => 'admin.saving-schemes.categories', 'permission' => 'saving_schemes.view', 'icon' => 'nav-admin-saving-schemes'],
        ],
    ];
}
```

Nav labels are bilingual via `lang/en/nav.php` + `lang/ne/nav.php` (`nav.admin.saving_schemes`, `nav.admin.saving_schemes_list`, `nav.admin.saving_scheme_categories`). Reuse an existing Phosphor icon (e.g. `bank`) if a dedicated `nav-admin-saving-schemes` icon asset is not added.

### 6. API endpoints (public, module-gated)

Registered under `Route::middleware('module:saving_schemes')` in `routes/tenant-api.php`. Responses use `ApiResponse::success($data, $meta)`; lists wrap items under `data.items` + `meta.cursors`; single resources call `->resolve()`. Bilingual fields return both `_en` and `_ne`; an optional `?lang=en|ne` is accepted for parity with other endpoints but both values are always present.

| Method | Path | Notes |
|---|---|---|
| GET | `/api/v1/saving-schemes` | Cursor-paginated. Query: `category` (id), `q` (name substring), `limit` (default 20, max 50). Only public-visible (`is_published AND status=active`). Ordered by `sort_order`. |
| GET | `/api/v1/saving-schemes/{id}` | Single public-visible scheme (with category). 404 if not published/active. |
| GET | `/api/v1/saving-scheme-categories` | Active categories (id, name_en, name_ne) for filter UI. |

**Controllers** (`app/Http/Controllers/Api/`): `ApiSavingSchemeController` (`index`, `show`), `ApiSavingSchemeCategoryController` (`index`).

**Resources** (`app/Http/Resources/`):
- `SavingSchemeResource` — `id`, `name_en/ne`, `category` (id + name_en/ne via `whenLoaded`), `interest_rate` (float), `deposit_terms_en/ne`, `description_en/ne`, `status`.
- `SavingSchemeCategoryResource` — `id`, `name_en/ne`, `description_en/ne`.

**API Tester sync (non-negotiable).** The same commit that adds these routes MUST append three matching entries to `database/seeders/ApiEndpointDescriptionsSeeder.php` (list, show, categories) with markdown descriptions (auth=none, module-gated, params, response shape, error codes). Run `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder` locally; the deploy pipeline runs both.

### 7. Public website page

Public, non-admin routes on the tenant subdomain in `routes/tenant-web.php` under `module:saving_schemes`:

- `GET /saving-schemes` — `SavingSchemePublicController@index`. Blade **card grid**: category filter chips + each card shows name (locale-aware), category badge, interest rate, and deposit duration. Cards link to detail.
- `GET /saving-schemes/{id}` — `SavingSchemePublicController@show`. Blade **detail**: name, category, interest rate, deposit duration, full description.

Views in `resources/views/public/saving-schemes/{index,show}.blade.php`, extending the public layout. **No Alpine.js** — the category filter is plain `<a>`/`<form>` GET links, not `x-data` (public layout ships no Alpine per project constraint). Bilingual rendering uses the request locale with the other-language value as fallback. Disabled module → 404.

### 8. App-integration markdown doc

`docs/30-modules/saving-schemes/api-integration.md` — a guide for the Flutter mobile team:
- Overview + module gating (404 when disabled).
- The three endpoints with method, path, auth (none), query params, and `?lang` behaviour.
- The response **envelope** shape (`success`/`data`/`meta`/`errors`), with concrete sample JSON for list (`data.items` + `meta.cursors`), show, and categories.
- Field dictionary (types, bilingual suffixes, `interest_rate` is a number, `deposit_terms_*`/`description_*` are free text).
- Error codes (404 not-found/module-off, 422 invalid `limit`).
- Cursor-pagination usage (`meta.cursors.next` → `?cursor=`).

### 9. Testing strategy

**Goal:** ~12 tests, feature + unit only. SQLite in-memory + `RefreshDatabase`. Tenant API feature tests use `withoutMiddleware` to bypass central-domain guards (project tenant-test pattern); per project memory, tenant `/api/v1/*` calls can 404 without tenant context, so where that bites, the behaviour is asserted at the **controller/model-scope level** instead of a full HTTP round-trip.

**Unit** (`tests/Unit/Modules/SavingSchemes/`):
1. `SavingSchemeScopeTest` — `publicVisible()` returns only `is_published && status=active`; `search()` matches en + ne; `ordered()` honours `sort_order`.
2. `SavingSchemePublishStateTest` — flipping `is_published` true sets `published_at`; false clears it.

**Feature — Admin** (`tests/Feature/Modules/SavingSchemes/`):
3. List renders + filters by category and status + search (permission `view`).
4. Create persists a scheme with bilingual fields + category + rate (permission `create`); unauthorized role → 403.
5. Edit updates fields; publish toggle reflects in `is_published`/`published_at`.
6. Delete removes a scheme; deleting an in-use category is blocked with a friendly message.

**Feature — Category CRUD:**
7. Create/edit a category; inactive categories are excluded from the scheme-form select.

**Feature — Public API:**
8. List returns only public-visible schemes, cursor-paginated, ordered by `sort_order`; `category` + `q` filters work.
9. Show returns 404 when not published/active; 200 with category when public.
10. Categories index returns only active categories.

**Feature — Public site:**
11. `/saving-schemes` renders published schemes as cards + category filter; drafts absent.
12. `/saving-schemes/{id}` renders a published scheme; 404 for draft.

### 10. File layout

```
app/
  Models/
    SavingScheme.php
    SavingSchemeCategory.php
  Http/Controllers/
    Api/
      ApiSavingSchemeController.php
      ApiSavingSchemeCategoryController.php
    Web/
      SavingSchemePublicController.php
  Http/Requests/SavingSchemes/
    StoreSavingSchemeRequest.php          (API validation; Livewire uses inline rules)
  Http/Resources/
    SavingSchemeResource.php
    SavingSchemeCategoryResource.php
  Livewire/Admin/SavingSchemes/
    SavingSchemeTable.php
    SavingSchemeCreate.php
    SavingSchemeEdit.php
    SavingSchemeCategoryTable.php
    SavingSchemeCategoryCreate.php
    SavingSchemeCategoryEdit.php
config/
  modules.php                              (entry added)
database/
  migrations/tenant/
    2026_06_07_000001_create_saving_scheme_categories_table.php
    2026_06_07_000002_create_saving_schemes_table.php
  seeders/
    SavingSchemeCategorySeeder.php         (starter categories: regular/नियमित, compulsory/अनिवार्य, fixed/मुद्दती, child/बाल)
    ApiEndpointDescriptionsSeeder.php      (updated: 3 new entries)
    RolesAndPermissionsSeeder.php          (saving_schemes.* assigned to admin role, if not auto from manifest)
lang/
  en/saving_schemes.php, ne/saving_schemes.php   (form labels, status, help text)
  en/nav.php, ne/nav.php                          (nav.admin.saving_schemes* keys)
resources/views/
  livewire/admin/saving-schemes/
    saving-scheme-table.blade.php
    saving-scheme-form.blade.php           (shared by create/edit)
    saving-scheme-category-table.blade.php
    saving-scheme-category-form.blade.php
    _tabs.blade.php                        (Schemes | Categories tab nav)
  public/saving-schemes/
    index.blade.php
    show.blade.php
  layouts/dashboard.blade.php              (nav group added)
routes/
  tenant-web.php                           (admin + public-site routes added)
  tenant-api.php                           (api routes added)
docs/30-modules/saving-schemes/
  api-integration.md
tests/
  Unit/Modules/SavingSchemes/
    SavingSchemeScopeTest.php
    SavingSchemePublishStateTest.php
  Feature/Modules/SavingSchemes/
    AdminTableTest.php
    AdminCreateTest.php
    AdminEditTest.php
    AdminDeleteTest.php
    CategoryCrudTest.php
    ApiListTest.php
    ApiShowTest.php
    ApiCategoriesTest.php
    PublicIndexTest.php
    PublicShowTest.php
```

### 11. Build sequence (1 PR → `main`, riding the daily deploy)

The module is small enough for a single PR; phased internally:

**Phase 1 — Backbone**
- Manifest entry + module-sync + permissions seed.
- 2 migrations + 2 models.
- Unit tests (2).

**Phase 2 — Admin UI**
- 6 Livewire components + Blade (form/table/tabs), nav group, lang files.
- Admin + category feature tests (5).

**Phase 3 — Public surfaces**
- API controllers (2) + resources (2) + Form Request + routes.
- `ApiEndpointDescriptionsSeeder` update (same phase as the routes).
- Public controller + Blade pages (card grid + detail).
- API + public-site feature tests (5).
- `api-integration.md` doc.

PR → `main`; the daily push-to-`production` pipeline carries it to the VPS. Verify on a `cooperative` tenant (e.g. enable the module in the App Store, create a category + scheme, confirm public page + API).

## Risks & mitigations

- **Module-sync for existing tenants.** Adding the manifest entry makes new tenants get the module, but already-provisioned `cooperative` tenants need a config→DB re-sync to see it in the App Store. *Mitigation:* run the existing module-sync seeder/command in Phase 1 and assert `ModuleRegistry::forSector('cooperative')` includes `saving_schemes`.
- **Category delete with dependent schemes.** FK is `restrictOnDelete`; a naive delete would 500. *Mitigation:* pre-check count in the Livewire delete action and show "N schemes use this category — reassign or delete them first."
- **Public page Alpine assumption.** A developer may reach for `x-data` filter chips out of habit. *Mitigation:* spec mandates plain GET-link filters; reviewer checks the public Blade for `x-data`.
- **`status` vs `is_published` confusion.** Two flags could be set inconsistently (e.g. published draft). *Mitigation:* public scope is the single source of truth (`is_published AND status=active`); admin UI shows the effective public state.
- **Tenant API tests 404 locally.** Known platform caveat. *Mitigation:* assert public-API behaviour at controller/scope level where the HTTP route 404s without tenant context.

## Open questions

None blocking. Icon choice, starter-category list, and exact nav copy can be tuned during implementation without altering structure.
