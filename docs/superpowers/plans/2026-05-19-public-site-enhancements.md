# Public Site & UX Enhancements — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship 8 coordinated features across the FewaOMS web app and the NCDA Flutter app — marquee ticker, menu builder, navbar variants, announcement banner module, recall-notices fix, mobile app-bar consistency, ID card signatures, and tab-based admin pages.

**Architecture:** Web is Laravel 12 + Livewire 3, tenant-scoped, with a `/api/v1/*` envelope API. Mobile is Flutter (BLoC/Cubit, Dio). Per-tenant config lives in `ThemeSetting`/`AppSetting`; modules are gated by the `ModuleRegistry` + `CheckModuleEnabled`. Work is split into 3 sequential waves; features within a wave run as parallel worktree-isolated subagents that touch disjoint file sets.

**Tech Stack:** PHP 8.4, Laravel 12, Livewire 3, Tailwind 4, PHPUnit, MySQL; Flutter, BLoC, Dio, `pdfx`.

**Spec:** `docs/superpowers/specs/2026-05-19-public-site-enhancements-design.md`

---

## Branch & Worktree Setup

Both repos use `.worktrees/<slug>` for isolation. The integration branch `feature/public-site-enhancements` is already cut off `main` in `web` (worktree `.worktrees/public-site`). Mirror this in `ncda` before Wave 3.

Each parallel subagent gets its own worktree branched off the integration branch:

```bash
# web (run from web/)
git worktree add .worktrees/ps-<track> -b feature/pse-<track> feature/public-site-enhancements
# ncda (run from fewaoms_clients_apps/ncda/)
git worktree add .worktrees/ps-<track> -b feature/pse-<track> feature/public-site-enhancements
```

After a wave completes and reviews pass, merge each track branch into `feature/public-site-enhancements` (ff or `--no-ff` per repo norm), then start the next wave from the updated integration branch. Remove worktrees with `git worktree remove` and run `composer dump-autoload` in the main checkout afterward (autoloader-path rule).

**Every commit:** chain the branch check — `[ "$(git branch --show-current)" = "feature/pse-<track>" ] || exit 1` — and stage explicit paths only.

---

## WAVE 1 — Web foundations & independent backend (4 parallel tracks)

All four Wave-1 tracks touch disjoint files and run in parallel.

### Track A1 — Ticker service & menu-tree foundation

**Feature 1 + 2 foundations.**

#### Task A1.1: `TickerService`

**Files:**
- Create: `app/Services/PublicSite/TickerService.php`
- Test: `tests/Feature/PublicSite/TickerServiceTest.php`

- [ ] **Step 1 — failing test.** Assert `TickerService::items(int $limit = 10)` returns a collection merging published News + published Notices, sorted by `published_at` desc, each item exposing `type` (`news`|`notice`), `title` (localized), `url`, `published_at`. Seed 12 news + 12 notices (mix of draft/published, varied dates); assert ≤20 items, all published, correctly ordered, drafts excluded.
- [ ] **Step 2 — run, expect fail** (`php artisan test --filter=TickerServiceTest`).
- [ ] **Step 3 — implement.** Query `News::published()->latest('published_at')->limit($limit)` and `Notice::published()->latest('published_at')->limit($limit)`; map each to a uniform array using the existing `localizedTitle()` helpers and `route('public.news.show', …)` / notices route; merge, sort desc, return.
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit** (`feat: add TickerService for news/notices marquee`).

#### Task A1.2: Menu-tree config shape + migration

**Files:**
- Create: `app/Support/Cms/MenuTree.php` (parse/normalize/seed helpers)
- Create: `database/migrations/tenant/2026_05_19_000000_seed_menu_tree_config.php`
- Test: `tests/Feature/Cms/MenuTreeTest.php`

- [ ] **Step 1 — failing test.** `MenuTree::fromConfig(?array)` returns a normalized node list; each node has `id, type(page|link|dropdown), label_en, label_ne, placement(navbar|footer), visible, …`. Test: a null/legacy flat config yields the default seed with About Us/Contact Us/Downloads at `placement=footer` and the rest `navbar`; dropdowns may hold one level of children; `MenuTree::navbarNodes()` / `footerNodes()` partition correctly.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement** `MenuTree` (default tree builder from the current hardcoded menu in `app/View/Components/Public/Navigation.php`, legacy-config migration mapping, partition helpers). Migration writes the default tree into `AppSetting` key `cms.menu_config` only when absent, and converts an existing legacy flat config in place.
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit** (`feat: add MenuTree config model + seed migration`).

