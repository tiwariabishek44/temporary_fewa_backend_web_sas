# Business Category Communication & Visibility Rules — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
>
> **Orchestration note (deliberate):** Per the project's standing subagent-orchestration model, each task is executed by a context-rich *reasoning* subagent, not a literal executor. This plan therefore locks **contracts + decomposition + sequencing + test requirements** (what must be consistent across parallel agents) and gives concrete **test scenarios** and **definition-of-done**, while leaving production implementation to the implementer's judgment within the repo's conventions. An adversarial review agent verifies each diff before merge.

**Goal:** Add an optional, default-OFF category/audience → target-category policy layer that gates listing visibility, contact-reveal, and a `can_contact` action across the web API, web pages, and the Flutter app — with zero behavioral change when the flag is off.

**Architecture:** One tenant table `business_category_rules` + 2 settings keys; one resolver `CommunicationPolicy` (composes with existing `AudienceScope`) backed by a per-tenant cached permission matrix; enforcement injected at the directory list/detail, the `BusinessListingResource`, and `meta/config`; admin Livewire "Rules" tab; mobile consumes `can_contact`.

**Tech Stack:** Laravel 12, Livewire 3, MySQL (tenant-scoped migrations), Sanctum; Flutter + flutter_bloc; PHPUnit + bloc_test/golden_toolkit.

**Spec:** `docs/superpowers/specs/2026-06-02-business-category-communication-rules-design.md` (authoritative; this plan implements it).

---

## Frozen contracts (all agents code against THESE — do not diverge)

### C1 — Table `business_category_rules` (tenant migration)
Columns: `id`, `viewer_category_id` (FK business_categories nullable, nullOnDelete), `viewer_audience` enum(`guest`,`registered_user`,`member`) nullable, `target_category_id` (FK business_categories NOT NULL, cascadeOnDelete), `effect` enum(`deny`,`allow`) default `deny`, `gate_visibility` bool default false, `gate_contact` bool default true, `gate_action` bool default true, `note` string nullable, timestamps. Indexes on target/viewer cols. App-level guard: ≥1 of (viewer_category_id, viewer_audience) set; unique (viewer_category_id, viewer_audience, target_category_id).

### C2 — Settings (`app_settings.business_directory.value_json`)
`communication_rules_enabled` (bool, default **false**); `communication_default_effect` (enum `allow|deny`, default `allow`).

### C3 — `App\Services\BusinessDirectory\CommunicationPolicy`
```
enabled(): bool
resolveViewer(?Authenticatable $user): ViewerIdentity   // {?int categoryId, string tier}
canSeeListing(?Authenticatable $user, BusinessListing $l): bool
canRevealContact(?Authenticatable $user, BusinessListing $l): bool
canContact(?Authenticatable $user, BusinessListing $l): bool
filterListingsQuery(Builder $q, ?Authenticatable $user): Builder
```
`enabled()===false` ⇒ canSee/Reveal/Contact return **true**, filter is a **no-op**. tier: `guest|registered_user|member`. categoryId = viewer's own active listing's category_id or null. Default-open; most-specific wins (category > audience); within specificity, `deny` > `allow`; a rule affects only gates with `gate_*=true`.

### C4 — API response additions (`BusinessListingResource`)
Add top-level `can_contact` (bool). When `canRevealContact` is false: set `phone_primary` → null AND drop `fields[]` entries whose `type ∈ {phone,email,url}`. Flag off ⇒ `can_contact=true`, fields unchanged (byte-for-byte). `meta/config` gains `business_directory.communication_rules_enabled` (bool).

### C5 — Mobile field
`can_contact` (bool, **default true when absent**) on `business_listing.dart` + `directory_listing.dart`.

---

## File structure

**web (create):** `database/migrations/tenant/2026_06_02_*_create_business_category_rules_table.php` · `app/Models/BusinessCategoryRule.php` · `app/Services/BusinessDirectory/CommunicationPolicy.php` · `app/Support/Visibility/ViewerIdentity.php` · `app/Livewire/Admin/BusinessDirectory/RulesConfig.php` · `resources/views/livewire/admin/business-directory/rules-config.blade.php` · tests under `tests/Unit/Services/BusinessDirectory/`, `tests/Feature/Api/V1/BusinessDirectory/`, `tests/Feature/Admin/`.
**web (modify):** `BusinessDirectoryController` (index/show) · `BusinessListingResource` · `Meta/ConfigController` · `Livewire/Public/BusinessDirectory/Index` + `public/businesses/show.blade.php` · `business-directory-page.blade.php` (tab) · `database/seeders/RolesAndPermissionsSeeder.php` · `ApiEndpointDescriptionsSeeder.php` · `NearbyBusinessController`.
**ncda (modify):** `features/businesses/models/business_listing.dart` · `features/business_directory/models/directory_listing.dart` · directory detail/tile + `businesses_page.dart` contact widgets · `lib/l10n/arb/app_en.arb` + `app_ne.arb` · tests under `test/features/`.

---

## WAVE 1 — Backend contract (1 implementer, sequential TDD; review before freeze)

> Dispatched as one backend implementer. Establishes C1–C4. Must run web's existing business tests **unmodified-green** plus new tests. Sets up its worktree per `feedback_parallel_worktree_testing` (shared vendor symlink + copied `.env` + test-DB pair) before running tests.

### Task 1.1 — Migration + model (C1)
- [ ] Write failing test `tests/Unit/Models/BusinessCategoryRuleTest.php`: asserts fillable, casts (3 bools), `viewerCategory()/targetCategory()` relations, and that the table exists after migrate. Run → fails.
- [ ] Implement tenant migration (reversible `down()`) + `BusinessCategoryRule` model with constants `EFFECT_DENY/ALLOW`, `AUDIENCE_GUEST/REGISTERED_USER/MEMBER`. Run → passes.
- [ ] Regenerate `php artisan tenants:dump-schema` (do NOT hand-edit `tenant-schema.sql`). Commit.

