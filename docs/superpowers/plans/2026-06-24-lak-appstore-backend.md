# LAK App Store Readiness — Backend Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task. Each task is dispatched to a fresh TDD implementer subagent and gated by a reviewer. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Make the LAK tenant's API on lak.fewaoms.com serve real product prices, per-item product images, initials-not-placeholder avatars, and a member-types-backed home member feed.

**Architecture:** Laravel multi-tenant SaaS (`web/`). Tenant API under `routes/tenant-api.php`, controllers `app/Http/Controllers/Api/V1/*`, resources `app/Http/Resources/*`. Tenant migrations under `database/migrations/tenant/`. Port proven logic from the old fewatech monolith (`lak.org.np`) where applicable.

**Tech Stack:** PHP 8.4, Laravel, stancl/tenancy, PHPUnit, Livewire (admin), MediaResolver media layer.

## Global Constraints

- Tenant API base for verification: `https://lak.fewaoms.com` (NEW SaaS). Old reference: `https://lak.org.np` (fewatech).
- Every payload change MUST update `database/seeders/ApiEndpointDescriptionsSeeder.php` (API-tester sync rule) in the same commit.
- Tenant migrations must be idempotent (`Schema::hasTable` / `hasColumn` guards) — imported tenant DBs may already carry the old schema (e.g. `price_item_tiers` already exists in `tenantlak`).
- Currency = NPR, no currency column. Tier keys: `stockist, distributor, wholesale, retail, mrp`.
- Cast money to `float` in API output (avoid decimal→string).
- Avatar rule: when no real uploaded photo exists, photo fields return `null` (never the beer placeholder); the entity's display name (or `business_name`/`store_name` for businesses) is present so the client renders initials. Real photos always preserved.
- Do NOT modify `MediaResolver::url()` globally.
- Prod deploy + any prod data write (member-types backfill) are GATED — stop and ask.
- Branch-verify every commit: `[ "$(git branch --show-current)" = "<branch>" ] && git add <explicit paths> && git commit`. Never `git add -A`/`.`.

---

### Task A1: Port price tiers so `/api/v1/prices/items` returns real prices (CRITICAL)

**Files:**
- Create: `app/Models/PriceItemTier.php`
- Create: `app/Support/Prices/CurrentPriceResolver.php` (or an accessor on `PriceItem`)
- Create: `database/migrations/tenant/2026_06_24_100100_create_price_item_tiers_table.php` (idempotent — guard `hasTable`)
- Modify: `app/Models/PriceItem.php` (add `tiers()` hasMany + `current_prices` appended attribute)
- Modify: `app/Http/Resources/PriceItemResource.php` (emit `current_prices.{tier}` as float|null from tiers, flat columns as fallback)
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Test: `tests/Feature/Api/V1/Prices/PriceItemsCurrentPricesTest.php`

**Interfaces:**
- Consumes: existing `price_items` rows; existing `price_item_tiers` rows in imported tenant DBs (columns: item FK, tier name, amount, active flag — confirm exact columns by reading `tenantlak.price_item_tiers` structure read-only on vps_main, and the old `PriceItemTier` model on fewatech at `/home/fewatech/lak.org.np`).
- Produces: `PriceItemResource` JSON → `current_prices: { stockist:float|null, distributor:float|null, wholesale:float|null, retail:float|null, mrp:float|null }`. B1 (mobile) consumes exactly these keys.

**Steps:**
- [ ] **Step 1 — Read the reference.** Read old fewatech `app/Models/PriceItem.php`, `PriceItemTier`, `CurrentPriceResolver`, and the new SaaS `PriceItemResource.php` + price_items migration. Confirm tier table columns via a READ-ONLY `SELECT` on `tenantlak.price_item_tiers` (vps_main). Document the exact schema in the test file header.
- [ ] **Step 2 — Failing test.** Write `PriceItemsCurrentPricesTest`: seed a `price_items` row + 2 `price_item_tiers` rows (e.g. distributor=3082.57, mrp=4000) → assert `PriceItemResource` `current_prices.distributor === 3082.57` (float) and untiered keys are null. Also a test that an item with no tiers returns all-null `current_prices`.
- [ ] **Step 3 — Run, verify fail.** `php artisan test --filter=PriceItemsCurrentPricesTest` → fails (no relation/resolver).
- [ ] **Step 4 — Implement.** `PriceItemTier` model + migration (idempotent), `PriceItem::tiers()` + `current_prices` accessor via `CurrentPriceResolver::forItem()`, update `PriceItemResource` to prefer tiers and cast float. Keep flat columns as fallback when no tiers.
- [ ] **Step 5 — Run, verify pass.** `php artisan test --filter=PriceItemsCurrentPricesTest` → pass. Run the existing prices test group to confirm no regression.
- [ ] **Step 6 — API tester sync.** Update `ApiEndpointDescriptionsSeeder` for the `prices/items` response shape.
- [ ] **Step 7 — Commit** (branch-verified, explicit paths).

**Definition of done:** unit/feature tests green; `current_prices` populated from tiers; no regression in the prices test suite. (Live curl verification happens post-deploy in the deploy gate.)

---

### Task A2: Per-item product image

**Files:**
- Create: `database/migrations/tenant/2026_06_24_100200_add_image_to_price_items_table.php` (idempotent `hasColumn` guard)
- Modify: `app/Models/PriceItem.php` (fillable/media accessor for image)
- Modify: `app/Http/Resources/PriceItemResource.php` (add `image_url` string|null via MediaResolver)
- Modify: the admin price-list editor Livewire component (locate under `app/Livewire/Admin/**Price**` — read to confirm) to add an image upload per item
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Test: `tests/Feature/Api/V1/Prices/PriceItemImageTest.php` + an admin upload test