### Track A2 — Announcement Banner backend (Feature 4 web)

**Files:**
- Modify: `config/modules.php` (add `announcement_banner` entry per spec)
- Create: `database/migrations/tenant/2026_05_19_010000_create_announcement_banners_table.php`
- Create: `app/Models/AnnouncementBanner.php`
- Create: `app/Livewire/Admin/Announcements/AnnouncementBannerManager.php` + view `resources/views/livewire/admin/announcements/announcement-banner-manager.blade.php`
- Create: `app/Http/Controllers/Api/V1/Announcements/AnnouncementController.php`
- Create: `app/Http/Resources/Api/V1/Announcements/AnnouncementResource.php`
- Modify: `routes/tenant-api.php` (gated `module:announcement_banner` group), `routes/tenant-web.php` (admin route), `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Tests: `tests/Feature/Admin/AnnouncementBannerManagerTest.php`, `tests/Feature/Api/V1/AnnouncementApiTest.php`

- [ ] **Step 1** — migration test + model test: columns `title, image_file_id?, pdf_file_id?, link_url?, is_active, display_order, starts_at?, ends_at?, created_by, updated_by, timestamps`; `scopeLive()` = `is_active` AND now within `[starts_at, ends_at]` (null bounds open). Run, fail.
- [ ] **Step 2** — implement migration + model + `scopeLive`. Run, pass. Commit.
- [ ] **Step 3** — module registry test: `announcement_banner` exists, `default_install=false`, `default_sectors=['*']`. Add `config/modules.php` entry. Run, pass. Commit.
- [ ] **Step 4** — API test: `GET /api/v1/announcements` returns 403 when module disabled; when enabled returns `data.items` of live announcements ordered by `display_order` with `image_url`/`pdf_url`/`link_url`. Run, fail.
- [ ] **Step 5** — implement controller + resource + gated route; update `ApiEndpointDescriptionsSeeder`. Run, pass. Commit.
- [ ] **Step 6** — Livewire admin test: create/edit/delete an announcement, image+PDF upload via `File`, toggle `is_active`. Implement `AnnouncementBannerManager` + view + admin route. Run, pass. Commit.

### Track A3 — Tab-based admin pages (Feature 8)

Follow the `App\Livewire\Admin\Membership\MembershipPage` pattern (`#[Url]` tab, `switchTab`, `allowedTabs`, `@livewire(... , key: ...)` per tab).

#### Task A3.1: Business Directory categories tab (the quick win — restores the missing create action)

**Files:**
- Create: `app/Livewire/Admin/BusinessDirectory/BusinessDirectoryPage.php` + view
- Modify: `routes/tenant-web.php` (point `admin.business-directory.index` at the new host page), `resources/views/layouts/dashboard.blade.php`
- Test: `tests/Feature/Admin/BusinessDirectoryPageTest.php`

- [ ] **Step 1 — failing test.** Render `BusinessDirectoryPage`; assert tabs `listings` + `categories`; `switchTab('categories')` mounts the existing `CategoriesIndex` component; permission `business_directory.categories.view` gates the tab.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement** host component (tabs mount existing `Index` and `CategoriesIndex` children by key) + view + route; no sidebar change needed (single entry already).
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit** (`feat: expose business directory categories via tabbed admin page`).

#### Task A3.2: Professionals tabbed page

**Files:** Create `app/Livewire/Admin/Professionals/ProfessionalsPage.php` + view; modify `routes/tenant-web.php`, `dashboard.blade.php` (collapse 2 entries → 1). Test: `tests/Feature/Admin/ProfessionalsPageTest.php`.

- [ ] **Step 1** — test: tabs `professionals` + `categories` mount `ProfessionalTable` + `ProfessionalCategoryTable`; create/edit/show routes still resolve. Run, fail.
- [ ] **Step 2** — implement host page + view; repoint `admin.professionals.index`; collapse sidebar entries. Run, pass. Commit.

