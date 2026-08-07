# Public Site & UX Enhancements — Design Spec

**Date:** 2026-05-19
**Repos:** `web` (Laravel multi-tenant SaaS) + `fewaoms_clients_apps/ncda` (Flutter mobile app)
**Branch:** `feature/public-site-enhancements` — cut fresh off `main` in **both** repos, isolated from the in-flight `feature/ui-ux-remediation` work.

## Overview

A coordinated batch of public-site, mobile-UX, and admin-UX enhancements. The user is adding items iteratively; this spec is the living capture. The follow-up implementation plan groups them into parallelizable waves executed via subagents/worktrees.

**Public site (web):**
1. **News/Notices Marquee Ticker** — auto-scrolling headline strip (web + mobile), tenant-toggleable.
2. **Menu Builder** — tenant-configurable navbar/footer menu tree with pages, custom links, and dropdowns (web only).
3. **Navbar Variants** — three selectable navigation layouts (web only).
4. **Announcement Banner Module** — gated module showing image/PDF announcements as a dismissible modal (web + mobile).

**Mobile UX fixes (NCDA app):**
5. **Recall Notices fix** — API contract mismatch leaving recall cards blank; fix + card UI.
6. **App bar consistency** — unify the fragmented top-bar implementations across screens.
7. **ID card signatures** — render President/Secretary signature images on the digital ID card.

**Admin UX (web):**
8. **Tab-based module pages** — convert Medicine & Professionals admin from sidebar-menu pages to tabs; fix the missing Business Directory category-create action.

These ship as one coordinated branch. Implementation is sequenced/parallelized in the follow-up plan.

## Non-Goals

- No multi-level menu nesting (dropdowns are exactly one level deep).
- Navbar variants and the Menu Builder do **not** affect the mobile app — it uses its own native navigation.
- No new billing/plan capability beyond reusing `content` for the Announcement Banner module.
- No CMS rich-text editor changes; announcements carry an image and/or a PDF, not formatted body copy.

---

## Feature 1 — News/Notices Marquee Ticker

A full-width auto-scrolling strip of recent headlines, shown directly below the navigation on web and below the profile banner on mobile.

### Configuration (storage)

Stored as `ThemeSetting` rows (same model the navbar variant uses, so one admin page covers both):

| Key | Type | Default | Meaning |
|-----|------|---------|---------|
| `theme.marquee.enabled` | bool | `false` | Master on/off |
| `theme.marquee.background_hex` | string | `#C8102E` (red) | Strip background |
| `theme.marquee.text_hex` | string | `#FFFFFF` | Headline text color |

Edited in the existing `ThemeSettingsForm` Livewire component (`app/Livewire/Admin/Settings/ThemeSettingsForm.php`), in a "Navigation & Marquee" section alongside the navbar variant picker (Feature 3).

### Shared logic — `TickerService`

New `app/Services/PublicSite/TickerService.php`:

- Returns the merged latest **10 published News + 10 published Notices**, sorted by `published_at` desc.
- Each entry: `{ type: 'news'|'notice', title (localized), url, published_at }`.
- Uses existing `News::published()` / `Notice::published()` scopes.
- Web component and the mobile API endpoint both consume this service (single source of truth).

### Web

- New Blade component `<x-public.news-ticker />` (`app/View/Components/Public/NewsTicker.php` + `resources/views/components/public/news-ticker.blade.php`).
- Injected in `resources/views/layouts/public.blade.php` immediately after `<x-public.navigation />`.
- Full-width strip; CSS `transform: translateX` keyframe auto-scroll; **pause on hover**; respects `prefers-reduced-motion` (static, scrollable when reduced).
- Each headline links to its detail page; "News" / "Notice" pill prefix per item.
- Renders nothing when `theme.marquee.enabled` is false.

### Mobile (NCDA app)

**API:**
- `GET /api/v1/site/ticker` — new endpoint, returns `data.items` = merged ticker list via `TickerService`, `ApiResponse` envelope. No auth, no module gate.
- `GET /api/v1/meta/config` — extended with a `marquee` block: `{ enabled, background_hex, text_hex }`, surfaced through `MetaConfig` in the app.

**Home screen layout** — the NCDA home screen sections are reordered/restyled, top-to-bottom:

1. Profile gradient banner (existing)
2. **Notices/news marquee** — see styling below
3. Quick Links (existing section, moved here)
4. Renewal Cards (existing section, moved here)
5. Remaining home content (existing)

