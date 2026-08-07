# LAK App Store Readiness — Coordinated Backend + Mobile Design

- **Date:** 2026-06-24
- **Apps:** LAK = "Liquor Association Kathmandu" Flutter app (`fewaoms_clients_apps/lak`, repo `fewaoms_clients_lak`) + the multi-tenant SaaS backend (`web/`, tenant = `lak`).
- **Goal:** Make the LAK app submission-ready for the iOS App Store by fixing data-backed defects (empty price tab, generic placeholder avatars, stale board list) and polishing the UI (prices tab, You page, About-Developer, home, ID card, footer icon, chat placement, hero curve).
- **Canonical spec location:** this file (web repo). A copy lives at `lak/docs/superpowers/2026-06-24-lak-app-store-readiness-design.md` for the mobile worktree.

## Topology & hard constraints (drives all sequencing)

- The LAK app's production API base URL is **`https://lak.fewaoms.com`** (the NEW SaaS) — `lak/lib/core/config/tenant_constants.dart:10`. Every "data" symptom (no prices, missing board list, Bill-Gates avatars) is a **new-SaaS backend gap**, so those backend fixes must **deploy to lak.fewaoms.com** before the app reflects them.
- `https://lak.org.np` is still the **OLD** app on `fewatech` (LiteSpeed) and is the reference for correct behavior.
- **Deploy to prod is GATED.** Explicit user go-ahead is required before each prod deploy to lak.fewaoms.com and before the iOS build. ("go on" authorizes implement + test + PR only.)
- Work is **subagent-driven** with per-repo worktrees, an adversarial review gate before merge, and a merge/deploy gate (per global protocol).
- Any prod **data write** (e.g. member-types backfill) is gated and verified read-only first.

## Recon sources (ground truth)

Full reports in the session scratchpad: `recon-mobile.md`, `recon-web.md`, `recon-servers.md`, `recon-refapps.md`. Implementers should read the relevant report before touching code.

---

## Workstream A — Backend (`web/`, deploys to lak.fewaoms.com)

### A1 — Fix the empty price tab (CRITICAL, blocks app price display)

**Root cause (proven):** `/api/v1/prices/items` → `app/Http/Resources/PriceItemResource.php` builds `current_prices` from the flat columns `price_stockist…price_mrp`, which are **100% NULL** in `tenantlak.price_items`. The real prices (586 active rows) live in **`tenantlak.price_item_tiers`**, which the new SaaS code never reads — there is no `PriceItemTier` model, `tiers()` relation, or `CurrentPriceResolver` in `web/` (grep = none). The new migration `2026_06_21_100200_create_price_items_table.php` defines only the flat columns; the tier table exists in the tenant DB only because the import carried the old schema/data.

**Old reference (fewatech), to port:** `PriceItem::$appends['current_prices']` → `CurrentPriceResolver::forItem()` → `price_item_tiers` (TIERS = stockist/distributor/wholesale/retail/mrp). Live proof: `GET https://lak.org.np/api/v1/prices/items` returns real `current_prices`.

**Fix:** port the tier resolution into the new SaaS:
- Add `PriceItemTier` model + `price_item_tiers` migration (idempotent — table already exists in imported tenant DBs; guard with `hasTable`).
- Add `PriceItem::tiers()` relation + a `CurrentPriceResolver` (or accessor) producing `current_prices` keyed by the five tiers.
- Update `PriceItemResource` to emit `current_prices.{stockist,distributor,wholesale,retail,mrp}` cast to **float** (avoid the decimal→string trap), `null` when no tier value. Keep flat columns as a fallback for tenants that use them.
- API tester: update `ApiEndpointDescriptionsSeeder` for any payload change (mandatory rule).

**Tests:** item with tier rows → populated `current_prices`; item with no tiers → all-null; resource emits floats.
**Post-deploy verify:** `GET https://lak.fewaoms.com/api/v1/prices/items?lang=en` returns non-null prices.

### A2 — Per-item product image

`price_items` has **no image column**. Add one:
- Migration: nullable image path/collection on `price_items` (idempotent guard).
- Admin/owner upload in the price-list management UI (Livewire) — default surface = the admin price-list editor; confirm admin-vs-owner during implementation.
- Expose `image_url` (string|null) in `PriceItemResource` (via `MediaResolver`; null when absent — no initials here, this is a product not a person).
- API tester seeder updated.

**Tests:** resource includes `image_url`; upload validation (type/size).

### A3 — Initials avatar (server-side; stop baking the placeholder)

**Problem:** `MediaResolver::url(null)` → `placeholders/600_100_paceholder.png` (a beer photo). Two baked defaults: `Member/User::profilePhotoUrl()` bake `media.profile_default_path`; `HomeFeedService::buildBoardMembers()` (`:234`) bakes the beer placeholder. Web public views are already initials-based (`components/public/member-avatar.blade.php`); **the API is the side serving ugly defaults.**