#### Task A3.3: Medicines tabbed page

**Files:** Create `app/Livewire/Admin/Medicines/MedicinesPage.php` + view; modify `routes/tenant-web.php`, `dashboard.blade.php`. Test: `tests/Feature/Admin/MedicinesPageTest.php`.

- [ ] **Step 1** — test: tabs `overview, medicines, generics, companies, classification, indications, lookups, import` mount the corresponding existing components (`classification` hosts Systemics+Therapeutics sub-sections; `lookups` hosts Forms+Pack Sizes). `allowedTabs()` validated; bad tab → default. Run, fail.
- [ ] **Step 2** — implement host page + view (the `classification`/`lookups` tabs render two `*Table` children stacked under sub-headings) + repoint routes; collapse the "Medicines Catalog" sidebar group to one entry. Run, pass. Commit.

### Track A4 — Recall & ID-card backend (Feature 5 + 7 web)

**Files:**
- Modify: `app/Http/Resources/Api/V1/Recall/RecallNoticeResource.php` (add `status`)
- Modify: `resources/views/livewire/public/recalls/show.blade.php:65-66` (field-name fix)
- Modify: `database/migrations/tenant/...` add a migration for two signature file refs on `id_card_templates`
- Modify: `app/Models/IdCardTemplate.php`, the ID-card template admin Livewire component + view (signature upload)
- Modify: `app/Http/Controllers/Api/V1/Me/ProfileController.php` (`transformProfile` → `president_signature_url`/`secretary_signature_url`)
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Tests: `tests/Feature/Api/V1/RecallApiTest.php`, `tests/Feature/Api/V1/Me/ProfileSignatureTest.php`, `tests/Feature/Admin/IdCardTemplateSignatureTest.php`

- [ ] **Step 1** — recall test: `GET /api/v1/recalls` items include `status`. Add `status` to `RecallNoticeResource`; update seeder. Run, pass. Commit.
- [ ] **Step 2** — fix `show.blade.php` `$item->manufacturer`→`manufacturer_name`, `$item->expiry_date`→`exp_date`; add/extend a recall web feature test asserting the rendered detail shows manufacturer + expiry. Run, pass. Commit.
- [ ] **Step 3** — id-card signature: migration + model test (two nullable file-id columns on `id_card_templates`). Implement. Run, pass. Commit.
- [ ] **Step 4** — admin test: ID-card template form uploads President + Secretary signature images. Implement upload in the template admin component + view. Run, pass. Commit.
- [ ] **Step 5** — profile API test: `GET /api/v1/me/profile` member payload includes `president_signature_url`/`secretary_signature_url` (null when unset, URL when set). Implement in `transformProfile`; update seeder. Run, pass. Commit.

**Wave 1 close:** run `composer test` on each track; merge all four track branches into `feature/public-site-enhancements`; resolve any `routes/tenant-*.php`, `dashboard.blade.php`, `ApiEndpointDescriptionsSeeder.php` overlaps (A2/A3/A4 all touch routes — merge sequentially, re-run `composer test` after each).

---

## WAVE 2 — Web public site (2 tracks, B1 → B2 sequential)

Both tracks touch the navbar/footer/public layout, so they run **sequentially**, not in parallel.

### Track B1 — Menu Builder (Feature 2)

**Files:**
- Create: `app/Livewire/Admin/Cms/MenuBuilder.php` + view
- Modify: `app/View/Components/Public/Navigation.php` (consume `MenuTree::navbarNodes()`), `resources/views/components/public/footer.blade.php` (render `MenuTree::footerNodes()`)
- Modify: `routes/tenant-web.php`, `dashboard.blade.php` (menu-builder admin route)
- Tests: `tests/Feature/Admin/MenuBuilderTest.php`, `tests/Feature/PublicSite/MenuRenderingTest.php`

