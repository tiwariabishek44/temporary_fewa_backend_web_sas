# Business Directory UI Overhaul — Web Admin Form + ncda App Discovery

**Date:** 2026-05-17
**Status:** Draft for review
**Repos touched:** `web/` (Laravel), `fewaoms_clients_apps/ncda/` (Flutter)

## Problem

The Business Directory admin/user web form is visually inconsistent with the
rest of the admin panel: it uses legacy DaisyUI classes (`input input-bordered`,
`select select-bordered`, `btn`, `text-error`) while every recently-built module
(ADR, medicines, recall, membership, professionals) uses the standard design
tokens (`border border-border`, `bg-surface`, `text-text-muted`, brand focus
ring). The location fields are raw **number inputs** for province / district /
local-level IDs — no dropdowns, no suggestions, error-prone. Business category
exists as a model + admin CRUD but is **not on the form at all** and is optional.

On the **ncda** mobile app, the Business Directory has no public/member browse
experience — the `businesses` feature is a personal GPS-pin list, and it is not
connected to the real API. There is no way to browse listings by category.

## Goals

1. **Web admin form** restyled to match the rest of the admin panel.
2. **Location fields** become cascading province → district → local-level
   dropdowns (replacing number inputs) on web.
3. **Business category** becomes a **compulsory** field on every creation path
   (web admin form, web user form, app form, public API).
4. Seed three categories: **Retail**, **Suppliers**, **Manufacturer**.
5. **ncda app**: a Business Directory discovery screen with one tab per
   category, list cards (business name + location + contact icon), search, and
   pagination — built now against dummy in-memory data, then connected to the
   real API once the web side ships.

## Non-Goals

- No redesign of the public web discovery page (`Public/BusinessDirectory`).
- No change to the EAV custom-field system or GPS picker behaviour.
- No backfill of existing category-less listings (see Decision 1).
- Other client apps (NAMF, sanakishan) are out of scope.

## Decisions (confirmed with owner)

1. **Existing data — enforce going forward only.** The `business_listings.category_id`
   column stays **nullable** in the DB. Category is `required` only in
   *validation* (create + edit, web + API). Existing null-category listings keep
   their value until next edit, at which point a category must be chosen.
2. **App tabs — one tab per active category, no "All" tab.**
3. **App location inputs — converted to cascading pickers** (province / district /
   local-level), same as web. Also applies to the local-level field.
4. **Seeded categories — Retail, Suppliers, Manufacturer.** Admins may add more
   via the existing Categories tab.
5. **App data — phased.** Phase A builds the discovery UI on a dummy in-memory
   repository. Phase B swaps it for the real HTTP repository once the web API is
   live. The repository interface is identical between the two so the swap is
   drop-in.

---

## Part 1 — Web (Laravel)

### 1.1 Shared form component restyle

**File:** `web/resources/views/components/business-directory/listing-form-fields.blade.php`

This blade component is shared by **both** the admin create page
(`livewire/admin/business-directory/create.blade.php`) and the user self-serve
form (`livewire/user/business-listing/form.blade.php`) — restyling it once fixes
both surfaces.

Replace legacy DaisyUI classes with the repo-standard admin tokens:

| Element | New classes |
|---|---|
| Text/number/email/url/tel input | `w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40` |
| `<select>` | same as input |
| `<textarea>` | same + `min-h-[88px]` |
| File input | `w-full text-sm` (native) within a `border border-border bg-surface p-2` wrapper |
| Label | `block text-xs font-semibold uppercase tracking-wide text-text-muted mb-1` |
| Required marker | `<span class="text-status-danger">*</span>` |
| Error message | `text-status-danger text-sm mt-1` |

Section grouping mirrors the membership form: each logical group inside a
`grid gap-4 md:grid-cols-2` (or `md:grid-cols-3` for location).

### 1.2 Location cascading dropdowns

Replace the three number inputs (province / district / local-level) with
cascading `<select>` dropdowns inside the same component.

- Approach: **self-contained selects in `listing-form-fields.blade.php`**
  (mirrors the existing `components/registration/location-field.blade.php`
  pattern). The component receives the parent's current `province_id` /
  `district_id` as props and self-queries the option lists:
  - Provinces: `Province::active()->orderBy('name_en')`
  - Districts: only when `province_id` set → `District::where('province_id', …)->active()`
  - Local levels: only when `district_id` set → `LocalLevel::where('district_id', …)->active()`