**Fix (minimal, safe):** at the avatar chokepoints, **return `null`** (not a baked placeholder) when there is no real uploaded photo, and ensure the entity's **name** is present in the payload so clients render initials. Real uploaded photos are always preserved.
- `Member::profilePhotoUrl()` (`Member.php:206`), `User::profilePhotoUrl()` (`User.php:171`): return null when no real photo.
- `HomeFeedService::buildBoardMembers()` (`:234`): stop baking the beer placeholder; null + name.
- Business entries: use **`business_name`/`store_name`** for the initials source (mirror old `MemberDirectoryService::transformMember()` feeding `store_name ?: name`); person name otherwise.
- Do **NOT** change `MediaResolver::url()` itself (no name arg; also serves banners — too broad).
- Initials logic reference (old): `member-avatar.blade.php` — first char of up to 2 words, `mb_strtoupper`, Unicode-safe.

**Tests:** `profilePhotoUrl` null when no photo, unchanged when a real photo exists; business uses business_name; HomeFeed board members no longer emit the placeholder.

### A4 — Home member feed via member-types (board → founding → others)

**Source of truth:** `GET /api/v1/member-types` (ordered by `order_index`) + `GET /api/v1/member-types/{slug}/entries` (`routes/tenant-api.php:278-280`), backed by `member_type_entries`. Reserved curated slugs `board` (order 10) and `founding` (order 20) are seeded; any superadmin-created category is just another curated MemberType ("others"). The legacy `/api/v1/board/members` + `/founding-members` endpoints (and the home-feed `board_members` block) are **stale** and abandoned for this feed.

**Deliver:** to avoid N+1 on the home screen, add a combined aggregate endpoint (e.g. `GET /api/v1/member-types/home?lang=xx`) returning ordered types each with their entries: `[{ slug, name_en, name_ne, order_index, entries: [{ name, role, photo_url|null, ... }] }]`. Entries carry the A3 avatar rule (photo_url null → client initials). Update API tester seeder.

**⚠️ Data dependency (verify before relying on it):** lak's board/founding may currently live only in the legacy `board_members`/`founding_members` tables, with `member_type_entries` empty (member-types data is NOT auto-migrated). Read-only check on vps_main first; if empty, a one-off **backfill** legacy → `member_type_entries` is required so the home list isn't empty. **This is a gated prod data write** — verify and confirm with the user before running.

**Tests:** aggregate returns ordered types with entries; bilingual fields present; empty types omitted or empty-array (decide).

---

## Workstream B — LAK mobile app (the iOS submission)

### B1 — Prices tab redesign
- Add an **AppBar** (the products tab currently returns a null top bar — `home_shell_page.dart:344`): title (e.g. "Price List") + optional search.
- **Flatten cards** ("our style, no shadows, clear"): `products/widgets/product_card.dart` `Card elevation:5` → 0 / flat bordered; the filter chips currently sit in an `elevation:4` Card with Material `ChoiceChip` → restyle to flat toggle pills (reuse `toggle_pill_button.dart`).
- **Hide null tier rows** so the one populated price isn't buried among `—`.
- **Render the product image thumbnail** from A2 `image_url`.
- Pixel-verify on emulator.

### B2 — You page
- **Remove the gear/settings icon** from the top bar (`home_shell_page.dart:392-397`).
- **Move all settings menu items** (from `features/settings/view/settings_page.dart`) into the You page, placed **above** the "About Fewa Technologies" entry (`you/widgets/developer_entry_tile.dart`, anchored at `you_page.dart:258-259` and `non_member_view.dart:60-61`). Migrate **all** items.
- Remove the now-orphaned `SettingsPage` + its route if nothing else references it.

### B3 — About-Developer screen → FGEA
- Port FGEA's self-contained `lib/features/about_developer/` (barrel `about_developer.dart`, `about_developer_data.dart`, `view/about_developer_page.dart`) from `fgea-demo-app` into LAK. Same developer (Fewa Technologies) → company data carries over (keep `TODO(client)` placeholders sane for LAK).
- Copy the EN/NE `aboutDeveloper*` l10n keys into `lak/lib/l10n/arb/app_en.arb` + `app_ne.arb`.
- Copy asset `assets/about_developer/fewatech_logo.png` (31 KB) and register `- assets/about_developer/` in pubspec.
- Light-mode Facebook-style profile: flat AppBar → 16:9 gradient cover + 96px circular logo avatar w/ verified badge → name/tagline/PAN+Reg chips/Call·WhatsApp·Enquiry row → pinned tabs **About · Products · Enquiry**.
- Wire **You → "About Developer"** (`Icons.code_rounded`) to it, replacing the existing `developer/view/developer_page.dart` PageView.
- Enquiry tab: wire to LAK's existing contact/enquiry flow if present; otherwise port `contact_enquiry/` (+`url_launcher`). Decide during impl.
- Keep LAK theme tokens; inline FGEA tokens (`#2F80ED`, `#2DCDA4`, bg `#F4F7FB`, etc.) where the theme differs.
- Pixel-verify against the FGEA original.