**Marquee widget styling:**
- **Full-bleed width** — breaks out of the home `ListView` horizontal padding (full-width sliver or negative-margin wrapper); the banner above and Quick Links below keep their normal padding.
- **No vertical gap** between the profile gradient banner and the marquee — they dock flush.
- **Red background** (`marquee.background_hex` from config, default `#C8102E`).
- **No "Notices" chip/label** — headlines scroll directly, no section header.
- Auto-scrolls horizontally; tap a headline → opens that news/notice detail.
- Hidden entirely when `marquee.enabled` is false.

---

## Feature 2 — Menu Builder

Upgrades the tenant navigation from a fixed item list to a configurable menu tree spanning navbar and footer.

### Data model

`cms.menu_config` (`AppSetting`, `value_json`) is upgraded from a flat visibility/order list to an ordered tree of nodes:

```
node:
  id:        string (stable slug/uuid)
  type:      'page' | 'link' | 'dropdown'
  label_en:  string
  label_ne:  string
  placement: 'navbar' | 'footer'        # top-level nodes only; children inherit parent
  visible:   bool
  # type=page:
  page_key:  string                     # maps to a known internal route
  # type=link:
  url:           string
  open_in_new:   bool
  # type=dropdown:
  children:  node[]                     # one level deep; children are 'page' or 'link' only
```

- Order is array position.
- Nesting is capped at **one level** — a `dropdown` may contain `page`/`link` children; children may not contain children.
- `module` gating preserved: a `page` node tied to a module is hidden when that module is disabled (existing `Settings::enabledModules()` filter).

### Default seed

A migration/seeder builds the default tree from the current hardcoded menu so existing tenants are not broken:

- All current items become `page` nodes.
- **About Us, Contact Us, Downloads** seed with `placement: 'footer'`.
- All other items seed with `placement: 'navbar'`.
- Tenants with an existing `cms.menu_config` are migrated by mapping their saved visibility/order onto the new node shape (default placement `navbar`, About/Contact/Downloads → `footer`).

### Admin UI

New Livewire **Menu Builder** component (replaces the current menu-config editor):

- List of nodes grouped by placement (Navbar / Footer).
- **Add page** — pick from known internal pages/routes.
- **Add custom link** — label + URL + open-in-new-tab.
- **Add dropdown** — a parent group; drag pages/links into it as children.
- Drag to reorder; drag to move between navbar/footer; drag to nest/un-nest.
- Edit bilingual labels; toggle visibility; delete.
- Saves the tree to `cms.menu_config`.

### Rendering

- `app/View/Components/Public/Navigation.php` reads the tree, renders `navbar`-placed nodes (dropdowns as hover/click menus).
- The footer (`resources/views/components/public/footer.blade.php`) renders `footer`-placed nodes as a "Quick Links" column.
- Module-disabled `page` nodes are filtered out in both places.

**Scope:** web only.

---

## Feature 3 — Navbar Variants

Three selectable navigation layouts, chosen per tenant.

### Configuration

`ThemeSetting` key `theme.navbar_variant` ∈ `classic` | `centered` | `compact`, default `classic`.

Variant picker (radio cards with thumbnails) added to `ThemeSettingsForm`, in the "Navigation & Marquee" section.

### Variants

- **`classic`** (default) — current NCDA layout: red contact top bar, large logo left, full horizontal menu row on a light band below.
- **`centered`** — logo centered above a centered single-row menu; formal/symmetric.
- **`compact`** — single condensed row (logo left, inline menu, action buttons right); no separate top bar; sticks to top on scroll.

### Rendering

`Navigation` component selects one of three Blade partials by variant:

- `resources/views/components/public/navigation-classic.blade.php`
- `resources/views/components/public/navigation-centered.blade.php`
- `resources/views/components/public/navigation-compact.blade.php`

Splitting into partials (vs. `@if` branches in one ~405-line file) keeps each layout independently readable and testable. All three consume the same menu tree (Feature 2) and the same component data (logo, contact info, social links).

The marquee (Feature 1) renders below whichever variant is active.

**Scope:** web only.

---

## Feature 4 — Announcement Banner Module

A gated module letting tenant admins publish image/PDF announcements that appear as a dismissible modal.

### Module registration

New entry in `config/modules.php`:

```php
'announcement_banner' => [
    'name' => 'Announcement Banner',
    'description' => 'Dismissible image/PDF announcements shown on site/app open.',
    'icon' => 'megaphone',
    'color' => 'amber',
    'category' => 'Content',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => 'content',
    'requires' => [],
],
```

Installed/uninstalled per tenant via the existing App Store + `ModuleStateService`.

### Data model

`AnnouncementBanner` (tenant DB), migration + model:

