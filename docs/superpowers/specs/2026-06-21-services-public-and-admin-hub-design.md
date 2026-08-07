# Services — Public Page + Admin Hub Reorg

**Date:** 2026-06-21
**Branch:** `feature/services-public-and-admin-hub`
**Module:** `services` (tenant module, `default_install: false`)

## Goal

Two related changes to the existing admin-only Services module:

1. **Public Services page** — a top-notch, table-based public page listing the
   services an admin created, reachable from the public top nav bar and
   controllable like Home / About Us (show/hide/reorder via the Menu Builder),
   gated by the `services` module.
2. **Admin reorg** — move *Categories* and *Custom Fields* out of the sidebar
   and into a 3-card hub reached by clicking the single *Services* sidebar item.

This mirrors the **Activities / "Our Works"** module precedent (public list +
nav-toggle + module-gating) — the lowest-risk path.

## Decisions (locked with the user)

- **Public table columns:** show **all** field definitions as columns
  (in `sort_order`) **+ Category**. No per-field visibility flag.
- **Public page shape:** **table only** — no per-service detail page.
- **Admin landing:** **hub with 3 cards**; the services list lives *behind* the
  first card (existing list page re-pathed), Categories + Custom Fields behind
  the other two. Each sub-page gets a "← Services" back-link.
- **Category filter tabs** on the public page when categories exist (polish).
- **Nav control** reuses the existing MenuTree / Menu Builder — no new toggle.

## Part A — Public Services page

### Routing & nav
- `routes/tenant-web.php`: new public group, gated by `module:services`:
  - `GET /services` → `PublicServicesController@index`, name `public.services.index`.
- `app/Support/Cms/MenuTree.php`:
  - `defaultTree()` → add node
    `['id' => 'page.services', 'type' => 'page', 'page_key' => 'services',
      'label_en' => 'Services', 'label_ne' => __('services.services'),
      'module' => 'services', 'placement' => 'navbar', 'visible' => true]`.
  - `pageKeyRoute()` → `'services' => ['route' => 'public.services.index',
      'active_pattern' => 'public.services.*']`.
- Behaviour (free from the existing system):
  - Module ON → link auto-injected into navbar via `reconcileModuleDefaults()`.
  - Admin can hide/reorder it in the Menu Builder (same as About Us).
  - Module OFF → link vanishes and `/services` 404s (`CheckModuleEnabled`).

### Controller & data
- `app/Http/Controllers/Web/PublicServicesController@index`:
  - Services where `is_active = true` AND `is_example = false`, eager-load
    `category`, ordered by `sort_order`.
  - All `ServiceFieldDefinition` rows ordered by `sort_order` (the columns).
  - Active categories (for the filter tabs).
  - Optional `?category=<id>` filter.

### View — `resources/views/public/services/index.blade.php`
- Public layout (`layouts/public.blade.php`), theme tokens, **vanilla JS only**
  (no Alpine on public pages — repo rule).
- Hero header + optional category filter tabs (when categories exist).
- **Table**: columns = `Category` + each field definition (sort order).
  Type-aware cell rendering so it stays clean with many/long fields:
  - `boolean` → check/cross icon
  - `select` → option label (bilingual)
  - `multiselect` → chips
  - `date` → formatted
  - `number` → right-aligned
  - `textarea` → truncated cell + expand/tooltip (vanilla JS)
  - `text` → plain
- Sticky header, horizontal scroll on overflow (arbitrary column counts),
  zebra rows, hover state, empty state. Responsive: stacks to cards on narrow
  mobile.
- Bilingual: category names + field labels via `_en`/`_ne` for current locale.

### i18n
- Add `services.*` public keys (nav label, page title, empty state, "All
  categories", expand) to `lang/en/services.php` + `lang/ne/services.php`
  (create the file/keys if absent).

## Part B — Admin reorg (3-card hub)

### Sidebar
- `app/Support/Navigation/AdminNavBuilder.php` (~333–342): replace the 3 Services
  items with a single **Services** item → `admin.services.index`
  (permission `services.view`).

### Routes — `routes/tenant-web.php` (admin/services group)
- `GET admin/services` → **new** `ServicesHub` (perm `services.view`), name `index`.
- `GET admin/services/manage` → existing `ServicesPage` (list), name `manage`.
- `GET admin/services/create` → `ServiceForm` (unchanged), name `create`.
- `GET admin/services/{serviceId}/edit` → `ServiceForm` (unchanged), name `edit`.
- `GET admin/services/categories` → `CategoriesPage` (unchanged), name `categories`.
- `GET admin/services/fields` → `CustomFieldsPage` (unchanged), name `fields`.

### Hub component
- `app/Livewire/Admin/Services/ServicesHub.php` + blade: 3 cards
  (Services → `manage`, Categories → `categories`, Custom Fields → `fields`),
  each with icon, short description, and a live count
  (services / categories / field definitions). Uses tenant admin design tokens.

### Sub-page back-links
- `ServicesPage` (list), `CategoriesPage`, `CustomFieldsPage` blades: add a
  "← Services" link to `admin.services.index`.
- The list page's "Add Service" button → `admin.services.create` (unchanged).

## Out of scope
- Public REST API for services (`/api/v1/services`) — not requested; can follow.
- Per-service public detail page.
- Per-field public-visibility flag.

## Testing & verification
- Keep the full Services suite green; add:
  - `PublicServicesController` test: 200 + table contains active/non-example
    services and all field columns; module-off → 404.
  - `ServicesHub` test: renders 3 cards with correct counts + links; permission
    gate (`services.view`).
  - Sidebar: AdminNavBuilder emits a single Services item.
  - MenuTree: `services` node resolves to `public.services.index`, hidden when
    module disabled.
- **Worktree test caveat:** running `php artisan test` from a `.worktrees/`
  worktree autoloads via the shared symlinked `vendor` (baseDir = main) and
  silently tests *main's* code. Use an own `vendor` + `composer dump-autoload`
  in the worktree, or an isolated test-DB container — never trust a green run
  that used main's autoloader.
- **Browser verification** on a local tenant with the module enabled:
  nav link appears + toggles via Menu Builder; `/services` renders the table
  across all field types with seeded examples; module-off → 404 + link gone;
  admin hub shows 3 cards that navigate correctly; sidebar shows one item.

## Definition of done
- All of the above implemented + tests green (verified with the worktree caveat
  handled), adversarial review passed, browser-verified, PR opened. Stop at the
  merge/deploy gate for user approval before production.