### B4 — Footer "About Us" icon
- Change the bottom-nav "About Us" icon (`home_shell_page.dart:538-542`, currently `corporate_fare`) to **`Icons.info_outline`** (selected `Icons.info`) — the reference apps' convention.

### B5 — Home page
- **Remove the hero curve → straight line:** `home/widgets/home_curved_header.dart` `_BottomCurveClipper` (L546-570, applied L74-76) → flat bottom edge.
- **Remove the "member type" chip** below "Welcome back" (`home_curved_header.dart` chip L146-149 / class L503-544). *(Recon note: the "your association details will appear here" text wasn't found as separate copy — only the chip. Confirm during impl; remove only the chip unless the text is found.)*
- **Move the chat icon** (`_ChatButton` L134 / class L403-501) from the top header to a section/entry **before** the events section in `home_page.dart:104-128`; remove it from the header.
- **Add the member list below events:** board → founding → others, consuming A4. Per category: section title + member cards (photo-or-initials, name, role). Reuse `features/content/` widgets where compatible, but switch the data source to member-types (A4) rather than the legacy endpoints.
- Final home order: welcome → (chat entry) → events → board → founding → others.
- Pixel-verify.

### B6 — ID card → landscape (~1.585:1)
- Reshape `id_cards/widgets/vertical_member_card.dart` (currently `AspectRatio 638/1012` portrait) and `you/widgets/profile_id_card.dart` (fixed 290×462) to a **landscape ID-1/CR80 card (~1.585:1)**, wider (more screen width), with an internal relayout (photo left, member details right, QR placed appropriately) and "better fit".
- **Mock up first and get user sign-off** before committing the relayout.
- Pixel-verify.

### B7 — Avatar fallbacks → initials
- Ensure the remaining spots that still show a generic icon/photo fall back to **initials**: `vertical_member_card._PhotoFrame`, `view_profile_page`, `profile_options_page`, `home_shell_page.buildYouIcon`, `app_top_bar._ProfileActionButton`, `nearby_businesses_page._IconAvatar`.
- Reuse existing helpers (`you_page._initialsFrom`, `chat_list_page._initialsOf`) or extract a shared `InitialsAvatar` widget. Use **business name** for business entries.
- With A3 returning null for empty photos, these render initials automatically.

---

## API contracts (the coupling between A and B)

- `GET /api/v1/prices/items` → `items[].current_prices.{stockist,distributor,wholesale,retail,mrp}` (float|null) + `items[].image_url` (string|null).
- `GET /api/v1/member-types/home?lang=xx` → ordered `[{ slug, name_en, name_ne, order_index, entries: [{ name, role, photo_url|null, ... }] }]`.
- Avatar rule everywhere: photo fields return **null** (never the placeholder) when no real photo; `name`/`business_name` present so clients render initials.

## Build, test & verification

- **Backend:** TDD with the web suite; adversarial review agent on the diff; **gated** deploy to lak.fewaoms.com; post-deploy curl verification of the price + member-types endpoints.
- **Mobile:** `flutter analyze` + unit/widget tests; **emulator pixel-verify each screen** (reuse the running AVD; never spawn a second); then the **gated** iOS build for submission.
- **Subagent-driven:** an implementer + a review agent per workstream; tracking via TodoWrite (+ a tracking agent if >2 run in parallel).

## Sequence

1. **A1–A4** backend in a web worktree → review → **gated deploy** → verify endpoints (+ gated member-types backfill if needed).
2. **B1/B5/B7** (data-dependent) and **B2/B3/B4/B6** (pure-UI) in a lak worktree, in parallel → review → emulator pixel-verify.
3. **iOS build** (gated) for App Store submission.

## Open items / risks

- **member-types backfill** for lak (gated; verify read-only first).
- **ID-card landscape relayout** needs a mockup sign-off before commit.
- **A2 upload surface** (admin vs member-owner) — default admin; confirm.
- **About-Developer Enquiry tab** wiring (reuse LAK contact vs port FGEA `contact_enquiry`).
- **B5 chip text** — confirm whether the "association details will appear here" copy exists or it's only the chip.

## Notifications

Fire one desktop notification on workstream completion, at each gate (need-input), and on any hard failure, per the global notification spec.