- [ ] **Step 1** — test: `MenuBuilder` adds page/link/dropdown nodes, reorders, sets placement, nests one level, persists to `cms.menu_config`. Run, fail.
- [ ] **Step 2** — implement `MenuBuilder` + view. Run, pass. Commit.
- [ ] **Step 3** — test: navbar renders `navbar`-placed nodes (dropdowns nested); footer renders `footer`-placed nodes; module-disabled `page` nodes hidden. Run, fail.
- [ ] **Step 4** — update `Navigation.php` + `footer.blade.php` to consume `MenuTree`. Run, pass. Commit.

### Track B2 — Navbar variants + web marquee (Features 1 web, 3)

**Files:**
- Create: `resources/views/components/public/navigation-classic.blade.php`, `-centered.blade.php`, `-compact.blade.php`
- Create: `app/View/Components/Public/NewsTicker.php` + `resources/views/components/public/news-ticker.blade.php`
- Modify: `app/View/Components/Public/Navigation.php` (select partial by `theme.navbar_variant`)
- Modify: `resources/views/layouts/public.blade.php` (inject `<x-public.news-ticker/>` after navigation)
- Modify: `app/Livewire/Admin/Settings/ThemeSettingsForm.php` + view ("Navigation & Marquee" section: variant radio cards + marquee enabled/colors)
- Modify: `app/Http/Controllers/Api/V1/Meta/ConfigController.php` (+`marquee` block), `routes/tenant-api.php` (+`GET /api/v1/site/ticker`), create `app/Http/Controllers/Api/V1/Site/TickerController.php`, update `ApiEndpointDescriptionsSeeder.php`
- Tests: `tests/Feature/PublicSite/NavbarVariantTest.php`, `NewsTickerTest.php`, `tests/Feature/Api/V1/TickerApiTest.php`, `MetaConfigMarqueeTest.php`

- [ ] **Step 1** — test: `theme.navbar_variant` ∈ classic/centered/compact selects the matching partial; default `classic`. Run, fail.
- [ ] **Step 2** — extract current navbar into `navigation-classic`, build `-centered`/`-compact`, switch in `Navigation.php`. Run, pass. Commit.
- [ ] **Step 3** — test: `NewsTicker` renders when `theme.marquee.enabled`, hidden otherwise, uses `TickerService`, applies `background_hex`/`text_hex`. Implement component + inject in layout. Run, pass. Commit.
- [ ] **Step 4** — test: `ThemeSettingsForm` persists `theme.navbar_variant` + `theme.marquee.*`. Implement settings section. Run, pass. Commit.
- [ ] **Step 5** — test: `GET /api/v1/site/ticker` returns merged items; `GET /api/v1/meta/config` includes `marquee` block. Implement `TickerController` + route + config block; update seeder. Run, pass. Commit.

**Wave 2 close:** `composer test`; merge B1 then B2 into `feature/public-site-enhancements`.

---

## WAVE 3 — NCDA mobile (3 tracks, worktree-isolated)

First cut `feature/public-site-enhancements` off `main` in `ncda` and its worktrees. Track C1 (app-bar sweep) is broad; C2/C3 own specific screens — **C1 excludes the recall, home, you, and announcement screens** (migrated by C2/C3 themselves) so the three tracks stay disjoint.

### Track C1 — App bar consistency (Feature 6)

**Files:** ~36 raw-`AppBar` screens under `lib/features/*/`; delete duplicated `_MinimalAppBar`/`_MinimalEventsAppBar`/`_MinimalNewsAppBar` (events, event detail, news, trainings); reskin `lib/features/connect/view/connect_top_bar.dart`; document tokens on `lib/app/widgets/app_top_bar.dart`. Tests: widget tests per migrated feature group.

- [ ] **Step 1** — widget test: a representative migrated screen renders `AppTopBar.standard()` with correct title + back affordance. Run, fail.
- [ ] **Step 2** — migrate screens in batches by feature folder (adr, business, fundraiser, medicine, professional, recall-myreports, settings, etc.), replacing raw `AppBar` and the `_MinimalAppBar` duplicates with `AppTopBar.standard()`. Commit per feature-folder batch.
- [ ] **Step 3** — reskin `ConnectTopBar` to shared tokens; document app-bar tokens on `AppTopBar`. Run `flutter test`, pass. Commit.

### Track C2 — Recall fix + ID card signatures (Features 5 mobile, 7 mobile)