| Column | Type | Notes |
|--------|------|-------|
| `id` | pk | |
| `title` | string | Admin-facing + modal heading |
| `image_file_id` | FK `files`, nullable | Rendered inline |
| `pdf_file_id` | FK `files`, nullable | Rendered inline |
| `link_url` | string, nullable | Optional click-through |
| `is_active` | bool | Multiple may be active |
| `display_order` | int | Carousel order |
| `starts_at` | datetime, nullable | Optional scheduling window |
| `ends_at` | datetime, nullable | Optional scheduling window |
| `created_by` / `updated_by` | FK admin user | |
| timestamps | | |

An announcement is "live" when `is_active` AND now ∈ [`starts_at`, `ends_at`] (null bounds = open). At least one of `image_file_id` / `pdf_file_id` must be set.

### Admin UI

Livewire CRUD component (`app/Livewire/Admin/Announcements/AnnouncementBannerManager.php` or under `Cms`):

- List / create / edit / delete announcements.
- Image + PDF upload via the existing `File` model pattern.
- Toggle `is_active`, set `display_order`, set optional schedule window.
- Route group gated by `module:announcement_banner`.

### Web frontend

- New `<x-public.announcement-modal />` component, injected in `public.blade.php`.
- Loads live announcements (ordered by `display_order`); renders nothing if none.
- Modal shows announcements as a **carousel**; image rendered inline (`<img>`), PDF rendered inline (`<iframe>`); prominent **X** close button; accessible (focus trap, `Esc` to close, `aria` labels).
- Appears **once per browser session** — a `sessionStorage` flag suppresses re-display until the next session.

### Mobile (NCDA app)

- `announcementBanner` flag added to `ModuleFlags` in `MetaConfig` (driven by `/api/v1/meta/config`).
- On app launch — post-frame callback in `lib/app/view/app.dart`, after theme/auth/locale are ready — if the module is enabled, fetch announcements and show a closable modal.
- Modal: bottom-sheet (reusing the `DocumentPreviewModal` pattern), **carousel** of announcements; image via `Image.network`, PDF via the existing `pdfx` dependency; **X** close button.
- Appears **once per app session** (in-memory session flag).

### API

- `GET /api/v1/announcements` — new endpoint, gated by `module:announcement_banner`, `ApiResponse` envelope, `data.items` = live announcements with `image_url` / `pdf_url` / `link_url`.

---

## Feature 5 — Recall Notices: API Contract Fix & Card UI

**Bug:** The NCDA "Recall Notices" screen renders cards with no title and an empty grey badge — only the published date shows. Root cause is an **API contract mismatch**, not a sparse card.

- Backend `RecallNoticeResource` returns bilingual-collapsed fields: `id`, `title`, `description`, `reason`, `published_at`, `withdrawn_at`, `items_count`, `items`, `has_my_report` (collapsed by `?lang=` query param) — and **no `status`**.
- Mobile `RecallNotice.fromJson` reads `title_en`/`title_ne`/`description_en`/`description_ne`/`reason_en`/`reason_ne`/`status`. None of those keys exist in the response, so `titleEn` → `''` and `status` → `''`. The empty `status` renders as an empty grey `_StatusBadge` (the "grey placeholder on the right"); the empty title leaves the card blank.
- Items mismatch: API sends `medicine_name`, `batch_number`, `mfg_date`, `exp_date`, `manufacturer_name`, `item_reason`; mobile reads `manufacturer`, `expiry_date`, `quantity_recalled`, `unit` (the last two do not exist server-side).

**Fix — align the mobile models to the established collapsed-bilingual API contract** (the project convention per `CLAUDE.md` localization rules):

- `RecallNotice` (Dart): read `title`, `description`, `reason` (single localized strings); add `items_count`, `has_my_report`; send `?lang=<locale>` on the request. Drop `_en`/`_ne` parsing.
- `RecallItem` (Dart): read `medicine_name`, `batch_number`, `mfg_date`, `exp_date`, `manufacturer_name`, `item_reason`; drop nonexistent `quantity_recalled`/`unit`.
- Backend: add `status` to `RecallNoticeResource` (small additive change) so the card can show a meaningful badge; update `ApiEndpointDescriptionsSeeder`.
- Fix the web bug in `resources/views/livewire/public/recalls/show.blade.php:65-66` — `$item->manufacturer` → `manufacturer_name`, `$item->expiry_date` → `exp_date`.

**Card UI** (`_NoticeCard` in `recall_notices_page.dart`) — restore it to how it should behave: populated title, a 1–2 line reason/description snippet, an "N affected products" count from `items_count`, the published date, and a recall warning icon. The status badge renders only for non-published states.