- Bindings use `wire:model.live` so the parent re-renders and the component
  re-queries dependent options on each change.
- The parent Livewire components add reset hooks:
  - `updatedProvinceId()` → clears `district_id` and `local_level_id`
  - `updatedDistrictId()` → clears `local_level_id`
- District / local-level dropdowns render `disabled` until their parent is
  selected, and are still gated by the `location_required_depth` setting.

### 1.3 Compulsory business category

Add a required category `<select>` (active categories, label by locale —
`name_en` / `name_ne`) to the shared form, above the location section.

Changes:
- `app/Livewire/Admin/BusinessDirectory/Create.php` — add
  `public ?int $category_id = null;`, rule
  `category_id => ['required','integer','exists:business_categories,id']`,
  pass to the service.
- `app/Livewire/User/BusinessListing/Form.php` — same additions (create + edit).
- `app/Services/BusinessDirectory/ListingService.php` — `createByAdmin()` and
  the member create/update paths accept and persist `category_id`.
- DB column stays nullable (Decision 1) — no migration needed.
- `livewire/admin/business-directory/detail.blade.php` — show the category in
  the header card.
- `app/Livewire/Admin/BusinessDirectory/Index.php` + its view — add a category
  column to the listings table.

### 1.4 Seeders

- **`database/seeders/tenant/BusinessCategorySeeder.php`** (new, idempotent) —
  seeds three `BusinessCategory` rows: Retail (`खुद्रा`), Suppliers
  (`आपूर्तिकर्ता`), Manufacturer (`उत्पादक`), all active. Idempotent via
  `updateOrCreate` on `slug`.
- **`database/seeders/tenant/BusinessDirectoryDemoSeeder.php`** (new, dev-only,
  idempotent) — seeds ~18 demo member users + one active `BusinessListing` each
  (6 per category) with realistic province/district/local-level and phone, so
  the real API returns content for app Phase B. Idempotent via known emails.
- Register both in the tenant seeding flow (alongside other tenant seeders).

### 1.5 API changes

| Change | File |
|---|---|
| `BusinessListingResource` adds a `category { id, name, slug }` block (`name` localized) | `app/Http/Resources/BusinessListingResource.php` |
| `index()` accepts a `category_id` query filter | `app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php` |
| New `categories()` action → list of active categories `{ id, name, slug }` | same controller |
| New route `GET /api/v1/businesses/categories` (public, `module:business_directory`) | `routes/tenant-api.php` |
| `store()` / `update()` require + persist `category_id` | `app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php` (+ its form request if present) |
| Append/edit matching entries for the new + changed routes | `database/seeders/ApiEndpointDescriptionsSeeder.php` |

The `index` response stays page-based (`page` / `page_size` / `total` /
`total_pages`) — unchanged shape, one new filter.

After API edits: `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`.

### 1.6 Localization

Add category-related keys to `web/lang/en/business_directory.php` and
`web/lang/ne/business_directory.php` (`field_category`, `select_category`, etc.).

### 1.7 Web tests

- Livewire: admin Create + user Form reject submission without `category_id`;
  accept with a valid one; cascading reset hooks clear dependent fields.
- API: `GET /businesses/categories` envelope shape; `index` honours
  `category_id`; `store` rejects missing `category_id` (422); resource includes
  `category`.

---

## Part 2 — ncda App (Flutter)

The app work follows the ncda repo's own `findings → plan → implement → test`
workflow (see `ncda/CLAUDE.md`). This section is the design intent the app's
findings/plan will expand.

### 2.1 Phased data strategy

- **Phase A (now):** all new app data (categories, directory listings, location
  options) is served by an **in-memory dummy repository**. Tabs and lists are
  fully interactive against dummy data.
- **Phase B (after web 1.x ships):** a real `Http*Repository` implements the
  identical interface and is swapped in at the app composition root. No UI/cubit
  changes required for the swap.

### 2.2 New discovery screen

A new **Business Directory** screen, separate from the existing personal
`BusinessesPage` ("Your businesses"):