### Task 1.2 — Settings accessors (C2)
- [ ] Failing test: reading `communication_rules_enabled` defaults false; `communication_default_effect` defaults `allow`; round-trips via the `business_directory` settings JSON. 
- [ ] Implement accessor helpers (reuse the existing `app_settings.business_directory` read/write pattern from `BusinessDirectoryController::ensurePublicEnabled`). Passes. Commit.

### Task 1.3 — `CommunicationPolicy` resolver + cached matrix (C3)
- [ ] Failing unit tests `tests/Unit/Services/BusinessDirectory/CommunicationPolicyTest.php` covering: **flag off ⇒ allow-all + no-op filter**; default-open (no rules ⇒ allow); a `deny` rule with `gate_contact` hides contact but not visibility; category-specificity beats audience; deny>allow within same specificity; viewer with no listing ⇒ audience-tier only; guest tier resolution. (Concrete assertions per scenario — write them all first.)
- [ ] Run → fail. Implement resolver + `ViewerIdentity` + per-tenant cached matrix (tenant-aware cache store, explicit invalidation hooks). Run → pass. Commit.

### Task 1.4 — API enforcement + exposure (C4)
- [ ] Failing feature tests `tests/Feature/Api/V1/BusinessDirectory/CommunicationRulesApiTest.php`: with flag off, `index`/`show`/resource identical to today + `can_contact=true`; with flag on + a visibility-deny rule, listing absent from `index` and `show`→404; with a contact-deny rule, `phone_primary=null` and email/phone/url fields dropped, `can_contact=false`; owner always sees own listing full; `meta/config` exposes the flag. Assert existing `BusinessDirectoryApiTest`/`MyBusinessListingApiTest`/`NearbyBusinessApiTest` **still pass unmodified**.
- [ ] Implement: `filterListingsQuery` in `index` (after `AudienceScope`), 404 in `show`, resource gating + `can_contact`, `meta/config` key, `NearbyBusinessController` filter. Update `ApiEndpointDescriptionsSeeder` + run `php artisan apis:sync && db:seed`. Run all → green. Commit.

**Wave 1 exit:** review agent passes on the diff → contracts C1–C4 frozen → Wave 2 launches.

---

## WAVE 2 — Surfaces in parallel (3 implementers + review + preview; tracking agent ON)

> All three code against frozen C1–C5. Independent files → no conflicts.

### Task 2.1 — Web admin "Rules" tab (Livewire)
- [ ] Failing Livewire tests `tests/Feature/Admin/BusinessDirectoryRulesConfigTest.php`: permission `business_directory.rules.manage` gates access; master toggle persists; create/edit/delete a rule (viewer category OR audience tier, target category, effect, 3 gate checkboxes); "both directions" writes the mirror row; cache invalidated on save.
- [ ] Implement `RulesConfig` component + blade (tenant **design tokens**: `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:`); add tab to `business-directory-page.blade.php`; seed permission in `RolesAndPermissionsSeeder`. Green. Commit.

### Task 2.2 — Web public/user parity
- [ ] Failing tests: public `Index` list filtered + `public/businesses/show` 404 on visibility-deny; contact block hidden on contact-deny; flag off ⇒ unchanged.
- [ ] Implement the same `CommunicationPolicy` gates in `Livewire/Public/BusinessDirectory/Index` + `show.blade.php`. Green. Commit.

### Task 2.3 — Mobile `can_contact` (ncda)
- [ ] Failing bloc test: model parses `can_contact`; **defaults true when absent**. Failing widget/golden tests (sm/md/lg) for locked vs unlocked contact states.
- [ ] Implement model field + UI lock state (contact block hidden + disabled "Request access" affordance, info copy) + en/ne l10n keys (`bizContactLocked`, `bizRequestAccess`). `flutter analyze` + `flutter test` green (own `flutter pub get` in worktree). Commit.

---

## WAVE 3 — Verify & ship (per task)
- Adversarial **review agent** on the full diff (web + mobile) — bugs, conventions, regressions, the non-blocking invariant, cross-tenant cache scope.
- **browser-preview** (Playwright) for admin Rules tab + public pages; **device-preview** (emulator) for mobile locked/unlocked states.
- **github agent:** PR → CI `mergeable` gate → **confirm at merge/deploy gate** → CLI ff-merge to `main` → prod↔main ff-sync (push `production` → runner deploys) → pull local + reset worktree. ncda: merge `main` + emulator-verify + APK.
- Update `docs/implementations/` per repo conventions.

---

## Self-review

**Spec coverage:** §4 table→1.1; §4.2 settings→1.2; §5 resolver+matrix→1.3; §6 contacts + §7 enforcement→1.4/2.2; §8 admin+perm→2.1; §9 tester-sync→1.4; §10 mobile→2.3; §11 tests→every task (both flag states); §12 migration safety→1.1; §13 Phase-2 hooks→table+resolver accept future rows (no task needed, by design). No gaps.

**Placeholder scan:** No TBD/TODO; each task names exact files + concrete test scenarios + commit. (Production code intentionally delegated to reasoning implementers per the orchestration note — test scenarios and contracts are concrete.)

**Type consistency:** `can_contact` (snake API / `canContact` Dart) used consistently C3–C5; `CommunicationPolicy` method names match across 1.3/1.4/2.2; gate names `gate_visibility/contact/action` consistent C1↔C3↔2.1; `viewer_audience` values identical C1↔C3.