**Verification:** the detail screen uses the same model, so fixing the model fixes list and detail together. Tests: model `fromJson` against the real API field names; card renders title + snippet + count.

**Scope:** mobile + a small backend resource addition + a one-line web blade fix.

---

## Feature 6 — Mobile App Bar Consistency

**Problem (from audit):** the NCDA app builds top bars three different ways — ~35 screens use the shared `AppTopBar.standard()`, ~36 use a raw Flutter `AppBar`, and 5 hand-roll a `_MinimalAppBar`/`_MinimalEventsAppBar`/`_MinimalNewsAppBar` (the same class duplicated across 4 files). Back-button icon/style, title font/size/alignment, height, borders, and background color all differ between these.

**Fix — standardize on `AppTopBar` (`lib/app/widgets/app_top_bar.dart`) as the single source of truth:**

- Migrate the ~36 raw-`AppBar` screens to `AppTopBar.standard()`.
- Delete the duplicated `_MinimalAppBar` classes (events, event detail, news, trainings) and replace with `AppTopBar.standard()`.
- Keep two intentional specialized bars: `AppTopBar.homeHero()` (home) and `ConnectTopBar` (animated search). `ConnectTopBar` is reskinned to the shared tokens (height, border, colors) so it does not read as a different app.
- Define app-bar design tokens once (height, title `titleLarge`/600/`primary`, back button `arrow_back_ios_new_rounded` in a rounded 44×44 tile, action icons 22px / 8px spacing) and document them on `AppTopBar`.
- Reconcile `ThemeData.appBarTheme` — keep it only as a fallback for any unmigrated raw `AppBar`, otherwise `AppTopBar` is authoritative.

**Scope:** mobile only. Large but mechanical (~40 screens) — sequenced in the plan as one parallelizable migration sweep, grouped by feature folder. Overlaps file-wise with Feature 5's recall screens: recall screens get their header migrated under Feature 6, while Feature 5 only touches recall card content/models — coordinate, no conflict.

---

## Feature 7 — ID Card Signatures

**Goal:** render signature images on the member digital ID card shown on the mobile "You" page.

**Current state (from audit):** the mobile `ProfileIdCard` widget *already* has `presidentSignUrl` / `secretarySignUrl` fields and a `_SignatureField` that renders them (with a "Signed" placeholder fallback). They are never populated — the API does not send them, and there is no admin surface to provide them. The backend `Member` model has no signature column; `ProfileController::transformProfile()` returns no signature fields.

**Interpretation:** the ID card carries the **President** and **Secretary** signatures (organisation officials), as tenant-level **config** — not a per-member handwritten signature. Confirmed by both the user's wording ("config ... send the signatures") and the mobile widget's existing field names (`presidentSignUrl` / `secretarySignUrl`, with no per-member signature field).

**Backend:**
- Add an admin upload surface for two signature images (President, Secretary), stored like the tenant logo. Persist on `IdCardTemplate` (which already holds logo/colors — signatures are an ID-card concern) as file references.
- Expose `president_signature_url` / `secretary_signature_url` in `ProfileController::transformProfile()` (and the id-card endpoint payload).
- Update `ApiEndpointDescriptionsSeeder`.

**Mobile:**
- `MemberBadge.fromJson` / `ProfileDetails` parse `president_signature_url` / `secretary_signature_url`.
- `you_page.dart` (card construction, ~lines 162–177) passes them into `ProfileIdCardData`.
- No widget change needed — `_SignatureField` already renders a URL when present and falls back gracefully when absent.

**Scope:** backend admin config + API fields; small mobile plumbing. No new mobile widget.

---

## Feature 8 — Tab-Based Admin Module Pages

**Goal:** consolidate multi-page admin modules into single tabbed pages, and expose a category manager that exists in code but is unreachable.

**Reference pattern:** `App\Livewire\Admin\Membership\MembershipPage` — a host Livewire component with a `#[Url]`-bound `$tab`, a `switchTab()` method, an `allowedTabs()` validator, and `@livewire(...)` child components mounted per tab with unique keys. Feature 8 follows this pattern for all three modules.

