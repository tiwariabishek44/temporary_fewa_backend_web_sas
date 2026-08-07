# Associates Module — Design Spec

**Date:** 2026-06-15
**Branch:** `feature/associates-module`
**Scope:** Web + admin only (mobile/API backward-compatible, no new mobile surface).
**Tenancy:** Tenant-level tables; ships to all tenants. Permission auto-seeds via deploy permissions seeder.

## Goal

Promote "Associates" from a tab inside the CMS Home editor to a **first-class sidebar feature** with its own page, **two tabs** (Associates + Types), **many associates grouped by type**, **per-type placement** on the public site, and a polished public presentation including a dedicated grouped `/associates` page.

## Decisions (locked with user)

1. **Placement is per-type** and the location list is **extensible** (config-driven).
2. **Public locations:** dedicated `/associates` page **grouped by category** (always shows all active types), **plus** placement options: home page section, above the footer, inside the footer.
3. **Associate fields:** Name (en/ne) + Logo + Link + Type.
4. **Type required**; auto-create a default "Partners" type per tenant and migrate existing associates into it. No data loss.

## Data model

Decouple associates from `home_pages` (placement is now sitewide, not home-bound). Two new tenant tables.

### `associate_types`
| col | type | notes |
|---|---|---|
| id | id | |
| name_en | string | required |
| name_ne | string nullable | |
| description_en | text nullable | |
| description_ne | text nullable | |
| placement | string, default `home_section`, index | one of `config('associates.placements')` keys |
| is_active | boolean, default true, index | |
| order_index | unsignedInteger, default 100, index | |
| created_by / updated_by | FK admin_users nullOnDelete | |
| timestamps | | |

### `associates`
| col | type | notes |
|---|---|---|
| id | id | |
| associate_type_id | FK associate_types cascadeOnDelete, index | **required** |
| name_en | string | required |
| name_ne | string nullable | |
| logo_path | string | required |
| logo_alt_en / logo_alt_ne | string nullable | a11y |
| link_url | string nullable | |
| is_active | boolean, default true, index | |
| order_index | unsignedInteger, default 100, index | |
| created_by / updated_by | FK admin_users nullOnDelete | |
| timestamps | | |

### Data migration (same migration set, reversible)
- `up()`: create both tables → for the tenant, create a default type `name_en = 'Partners'`, `placement = 'home_section'` → copy every `home_page_associates` row into `associates` under that type (preserve name_en/ne, logo_path, logo_alt_*, link_url, order_index, is_active) → **drop `home_page_associates`**.
- `down()`: recreate `home_page_associates` (original schema) → copy `associates` rows back, attaching to the tenant's single `home_pages` row → drop `associates` + `associate_types`.

### Consumer grep (MANDATORY — `feedback_relation_delete_grep_consumers`)
`HomePageAssociate` and `HomePage::associates()` are being removed. Before finishing, `rg "HomePageAssociate|->associates\b|'associates'|\"associates\"|associates\b"` across `app/`, `resources/`, `database/`, `tests/` and update **every** consumer:
- `app/Models/HomePage.php` (associates relation) — remove/repoint.
- `app/Livewire/Admin/Cms/HomePageEditor.php` + its blade — remove the "Our Associates" tab entirely (fields, validation, sync, `addAssociate`/`removeAssociate`, tab nav entry).
- `app/Support/Content/HomePageRepository.php` — repoint to new model where the home section needs associates.
- Home section public variant(s) under `resources/views/public/home/sections/associates/` — source from new model.
- Home page **API** (`app/Http/Controllers/Api/V1/Site/...` / resources) — keep response shape backward-compatible (still return associates for the home page; now sourced from `home_section`-placed active types). Verify `tests/Feature/Api/V1/Site/HomePageTest.php` stays green.
- Factories: replace `HomePageAssociateFactory` with `AssociateFactory` + `AssociateTypeFactory`; fix `HomePageFactory` if it references associates.
- `config/home_sections.php` keeps the `associates` home section key (variants unchanged).

## Placement catalogue — `config/associates.php`
```php
return [
    // key => admin-facing label (extensible: add 'center', 'sidebar', etc. later)
    'placements' => [
        'home_section' => 'Home page section',
        'above_footer' => 'Above the footer (all pages)',
        'in_footer'    => 'Inside the footer (all pages)',
        'hidden'       => 'Only on the Associates page',
    ],
];
```
Every **active** type always appears on `/associates`. `placement` governs the additional sitewide/home appearance.

## Admin UI (mirror News — `app/Livewire/Admin/Cms/NewsPage.php`)