- `lib/features/businesses/view/business_directory_page.dart` — `TabBar` /
  `TabBarView` with **one tab per active category** (Retail / Suppliers /
  Manufacturer). Tabs are data-driven from the categories list.
- A **search field** above the tabs; debounced; filters within the active tab;
  resets to page 1 on change.
- Each tab shows a **paginated list** (page-based, load-more on scroll near the
  bottom; spinner footer while fetching).
- States per tab: loading, empty, error+retry, loaded.

### 2.3 Directory list card

A new `lib/features/businesses/widgets/business_directory_tile.dart` (the
existing `business_tile.dart` is for the personal GPS list and is left as-is):

- Leading: storefront icon chip (existing style).
- Title: **business name** (1 line, ellipsis).
- Subtitle: **location line** — `Province • District • Local Level`
  (`place_outlined` icon, muted text, 1 line, ellipsis).
- Trailing: a **chat-style icon button** (`Icons.chat_bubble_outline_rounded`)
  styled in brand blue. Tapping it contacts the business by launching the phone
  dialer (`tel:` with the listing's primary phone) via `url_launcher`
  (already in `pubspec.yaml`).
- Card style: white, `border fewaBorderSoft`, radius 14 — matches existing tiles.

### 2.4 BLoC + data layer

- `BusinessDirectoryCubit` + `BusinessDirectoryState` — loads categories, holds
  per-category paginated lists, search term, and per-tab status.
- `BusinessDirectoryRepository` interface with `InMemory…` (Phase A) and
  `Http…` (Phase B) implementations:
  - `fetchCategories()`
  - `fetchListings({ required int categoryId, String? search, int page })`
- Phase B HTTP impl maps to `GET /api/v1/businesses/categories` and
  `GET /api/v1/businesses?category_id=&search=&page=&page_size=`, parsing the
  standard envelope + page meta.

### 2.5 Business form fixes (existing form)

`lib/features/businesses/view/business_form_page.dart`:

- Add a **required category dropdown** (from `fetchCategories()`).
- Replace the province / district / local-level number inputs (and remove the
  "Geo dropdowns coming soon" interim banner) with **cascading dropdowns** fed by
  `/api/v1/locations/provinces|districts|local-levels` (Phase B) / dummy data
  (Phase A). A `BusinessFormCubit` owns the async option loading and selection
  state.
- The create/update repository calls add `categoryId`.

### 2.6 Navigation

Add a navigation entry point for the new `BusinessDirectoryPage` (home grid /
relevant menu). The existing `BusinessesPage` ("Your businesses") remains
reachable; the directory page exposes a "My listing/businesses" action to reach
it.

### 2.7 Models

- New `BusinessCategory` model (`id`, `name`, `slug`).
- New lightweight location models for the cascade (`province` / `district` /
  `local-level`: `id`, `name`).
- The directory listing model carries `id`, `businessName`, `phonePrimary`,
  `province` / `district` / `localLevel` names, and `category`.

### 2.8 App tests (per ncda CLAUDE.md)

- Unit: model JSON parsing; repository (mocked) — category + listing parsing,
  page advancement.
- Widget goldens at sm/md/lg: directory page (loading / empty / error / loaded),
  directory tile (truncation asserts).
- Integration: tab switch + paginated load; search; one failure + retry.

---

## Build / Rollout Order

1. **Web 1.1–1.4** — form restyle, location dropdowns, compulsory category,
   category + demo seeders.
2. **Web 1.5–1.7** — API (`category` in resource, `category_id` filter,
   `categories` endpoint, `store`/`update` rule), API tester sync, tests.
3. **App Phase A (2.2–2.7)** — discovery screen, tabs, cards, search,
   pagination, form fixes — all on the dummy in-memory repository.
4. **App Phase B** — once web 2 is deployed, implement the HTTP repositories
   and swap them in; verify against the real API.

## Risks

- The ncda `businesses` feature today is a personal GPS-pin list with a
  different `Business` model — the directory screen introduces a parallel,
  API-shaped model. Keep the two clearly separated (distinct cubits, repos,
  tiles) to avoid conflating them.
- Demo seeder must be idempotent and dev-flagged so it never pollutes a real
  tenant's data.
- `location_required_depth` setting still governs which location levels are
  required — the dropdowns must honour it, not hard-require all three.