- **Medicine module** — currently 9 separate pages under the "Medicines Catalog" sidebar group (Overview, Medicines, Generics, Companies, Systemics, Therapeutics, Indications, Forms, Pack Sizes, Import). Convert to one `MedicinesPage` host component with tabs: **Overview, Medicines, Generics, Companies, Classification** (Systemics + Therapeutics), **Indications, Lookups** (Forms + Pack Sizes), **Import**. Existing `*Table` Livewire components become tab children unchanged; existing create/edit routes remain reachable from within each tab (no forced modal conversion). The "Medicines Catalog" sidebar group collapses to a single "Medicines" entry.
- **Professionals module** — currently 5 pages (Professionals list/create/edit/show + Categories). Convert to one `ProfessionalsPage` host component with tabs **Professionals** and **Categories**; collapse the two sidebar entries to one. Create/edit/show routes remain.
- **Business Directory** — the category manager **already exists** as `App\Livewire\Admin\BusinessDirectory\CategoriesIndex` (full CRUD, bilingual, modal-based) but has **no route and no sidebar entry**, so admins cannot reach it. Fix: convert the Business Directory admin into a tabbed page with **Listings** and **Categories** tabs, mounting the existing `CategoriesIndex` component in the Categories tab. This restores the create-category action. (`CategoriesIndex` is production-ready — only routing/exposure is missing.)

**Scope:** web admin panel only — host Livewire components, route consolidation in `routes/tenant-web.php`, and the sidebar menu in `resources/views/layouts/dashboard.blade.php`. Existing table/form child components are reused as-is. No API or mobile change.

---

## Cross-Cutting Concerns

### API tester sync

New/changed `/api/v1/*` endpoints — `/api/v1/site/ticker`, `/api/v1/announcements`, the `marquee` block in `/api/v1/meta/config`, the `status` field on recalls, and the signature URL fields on `/api/v1/me/profile` — **must** update `ApiEndpointDescriptionsSeeder` in the same commit (project rule).

### Branching & isolation

- `feature/public-site-enhancements` cut off `main` in both `web` and `ncda`.
- Implementation runs in parallel **worktree-isolated** subagents per wave (see Execution Waves) so concurrent agents never share a working tree.
- Branch verification before every commit (chained branch check + explicit-path staging), per global git rules.

### Testing

- **Web:** TDD per repo conventions — feature tests for `TickerService`, menu-tree rendering/migration, navbar variant selection, the `announcements` API + module gate, the recall `status` field, signature URL exposure, and the tabbed admin pages (tab switching, `CategoriesIndex` reachable). Tenant API tests bypass central-domain middleware per existing patterns.
- **Mobile:** widget/cubit tests for the marquee widget, home-layout reorder, announcement modal, `MetaConfig` parsing (new `marquee` block + `announcementBanner` flag), `RecallNotice`/`RecallItem` `fromJson` against real API keys, the recall card, the `AppTopBar` migration, and ID-card signature plumbing.

### Migration safety

- `cms.menu_config` upgrade must migrate existing tenant configs (not just new tenants) — see Feature 2 default seed.
- After adding the `AnnouncementBanner` Eloquent relations/model, grep all consumers before commit (project rule on relation changes).

### Execution Waves (parallelism map)

Features are grouped so concurrently-running agents touch disjoint file sets. Each agent runs in its own worktree; waves are sequential, agents within a wave are parallel.

- **Wave 1 — foundations (parallel):**
  - *Agent A1 (web):* `TickerService` + menu-tree data model/migration (Features 1, 2 foundations).
  - *Agent A2 (web):* Announcement Banner backend — module registry, model, migration, admin CRUD, API (Feature 4 web).
  - *Agent A3 (web):* Tab-based admin pages (Feature 8) — fully independent of the public site.
  - *Agent A4 (web):* Recall backend `status` field + web blade fix (Feature 5 backend) and ID-card signature backend (Feature 7 backend).
- **Wave 2 — web public site (parallel after A1):**
  - *Agent B1:* Menu Builder admin UI + navbar/footer rendering (Feature 2).
  - *Agent B2:* Navbar variants + Marquee web component + Theme settings UI (Features 1 web, 3) — depends on the menu tree from B1, so B1 → B2 sequential, or B2 consumes A1's tree and B1's variants merge carefully. Sequenced B1 then B2.
- **Wave 3 — mobile (parallel, worktree-isolated):**
  - *Agent C1:* `AppTopBar` consistency sweep (Feature 6) — broadest mobile change, runs alone-first or on isolated screen groups.
  - *Agent C2:* Recall fix (Feature 5 mobile) + ID-card signature plumbing (Feature 7 mobile).
  - *Agent C3:* Marquee mobile widget + home reorder (Feature 1 mobile) + Announcement modal (Feature 4 mobile) — depends on Wave-1 API.
  - C1 touches ~40 files broadly; C2/C3 touch specific screens. To avoid collisions, C1 runs first (or C2/C3's specific screens are excluded from C1's sweep and migrated by C2/C3 themselves).

The implementation plan (next step) refines this into concrete, ordered tasks with per-task verification.

## Open Questions

None — all design decisions resolved during brainstorming.
