# Business Category Communication & Visibility Rules — Design Spec

- **Date:** 2026-06-02
- **Effort:** business-rules (Item 1)
- **Branch:** `feature/business-rules` (web + ncda, off `main`)
- **Repos:** `web` (Laravel 12 / Livewire 3, tenant-scoped) + `fewaoms_clients_apps/ncda` (Flutter / BLoC)
- **Status:** Approved design → spec for review

---

## 1. Summary

Add an **optional, admin-controlled policy layer** over the existing Business Directory that governs *the flow of communication and visibility between business categories*:

- Which **viewer** (by business **category**, or by coarse **audience tier** — guest / registered user / member) may **see**, **see the contacts of**, or **contact** a listing in a given **target category**.
- Rules are **directional** (viewer→target). One-way is the primitive; two-way is two rows (admin UI offers a "both directions" helper).
- The shared payload being gated is **contact information** (phone/email/website) that the directory **already collects at listing submission**.

## 2. Non-negotiable invariant — additive & non-blocking

> The entire feature is wrapped by a master flag `communication_rules_enabled` that **defaults `false`**. When off (and for every tenant today), the resolver short-circuits to **allow-all**, and **every existing endpoint, response shape, and flow behaves byte-for-byte as it does now.**

Concretely:
- No existing column is changed or dropped. (Contacts already exist — see §6.)
- `BusinessListingResource` emits the identical payload when the flag is off (contacts present, `can_contact: true`).
- Existing tests must stay green **unmodified**. New behavior is covered by **new** tests that toggle the flag on.
- The flag lives alongside the 5 existing settings in `app_settings.business_directory.value_json` (same read/write pattern).

## 3. Goals / Non-goals