**Files:**
- Modify: `lib/features/recall/data/models/recall_notice.dart` (RecallNotice + RecallItem `fromJson` → real API keys), `lib/features/recall/data/repositories/recall_repository_impl.dart` (send `?lang`), `lib/features/recall/presentation/pages/recall_notices_page.dart` (`_NoticeCard` UI + its `AppTopBar` migration)
- Modify: `lib/features/profile/models/profile_details.dart` (`MemberBadge` parses signature URLs), `lib/features/you/view/you_page.dart` (pass signature URLs into `ProfileIdCardData`)
- Tests: `test/features/recall/...`, `test/features/you/...`

- [ ] **Step 1** — test: `RecallNotice.fromJson` against the real envelope keys (`title`, `description`, `reason`, `items_count`, `status`, `items[*].manufacturer_name`/`exp_date`/`mfg_date`/`item_reason`) populates fields. Run, fail.
- [ ] **Step 2** — rewrite `RecallNotice`/`RecallItem` `fromJson`; add `?lang` to the repository request. Run, pass. Commit.
- [ ] **Step 3** — test: `_NoticeCard` shows title + reason snippet + "N affected products" + date. Rebuild `_NoticeCard` + migrate the page header to `AppTopBar.standard()`. Run, pass. Commit.
- [ ] **Step 4** — test: `MemberBadge.fromJson` parses `president_signature_url`/`secretary_signature_url`; `you_page` passes them to `ProfileIdCardData`. Implement. Run, pass. Commit.

### Track C3 — Marquee + announcement modal (Features 1 mobile, 4 mobile)

**Files:**
- Modify: `lib/core/meta/models/meta_config.dart` (+`marquee` block, +`announcementBanner` flag in `ModuleFlags`), `lib/core/meta/http_meta_config_repository.dart`
- Create: `lib/features/content/.../ticker_repository.dart` (calls `GET /api/v1/site/ticker`), a `MarqueeStrip` widget
- Modify: `lib/features/home/view/home_page.dart` (reorder: banner → marquee → quick links → renewal cards; full-bleed red marquee, no gap, no chip)
- Create: announcement repository + a closable carousel bottom-sheet modal; trigger post-frame in `lib/app/view/app.dart` (once per session)
- Tests: `test/core/meta/...`, `test/features/home/...`, announcement modal widget test

- [ ] **Step 1** — test: `MetaConfig` parses `marquee` block + `announcementBanner` flag. Implement. Run, pass. Commit.
- [ ] **Step 2** — test: `MarqueeStrip` is full-bleed, red, hidden when disabled; tapping an item routes to detail. Implement widget + ticker repository. Run, pass. Commit.
- [ ] **Step 3** — reorder `home_page.dart` sections (banner, marquee flush/no-gap, quick links, renewal cards). Widget test for order. Run, pass. Commit.
- [ ] **Step 4** — test: announcement modal shows a carousel (image via `Image.network`, PDF via `pdfx`), X closes, appears once per session. Implement modal + repository + post-frame trigger gated on the `announcementBanner` flag. Run, pass. Commit.

**Wave 3 close:** `flutter test`; merge C1, then C2, then C3 into `feature/public-site-enhancements` (ncda).

---

## Final Integration

- [ ] Web: `composer test` green on `feature/public-site-enhancements`; `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`.
- [ ] Mobile: `flutter analyze` + `flutter test` green.
- [ ] Manual smoke: marquee toggle, each navbar variant, menu builder, announcement modal (web + mobile), recall card populated, ID card signatures, each tabbed admin page.
- [ ] Open one PR per repo from `feature/public-site-enhancements` (offer; do not merge without user direction).
- [ ] `composer dump-autoload` in the main checkout after removing worktrees.

## Notes / Risks

- Wave 1 tracks A2/A3/A4 all edit `routes/tenant-*.php` and `ApiEndpointDescriptionsSeeder.php` — merge sequentially with a `composer test` between merges.
- Menu-tree migration must convert **existing** tenant `cms.menu_config`, not only seed new tenants.
- After deleting/renaming the recall Dart model fields, grep all consumers in the mobile repo before commit.
- Recall screens: header migration (C1-excluded) is owned by C2 to avoid a two-track edit of the same file.