- **Route:** `Route::get('/admin/associates/{tab?}', AssociatesPage::class)->middleware('admin.permission:cms.associates.manage')->where('tab','associates|types')->name('admin.associates.index')` in `routes/tenant-web.php` (near the CMS block).
- **Permission:** new `cms.associates.manage` — add to `database/seeders/RolesAndPermissionsSeeder.php`, assign to the admin role bundle (so deploy's permissions seeder grants it). Place under the `cms_pages` module conceptually.
- **Sidebar:** add to `$contentItems[]` in `resources/views/layouts/dashboard.blade.php` inside `if ($modules['cms_pages'])`, label `__('Associates')`, route `admin.associates.index`, permission `cms.associates.manage`, an appropriate icon (reuse an existing nav icon).
- **Component:** `App\Livewire\Admin\Associates\AssociatesPage` with `?string $tab` (`associates` default, `types`), `switchTab()`, permission abort in `mount()`. Renders `layouts.dashboard`.
  - **Associates tab:** list + add/edit form. Fields: Name (en/ne), Logo upload (image, mimes jpg/jpeg/png/webp, max 1024, store on **public** disk like existing logo handling), Link URL (nullable, url), **Type** `<select>` (active types), Active toggle, order. Save + Cancel.
  - **Types tab:** list + add/edit form. Fields: Name (en/ne), Description (en/ne), **Placement** `<select>` from config, Active toggle, order. Save + Cancel.
  - Sub-structure may mirror News (page component + per-tab child components / forms). Use existing admin partials: `x-admin.section-block`, `x-admin.bilingual-field-group`, `x-admin.collection-item`, `x-admin.empty-state`, `x-admin.status-badge`.
- **Design tokens (`feedback_tenant_admin_design_tokens`):** `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, **no `dark:` variants**.
- **Remove** the associates tab from the CMS Home editor (moved here).
- **Lang:** add `Associates`, field labels, placement labels, empty states to `lang/en/*` and `lang/ne/*` (reuse/migrate existing `cms.php` associate keys). No hardcoded English in blade.

## Public site

- **Reusable component** `resources/views/components/public/associates-block.blade.php` (+ `app/View/Components/Public/AssociatesBlock.php` if logic needed) taking `:placement`. Loads active types with that placement (ordered) and their active associates (ordered); renders a responsive logo strip (logos grayscale→color on hover; links `target="_blank" rel="noopener"`; graceful when a logo is missing). Empty → render nothing.
- **Wire-in points:**
  - **Above footer:** in `resources/views/layouts/public.blade.php`, immediately before `<x-public.footer />` (line ~90): `<x-public.associates-block placement="above_footer" />`.
  - **In footer:** inside `resources/views/components/public/footer.blade.php` (+ `app/View/Components/Public/Footer.php`) — a compact logo row for `in_footer` types.
  - **Home section:** the existing home `associates` section variants (`default`/`marquee`/`compact-grid`) now source from `home_section`-placed active types via `HomePageRepository`.
- **Dedicated page:** enhance `app/Http/Controllers/Web/PublicAssociatesController.php` + `resources/views/public/associates.blade.php` to render **all active types grouped**, each with localized name + description heading and a responsive logo grid. Build any tenant URLs via `CanonicalHost::hostFor()` if absolute URLs are needed (`feedback_tenant_public_url_canonical_host`).
- **Public JS/CSS gotchas:**
  - Public pages have **NO Alpine.js** (`reference_public_pages_no_alpine`) — any interactivity = vanilla JS via `@push('scripts')`.
  - `@push('head')` from a body component is **dropped** (`reference_blade_push_head_dropped`) — put any `<style>`/keyframes **inline in the component body** or in `@push('scripts')`, never `@push('head')`.
  - Avoid `@vite`-mounted widgets for core display; prefer plain markup (`feedback_vite_lazy_assets_brittle`).

## Testing

- **Per-worktree test DB** first (project parallel-worktree setup): create a dedicated MySQL DB, point `.env`/phpunit at it, run baseline suite green before changes.
- **Feature tests:**
  - Admin Livewire: create/edit/delete associate + type, type-required validation, placement validation, permission gate (403 without `cms.associates.manage`).
  - Migration: existing `home_page_associates` rows land in `associates` under the default "Partners" type.
  - Public: `/associates` groups by active type; above-footer/in-footer/home-section blocks render the right types by placement; inactive types/associates hidden.
  - Keep `HomePageTest` (home API) and `PageSectionLayoutTest` / `HomeSectionVariantsRenderTest` green.
- **Tenant API caveat** (`feedback_tenant_api_tests_404_locally`): if asserting API, prefer service-level/Livewire tests; raw `/api/v1/*` may 404 without tenant context.
- **API-tester sync** (`AGENTS.md`): only if a `/api/v1/*` route is added/changed — none planned. If added, update `ApiEndpointDescriptionsSeeder` in the same commit.

## Build sequence

1. **Foundation + Admin** (one TDD agent): config, migrations + data migration, `Associate` + `AssociateType` models, factories, consumer grep + updates (incl. removing the CMS Home associates tab, home API backward-compat), route + permission + sidebar, `AssociatesPage` + two tabs, lang. Admin + migration tests green; full suite green.
2. **Public rendering + polish** (one TDD agent, after #1): reusable block component, layout above-footer + in-footer wiring, home section source swap, grouped `/associates` page. Public tests green; full suite green.
3. **Adversarial review** agent on the diff + **browser-preview** agent (screenshot-verify admin two-tab UI and all four public locations).
4. Orchestrator: full suite green → **merge/deploy gate (confirm with user)** → merge → ff `production→main` → deploy + verify → delete branch + worktree → sync local main.

## Conventions checklist (for implementers)
- Branch-verify + explicit paths on every commit; never `git add -A`/`.`.
- Reversible `down()` on all migrations; index FKs + filtered cols; enum/default documented.
- Admin = Livewire only (no REST). Bilingual `_en`/`_ne` everywhere.
- Tenant admin design tokens; no `dark:`; sharp edges.
- Private vs public files: logos are public images (like current associate logos) → public disk.