**Goals (Item 1):**
1. Data model + resolver for category/audience → target-category gating across 3 gates: **visibility**, **contact-reveal**, **action (can_contact)**.
2. Default-**open** semantics: when enabled, an undefined pair stays allowed; rules **restrict** (`deny`), with optional explicit `allow` overrides.
3. Admin UI to manage rules + master toggle (web Livewire).
4. Enforce in the existing public/member API + expose `can_contact` to clients; surface the flag in `meta/config`.
5. Mobile (ncda) honors `can_contact` (show/hide contact block, show a locked/"request access" state).
6. Per-tenant **cached permission matrix** as the evaluation core (this *is* Part-2's "API optimization", built in now).

**Non-goals (deferred to Phase 2 / later items):**
- Auto-generating default rule edges when a category is created ("auto flow based on category").
- An actual contact-request / messaging / inbox flow. Item 1 only exposes `can_contact`; the "request access" UI is a **disabled/info state**, not a working request pipeline.
- Hierarchical categories (categories remain a flat list).

## 4. Data model (web, tenant DB)

### 4.1 New table `business_category_rules`

| column | type | notes |
|---|---|---|
| `id` | bigint PK | |
| `viewer_category_id` | FK→`business_categories.id`, **nullable**, `nullOnDelete` | the viewer's business category ("from"); NULL ⇒ rule keys off audience tier only |
| `viewer_audience` | enum(`guest`,`registered_user`,`member`) **nullable** | coarse tier; lets the rule apply to viewers **without** a category |
| `target_category_id` | FK→`business_categories.id`, **required**, `cascadeOnDelete` | the listing's category ("to") |
| `effect` | enum(`deny`,`allow`) default `deny` | default-open ⇒ rules usually `deny`; `allow` is an explicit override / future default-deny mode |
| `gate_visibility` | bool default `false` | controls whether the listing is *seen* |
| `gate_contact` | bool default `true` | controls whether contact fields are *revealed* |
| `gate_action` | bool default `true` | controls the `can_contact` action flag |
| `note` | string nullable | optional admin memo (e.g. why) |
| `timestamps` | | |

**Constraints / indexes:**
- CHECK (application-level, since MySQL CHECK is unreliable here): at least one of `viewer_category_id`, `viewer_audience` is non-null.
- Unique: (`viewer_category_id`, `viewer_audience`, `target_category_id`) — one rule per viewer↦target pair (the 3 gate bools + effect live on that row). Enforce in the FormRequest + a DB unique index treating NULLs carefully (MySQL treats NULLs as distinct, so also guard in code).
- Index on (`target_category_id`), (`viewer_category_id`), (`viewer_audience`).

**Reversible `down()`** drops the table. Migration is **tenant-scoped** (`database/migrations/tenant/`). Regenerate the tenant schema dump via `php artisan tenants:dump-schema` afterward — **never hand-edit** `tenant-schema.sql`.

### 4.2 Settings (no new table)

In `app_settings.business_directory.value_json` add:
- `communication_rules_enabled` (bool, default `false`) — master flag.
- `communication_default_effect` (enum `allow|deny`, default `allow`) — keeps default-open explicit and leaves the door open to a default-deny mode without a schema change.

Read via the existing `AppSetting::query()->where('key','business_directory')` pattern (see `BusinessDirectoryController::ensurePublicEnabled`). Write via the admin Settings/Rules component. Respect `Settings` cache flush conventions.

### 4.3 Model

`App\Models\BusinessCategoryRule` — fillable for the columns above; casts for the 3 gate bools; `belongsTo` viewerCategory/targetCategory. Constants for `EFFECT_*`, `AUDIENCE_*`.

## 5. Resolver — `App\Services\BusinessDirectory\CommunicationPolicy`

Single source of truth for every gate decision. Composes with the existing `App\Support\Visibility\AudienceScope` (module-level members-only gate) rather than replacing it — AudienceScope runs first (unchanged), then the category policy refines.

```
enabled(): bool                       // reads communication_rules_enabled
resolveViewer($user): ViewerIdentity  // { categoryId?: int, tier: guest|registered_user|member }
can(string $gate, ViewerIdentity $v, int $targetCategoryId): bool
filterListingsQuery(Builder $q, $user): Builder   // visibility gate for list endpoints
canContact($user, BusinessListing $l): bool       // action gate (drives can_contact)
canRevealContact($user, BusinessListing $l): bool  // contact gate
```

**Short-circuit:** if `!enabled()` → every `can*` returns `true` and `filterListingsQuery` is a no-op. **This is the non-blocking guarantee in one place.**

**Viewer resolution:**
- `tier`: `guest` (no auth), `member` (auth + `users.is_member`), else `registered_user`. Resolve the API user via the `sanctum` guard (mirror the existing controller note about public-group routes ignoring Bearer unless resolved explicitly).
- `categoryId`: the category of the viewer's **own** active business listing, if any (one listing per user — `unique(user_id)`), else null.

**Evaluation (default-open):**
1. Start from `communication_default_effect` (allow).
2. Find matching rules for (viewer, targetCategory) — a rule matches if its `target_category_id` = target **and** (`viewer_category_id` = viewer.categoryId OR `viewer_audience` = viewer.tier; null fields are wildcards on that dimension).
3. Precedence: most-specific wins — **category match > audience match**; within the same specificity, **`deny` > `allow`** for that gate (deny is conservative). A rule only affects a gate whose `gate_* = true`.
4. Result per gate.

**Cached permission matrix (the optimization):**
- Build a per-tenant matrix: `viewerKey → targetCategoryId → {visibility, contact, action}` where `viewerKey ∈ {cat:<id>, tier:guest, tier:registered_user, tier:member}`.
- Cache under a tenant-scoped key (e.g. `biz_dir:policy_matrix:v1`). **Use the tenant-aware cache store and invalidate explicitly** — do NOT rely on a shared central cache (cross-tenant cache-scope caution from prior incident). Invalidate on any `business_category_rules` create/update/delete, `business_categories` delete, and settings change.
- Per request: resolve viewer once, do O(1) lookups.

## 6. Contacts — what gets gated (no schema change)

Already collected at listing submission and currently emitted to everyone:
- `business_listings.phone_primary` (structured column) — `BusinessListingResource` line ~37.
- Public EAV fields seeded by `SeedDefaultFieldDefinitions`: `email` (type `email`), `phone_secondary` (`phone`), `website` (`url`) — emitted in the `fields[]` array (line ~70). The `type` enum already includes `text,email,number,select,image,url,textarea,phone`.

**Contact-reveal gate** = when `canRevealContact` is false: omit `phone_primary` (null it) and drop any `fields[]` entry whose definition `type ∈ {phone, email, url}`. All other fields (text/number/select/image/textarea/etc.) are unaffected. When the flag is off or the gate allows, output is unchanged.

## 7. Enforcement points (all no-op when flag off)

| # | File | Change |
|---|---|---|
| 1 | `app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController@index` | after the existing `AudienceScope::applyToQuery`, apply `CommunicationPolicy::filterListingsQuery` (visibility gate) |
| 2 | `…BusinessDirectoryController@show` | if visibility denied for target category → `404 NOT_FOUND` (mirror the existing not-found shape; don't leak existence) |
| 3 | `app/Http/Resources/BusinessListingResource` | accept a resolved policy context; strip contact fields when contact gate denies; add `can_contact` (action gate) and (optional) `contact_locked` reason key |
| 4 | `…MyBusinessListingController` / member endpoints | **unchanged** — an owner always sees/uses their own listing fully |
| 5 | `app/Http/Controllers/Api/V1/Meta/ConfigController` | add `business_directory.communication_rules_enabled` to the payload (light; per-listing `can_contact` carries the rest) |
| 6 | Public web `Public\BusinessDirectory\Index` + `public/businesses/show` | mirror the visibility + contact-reveal gates so web parity holds (web uses the same resolver) |

`NearbyBusinessController` honors the same visibility filter when the flag is on.

## 8. Permissions & Admin UI (web Livewire)

- New permission `business_directory.rules.manage` (seed in `RolesAndPermissionsSeeder`; grant to the same admin roles that have `business_directory.settings.manage`).
- New tab **"Rules"** in `Livewire/Admin/BusinessDirectory/BusinessDirectoryPage` (beside Index │ Categories │ Fields │ Settings).
- Component `Livewire/Admin/BusinessDirectory/RulesConfig`:
  - Master toggle `communication_rules_enabled` (+ `communication_default_effect`).
  - Rule list with add/edit/delete: viewer (category picker *or* audience tier), target category, `effect`, the 3 gate checkboxes, optional note, and a **"both directions"** convenience that writes the mirror row.
  - Uses tenant admin **design tokens** (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:`), matching the other admin tabs.
- Invalidate the policy matrix cache on every save/delete.

## 9. API tester sync

Any new/changed `/api/v1/*` route or payload field MUST update `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit (`php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`). Item 1 changes are mostly additive fields (`can_contact`, `meta/config` key) — document them; no new public routes are strictly required.

## 10. Mobile (ncda)

- **Models:** add `canContact` (bool, default `true`) to `features/businesses/models/business_listing.dart` and `features/business_directory/models/directory_listing.dart`; parse from API, default `true` when absent (backward-safe).
- **UI:** in directory detail + tile and `businesses_page`, when `canContact == false` render the contact block in a **locked state** ("Contact available to permitted businesses" / a disabled "Request access" affordance — no live request flow in Item 1). When `true` (incl. flag-off), behave exactly as today.
- **Visibility** is server-enforced (filtered list / 404) — the app needs no special handling beyond graceful empty/not-found states it already has.
- **l10n:** add en/ne keys (`bizContactLocked`, `bizRequestAccess`, …). 
- **Tests:** bloc tests (parse `can_contact`, default true), widget/golden tests at sm/md/lg for locked vs unlocked contact states.

## 11. Testing

**Web (must cover BOTH flag states):**
- Unit: `CommunicationPolicy` resolution matrix — category vs audience precedence, deny>allow, gate isolation, default-open, **flag-off ⇒ allow-all**.
- Feature/API: `index` filtering, `show` 404 on visibility deny, `BusinessListingResource` contact stripping + `can_contact`, owner-always-full, `meta/config` key.
- Livewire: RulesConfig CRUD + permission gate + "both directions".
- Cache: matrix invalidation on rule/category/settings change.
- **Regression:** existing `BusinessDirectoryApiTest`, `MyBusinessListingApiTest`, `NearbyBusinessApiTest`, `BusinessDirectoryPageTest` pass **unmodified**.

**Mobile:** bloc + widget/golden as above; flag-off path = current behavior.

## 12. Migration safety & rollback

- New table only; nullable/defaulted columns; reversible `down()`.
- Feature dark by default → deploy is inert until an admin enables it.
- Rollback = flip flag off (instant, no data loss) or drop the table via `down()`.
- Regenerate `tenant-schema.sql` via artisan; verify new-tenant provisioning still works.

## 13. Phase 2 hooks (designed-for, not built)

- **Auto-flow from categories:** a generator that, on category create, seeds default `business_category_rules` rows from a template/preset. The table + resolver already accept these rows with zero change.
- **Optimization:** the cached matrix is the substrate; Phase 2 can add warmers / per-viewer precomputation.

## 14. Open assumptions (flag if wrong)

1. "Member" = `users.is_member` true; "registered_user" = authenticated non-member. (Matches existing model.)
2. A viewer's category = their **own** single active listing's category. Users with no listing ⇒ no category ⇒ audience-tier rules only.
3. The "request access" affordance is a non-functional placeholder in Item 1.
4. Web parity (§7 #6) is in scope for Item 1 (not deferred), since the public web page mirrors the API today.

## 15. Definition of Done

- Migration + model + `CommunicationPolicy` + cache, all green under both flag states.
- Enforcement wired in the 6 points; existing tests unmodified & green; new tests green.
- Admin Rules tab functional, permission-gated, design-token compliant; browser-verified.
- `can_contact` + `meta/config` key exposed; ApiEndpointDescriptionsSeeder synced.
- ncda honors `can_contact`; locked/unlocked states; en/ne; goldens; emulator-verified.
- Reviewed by the adversarial review agent; browser/device-preview confirmed.
- Spec + implementation docs updated; PR per the per-task flow (PR → ff-merge → prod↔main sync → local), confirmed at the merge/deploy gate.