**Interfaces:**
- Produces: `PriceItemResource` → `image_url: string|null`. B1 consumes it for the thumbnail.

**Steps:**
- [ ] **Step 1 — Locate the admin price editor** and the project's image-upload convention (how other modules store images: column path vs media collection). Match it.
- [ ] **Step 2 — Failing test.** Resource test: item with an image path → `image_url` is the resolved URL; item without → null.
- [ ] **Step 3 — Verify fail.**
- [ ] **Step 4 — Implement** migration (nullable image column, idempotent), model accessor, resource field, admin upload control (type/size validation per existing convention).
- [ ] **Step 5 — Verify pass** + admin upload test green.
- [ ] **Step 6 — API tester sync.**
- [ ] **Step 7 — Commit.**

**Definition of done:** `image_url` in payload; admin can upload an image to a price item; validation enforced; tests green.

---

### Task A3: Initials avatar — stop baking the placeholder

**Files:**
- Modify: `app/Models/Member.php` (~`profilePhotoUrl()` :206)
- Modify: `app/Models/User.php` (~`profilePhotoUrl()` :171)
- Modify: `app/Services/Mobile/HomeFeedService.php` (~`buildBoardMembers()` :234)
- (Optional, confirm) member-type / professional / business resources that bake a default
- Test: `tests/Feature/Avatars/InitialsFallbackTest.php`

**Interfaces:**
- Produces: avatar/photo fields return `null` when no real photo; payloads keep a name field (`name`, or `business_name`/`store_name` for businesses). Mobile B7 + web `member-avatar.blade.php` render initials from that name.

**Steps:**
- [ ] **Step 1 — Read** `Member::profilePhotoUrl`, `User::profilePhotoUrl`, `HomeFeedService::buildBoardMembers`, and the old `member-avatar.blade.php` initials logic. Confirm where each currently bakes a default (`media.profile_default_path` / the beer placeholder).
- [ ] **Step 2 — Failing tests.** (a) Member with no photo → `profilePhotoUrl()` null. (b) Member with a real photo → unchanged URL. (c) HomeFeed board members with no photo → photo field null, name present. (d) A business entity's name source resolves to `business_name`/`store_name`.
- [ ] **Step 3 — Verify fail.**
- [ ] **Step 4 — Implement.** Return null instead of baking placeholder; ensure name fields present; business uses business_name. Do NOT touch `MediaResolver::url()`.
- [ ] **Step 5 — Verify pass.** Run the home-feed + member resource test groups for regressions.
- [ ] **Step 6 — Commit.**

**Definition of done:** no endpoint emits the beer/profile placeholder; real photos preserved; name available for initials; tests green.

---

### Task A4: Member-types home aggregate feed (board → founding → others)

**Files:**
- Modify: `routes/tenant-api.php` (~278-280: add `GET /api/v1/member-types/home`)
- Modify: `app/Http/Controllers/Api/V1/MemberTypes/MemberTypeController.php` (add `home()`)
- Modify/Use: `app/Services/MemberTypes/MemberTypePublicService.php` (aggregate ordered types + entries)
- Create: `app/Http/Resources/MemberTypeHomeResource.php` (if needed)
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Test: `tests/Feature/Api/V1/MemberTypes/MemberTypeHomeTest.php`

**Interfaces:**
- Produces: `GET /api/v1/member-types/home?lang=xx` → ordered `[{ slug, name_en, name_ne, order_index, entries: [{ id, name, role, photo_url|null, ...bilingual values }] }]`. Entries follow the A3 avatar rule. B5 (mobile home list) consumes this.

**Steps:**
- [ ] **Step 1 — Read** the existing member-types list/entries controller + `MemberTypePublicService` + `MemberTypeSeeder` (reserved slugs `board`/`founding`). Decide whether to extend the service or add an aggregate method.
- [ ] **Step 2 — Failing test.** Seed member types (board order 10, founding order 20, a custom "advisors" order 30) each with entries → assert `home` returns them ordered with nested entries, bilingual fields, and `photo_url` null when no photo.
- [ ] **Step 3 — Verify fail.**
- [ ] **Step 4 — Implement** the aggregate endpoint + resource, ordered by `order_index`, entries nested.
- [ ] **Step 5 — Verify pass.**
- [ ] **Step 6 — API tester sync.**
- [ ] **Step 7 — Commit.**
- [ ] **Step 8 — DATA CHECK (read-only, then GATE).** On vps_main, READ-ONLY count `tenantlak.member_type_entries` for `board`/`founding`. If empty (data only in legacy `board_members`/`founding_members`), STOP and report — a gated backfill command/migration is required before the home list will be non-empty for lak. Do not write prod data without explicit approval.

**Definition of done:** aggregate endpoint tested green; data-presence for lak verified read-only and reported (backfill proposed if empty).

---

## Self-Review (coverage)

- Spec A1 → Task A1 ✓ · A2 → Task A2 ✓ · A3 → Task A3 ✓ · A4 → Task A4 ✓.
- API contracts (`current_prices`+`image_url`, member-types home, null-avatar+name) all produced by A1/A2/A4/A3 respectively.
- API-tester sync folded into A1, A2, A4. Idempotent migrations required by Global Constraints. Member-types backfill surfaced as a gated step in A4/Step 8.

## Deploy gate (after all tasks + review)

PR → review → **STOP and ask** before deploying to lak.fewaoms.com. Post-deploy verify:
- `curl https://lak.fewaoms.com/api/v1/prices/items?lang=en` → non-null `current_prices`.
- `curl https://lak.fewaoms.com/api/v1/member-types/home?lang=en` → ordered types with entries.
