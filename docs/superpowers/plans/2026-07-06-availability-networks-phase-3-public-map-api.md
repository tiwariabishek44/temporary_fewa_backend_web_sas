# Availability Networks — Phase 3 (Public Map + District List + Public API) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Steps use `- [ ]` checkboxes.

**Goal:** A public page per published Network at `/availability/{slug}` showing a **server-rendered Nepal district choropleth** (shaded by approved-available provider count) + a **district-wise provider list** (lazy drill), plus a public read **API** — and the account-deletion **scrub** the Phase 2 review flagged as a Phase 3 prerequisite.

**Architecture:** Reuse the existing `config/nepal-districts.php` SVG data + the `LocationAnalyticsService`/`TenantCache` aggregation pattern. A new `AvailabilityMapService` computes per-district counts (cached 5 min, busted on moderation) and provider lists. Public web = thin `PublicAvailabilityController` + `layouts.public` Blade + vanilla JS (NO Alpine). Public API = `ApiResponse::success` envelope in the non-sanctum group. The scrub adds `BusinessListingDeleted`/`NcdaBusinessListingDeleted` events + listeners mirroring the Phase 2 unlist pattern.

**Tech Stack:** Laravel 12, Blade + Tailwind, vanilla JS (rides `resources/js/app.js`), PHPUnit. Builds on Phases 0-2 (all in prod).

**Spec:** `docs/superpowers/specs/2026-07-05-availability-networks-design.md` §5 (public map), §8 (district list), §10 (public API), §12 (edge cases).

## Global Constraints

- **Test harness:** extends `Tests\TestCase`; `use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;`; `setUp()`: `parent::setUp();` + `Event::fake([\Stancl\Tenancy\Events\TenantCreated::class, \Stancl\Tenancy\Events\TenantDeleted::class]);` (do NOT fake events you assert). Module-gated HTTP tests MUST enable the module + `\App\Support\Settings\Settings::flushCache()` in setUp (see the Phase 2 lesson: `AppSetting::updateOrCreate(['key'=>'modules.availability_networks'],['value_bool'=>true,...])` then `Settings::flushCache()`), and skip tenancy middleware (`$this->withoutMiddleware([\Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class, \Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain::class])`).
- **Run tests:** `php artisan test --configuration=phpunit.availability.xml --filter=<Class>` from the worktree (isolated `:3307` container). Implementers: WRITE test+code+COMMIT, do NOT run the suite (backgrounds ~110s, stalls); the orchestrator verifies. Use `$model->refresh()` before asserting DB-default columns.
- **Public pages = NO Alpine.** Controller + Blade `@extends('layouts.public')` + vanilla JS. `@push('head')` from a body component is silently dropped → put `<style>` inline in the body or use `@push('scripts')`. Locale via `app()->getLocale()` (set by global middleware from `?lang`); bilingual via inline `_ne ?: _en` closures.
- **Public gate:** wrap public routes in `module:availability_networks` (→ 404 web / 403 API automatically). Show page also `abort_unless($network->status === 'published', 404)`. Route param `{network:slug}` (getRouteKeyName='slug'); constrain `->where('network','[a-z0-9-]+')` where a raw slug string is used.
- **Aggregation query** (hits `availability_sub_map_idx`): `availability_submissions WHERE network_id=? AND is_published=1 AND is_available=1`, join `district_id → districts.id`, GROUP BY `districts.code`, `pluck('count','code')`. Respect `network->settings['mode']` (`counts` default) and `show_not_available`.
- **Cache:** `TenantCache::remember("availability:{$network->id}:district_counts", 300, fn()=>...)` (bare key — helper auto-prefixes tenant). **Bust** via `TenantCache::forget("availability:{$network->id}:district_counts")` whenever a submission's published state changes (approve, reject, unpublish, delete-scrub).
- **API-tester sync (non-negotiable):** every `/api/v1/*` change → matching `database/seeders/ApiEndpointDescriptionsSeeder.php` entry same commit.
- **Design tokens** (public): `bg-brand-primary`, `text-text`/`text-text-muted`, `border-border`, `bg-surface`, sharp edges, no `dark:`.
- **Commit hygiene:** branch-guarded commits on `feature/availability-networks-p3`, explicit staged paths only.

---

## File Structure
- Create `app/Events/BusinessListingDeleted.php`, `app/Events/NcdaBusinessListingDeleted.php`
- Modify `app/Services/BusinessDirectory/ListingService.php` + `app/Services/NcdaBusinessDirectory/ListingService.php` (`delete()` dispatch) + `app/Actions/Account/AnonymizeUserAction.php` (NCDA gap)
- Create `app/Listeners/ScrubAvailabilityOnBusinessDeleted.php`, `app/Listeners/ScrubAvailabilityOnNcdaBusinessDeleted.php`; extend `app/Support/Availability/UnpublishesAvailabilityForBusiness.php` (add a `deleteAvailabilityFor` method) + `app/Models/AvailabilityAuditLog.php` (`ACTION_SCRUBBED`?)
- Create `app/Services/Availability/AvailabilityMapService.php`; modify `app/Services/Availability/AvailabilitySubmissionService.php` + the unpublish trait to bust the cache
- Create `app/Http/Controllers/Web/PublicAvailabilityController.php` + views `resources/views/public/availability/{show,index}.blade.php` + partial `resources/views/public/availability/_district-map.blade.php`; modify `routes/tenant-web.php`
- Create `resources/js/availability-public.js`; modify `resources/js/app.js` (import)
- Create `app/Http/Controllers/Api/V1/Availability/PublicAvailabilityController.php`; modify `routes/tenant-api.php` + `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Lang: extend `lang/en/availability.php` + `lang/ne/availability.php`

---

## Task 1: Scrub availability when a business is DELETED (Phase 2 prerequisite)

**Files:** Create `app/Events/BusinessListingDeleted.php`, `NcdaBusinessListingDeleted.php`, `app/Listeners/ScrubAvailabilityOnBusinessDeleted.php`, `ScrubAvailabilityOnNcdaBusinessDeleted.php`; Modify `app/Support/Availability/UnpublishesAvailabilityForBusiness.php`, `app/Models/AvailabilityAuditLog.php`, `ListingService.php` (both), `AnonymizeUserAction.php`; Test `tests/Feature/Availability/ScrubOnDeleteTest.php`

**Interfaces:**
- `BusinessListingDeleted` `__construct(public int $listingId)` (carry the id — the row is hard-deleted, so a model would be stale/gone; use the int id). `NcdaBusinessListingDeleted` same.
- Trait method `deleteAvailabilityFor(string $source, int $businessId): void` — in a DB::transaction, for each `AvailabilitySubmission where business_source=? and business_id=?`: write an audit row (`ACTION_UNPUBLISH` or a new `ACTION_SCRUBBED`, `actor_type=system`, `meta=['reason'=>'business_deleted']`) THEN delete the submission. Then `TenantCache::forget("availability:{$sub->network_id}:district_counts")` per affected network.
- Listeners: `ScrubAvailabilityOnBusinessDeleted` (on `BusinessListingDeleted`, source `'business_listings'`), `ScrubAvailabilityOnNcdaBusinessDeleted` (on `NcdaBusinessListingDeleted`, source `'ncda_business_listings'`). Auto-discovered, may `implements ShouldQueue` (but for account-deletion determinism, prefer SYNC — no ShouldQueue — so the scrub completes within the deletion request; note this in the report).

- [ ] **Step 1: failing test** `tests/Feature/Availability/ScrubOnDeleteTest.php`: seed a published network + an `AvailabilitySubmission` (business_source='business_listings', business_id=123, is_published=true). Fire `(new ScrubAvailabilityOnBusinessDeleted)->handle(new BusinessListingDeleted(123))`. Assert the submission is GONE (`assertDatabaseMissing`) + an audit row with reason business_deleted exists; a submission for business_id=456 survives. Also a test that `ListingService::delete($listing)` dispatches `BusinessListingDeleted` with the id (`Event::fake([BusinessListingDeleted::class])`, create active listing, delete, assertDispatched).
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement.** In `ListingService::delete()` (line ~373) capture `$id = $listing->id;` BEFORE `$listing->delete()`, then dispatch `BusinessListingDeleted::dispatch($id)` after the delete inside the txn. Same for NCDA service. Add the trait method + audit constant + listeners. **AnonymizeUserAction NCDA gap:** in `AnonymizeUserAction` (the step that collects `$this->listingIdsToDelete` from `BusinessListing`, ~line 265, and deletes post-commit ~line 286), ALSO collect + delete `NcdaBusinessListing` for the user (mirror the generic path with `app(\App\Services\NcdaBusinessDirectory\ListingService::class)->delete(...)`) so NCDA listings + their availability are scrubbed on account deletion. Keep the change minimal/additive; do NOT alter existing anonymize behavior.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): scrub availability on business delete + close AnonymizeUserAction NCDA gap`.

---

## Task 2: `AvailabilityMapService` (per-district counts + providers + cache) + cache-bust wiring

**Files:** Create `app/Services/Availability/AvailabilityMapService.php`; Modify `app/Services/Availability/AvailabilitySubmissionService.php` (bust cache on approve/reject) + `app/Support/Availability/UnpublishesAvailabilityForBusiness.php` (bust on unpublish); Test `tests/Feature/Availability/AvailabilityMapServiceTest.php`

**Interfaces:**
- `AvailabilityMapService::districtCounts(AvailabilityNetwork $network): array` — returns `['KATHMANDU'=>3, ...]` keyed by `districts.code`, cached 5 min via `TenantCache::remember("availability:{$network->id}:district_counts", 300, ...)`. Query: `DB::table('availability_submissions')->join('districts','availability_submissions.district_id','=','districts.id')->where('network_id',$network->id)->where('is_published',true)->where('is_available',true)->whereNotNull('availability_submissions.district_id')->select('districts.code',DB::raw('COUNT(*) as count'))->groupBy('districts.code')->pluck('count','code')->toArray()` (mirrors `LocationAnalyticsService::memberCountsByDistrict`).
- `districtSummary(AvailabilityNetwork $network): array` — list of `{code, name_en, name_ne, province_id, available_count, total_count}` per district that has ≥1 published submission (for the district-wise list headers). (total counts published regardless of is_available if `settings['show_not_available']`.)
- `providersForDistrict(AvailabilityNetwork $network, string $code): array` — published submissions in that district (join districts on code): `{business_name, is_available, custom_fields, district_name}`, ordered available-first then name. NOT cached (lazy per click) OR cache short.
- `bust(int $networkId): void` — `TenantCache::forget("availability:{$networkId}:district_counts")`.

- [ ] **Step 1: failing test** — seed a network + several published submissions across 2 districts (set district_id to real seeded districts with codes); assert `districtCounts` returns the right `{code:count}` (only is_available=true counted); `providersForDistrict` returns the district's providers; approving a new submission then calling `bust` + `districtCounts` reflects the new count (cache invalidation).
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** the service. Then wire cache-bust: in `AvailabilitySubmissionService::approve()` and `reject()` (after the txn commits) call `app(AvailabilityMapService::class)->bust($submission->network_id)` (approve changes published counts; reject may too if it was previously approved — safe to always bust). In the unpublish trait (`unpublishAvailabilityFor`) call `bust($sub->network_id)` per affected network. (Task 1's delete-scrub already busts.)
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): map aggregation service (district counts/providers) + cache busting`.

---

## Task 3: Public web page — controller + route + choropleth Blade + district list

**Files:** Create `app/Http/Controllers/Web/PublicAvailabilityController.php`, `resources/views/public/availability/show.blade.php`, `resources/views/public/availability/_district-map.blade.php`, `resources/views/public/availability/index.blade.php`; Modify `routes/tenant-web.php`; extend lang; Test `tests/Feature/Availability/PublicAvailabilityPageTest.php`

**Interfaces:**
- Route group `Route::middleware('module:availability_networks')->prefix('availability')->name('public.availability.')->group(...)`: `GET /` → `index` (list published networks) name `index`; `GET /{network:slug}` → `show` name `show`. (Register the district-drill route from Task 4 in the same group, BEFORE `{network:slug}` is not required since the drill path `/{slug}/districts/{code}` has more segments — but keep grouping clean.)
- `PublicAvailabilityController@show(AvailabilityNetwork $network)`: `abort_unless($network->status === 'published', 404);` compute `$counts = app(AvailabilityMapService::class)->districtCounts($network); $districts = ...->districtSummary($network);` render `public.availability.show` with the network, counts, district summary, the SVG paths from `config('nepal-districts')`, and a JSON blob of counts+drillUrl for the JS.
- `index()`: list `AvailabilityNetwork::where('status','published')->get(['slug','title_en','title_ne','description_en','description_ne'])` → `public.availability.index` (cards linking to each `/availability/{slug}`).

- [ ] **Step 1: failing test** `PublicAvailabilityPageTest`: (module-enabled setUp + flushCache + withoutMiddleware tenancy). (a) `GET /availability/{slug}` for a PUBLISHED network → 200, contains the network title + an `<svg`; (b) a DRAFT network → 404; (c) `/availability/{unknown-slug}` → 404; (d) with a published+available submission in Kathmandu, the rendered page's district-counts JSON includes `"KATHMANDU":1` (assertSee the count or the district name in the list); (e) `GET /availability` index lists the published network, omits drafts.
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement.** The `_district-map.blade.php` partial CLONES `resources/views/livewire/admin/dashboard/nepal-district-map.blade.php`'s SVG loop: `@foreach(config('nepal-districts') as $district)` render `<path d="{{ $district['d'] }}" fill="{{ ... }}">` shaded by `$counts[$district['code']] ?? 0` (linear interpolation pale→brand color per the admin map; `$maxCount = max(array_merge([0], $counts))`). viewBox `50 80 750 420`. Give each path `data-district-code="{{ $district['code'] }}"` + a `<title>` tooltip (name + count) so the JS can wire clicks. Put the hover `<style>` INLINE in the body (not @push('head')). `show.blade.php` `@extends('layouts.public')`: hero (title/description), `@include('public.availability._district-map')`, then a district-wise list section (server-rendered from `districtSummary`, each district collapsible; providers loaded lazily by JS — render an empty `<div data-district-panel="{{ $code }}">`). Add a `<script type="application/json" id="availability-data">` blob with `{networkSlug, counts, drillUrlBase}` + `<div data-availability-map data-drill-base="/availability/{{ $network->slug }}/districts/">`. Design tokens; bilingual via `app()->getLocale()`.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): public network page with Nepal district choropleth + list`.

---

## Task 4: District drill-down AJAX + vanilla JS interactivity

**Files:** Modify `app/Http/Controllers/Web/PublicAvailabilityController.php` (add `districts` action) + `routes/tenant-web.php`; Create `resources/js/availability-public.js`; Modify `resources/js/app.js`; Test `tests/Feature/Availability/PublicAvailabilityDrillTest.php`

**Interfaces:**
- Route (same public group): `GET /availability/{network:slug}/districts/{code}` → `districts` name `districts`, `->middleware('throttle:60,1')`, `->where('code','[A-Z_]+')`.
- `districts(AvailabilityNetwork $network, string $code)`: `abort_unless($network->status==='published',404);` return bare `response()->json(['items' => app(AvailabilityMapService::class)->providersForDistrict($network, $code)])` (lean web-AJAX, NOT the ApiResponse envelope — mirror `FormLocationController`).
- `resources/js/availability-public.js`: `export function initAvailabilityPublic()` auto-run on `DOMContentLoaded`, guarded on `document.querySelector('[data-availability-map]')`. Wires: SVG district hover (tooltip from `<title>`), district `click` → `fetch(drillBase + code, {headers:{Accept:'application/json'}})` → render providers into `[data-district-panel="CODE"]` (available-first, badges). Reads the `#availability-data` JSON blob for config. `resources/js/app.js`: add `import './availability-public';`.

- [ ] **Step 1: failing test** `PublicAvailabilityDrillTest`: `GET /availability/{slug}/districts/KATHMANDU` for a published network with a Kathmandu provider → 200 JSON `items[0].business_name` present + `is_available`; draft network → 404; unknown code → 200 empty items. (JS is verified by browser-smoke at the phase gate, not unit-tested — note this.)
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** the controller action + route + `availability-public.js` (mirror `forms-public.js` structure: `fetchItems`, data-attr URLs, DOMContentLoaded init, no-op when hook absent) + the app.js import.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): public district drill-down endpoint + vanilla-JS map interactivity`.

---

## Task 5: Public read API + tester sync

**Files:** Create `app/Http/Controllers/Api/V1/Availability/PublicAvailabilityController.php`; Modify `routes/tenant-api.php`, `database/seeders/ApiEndpointDescriptionsSeeder.php`; Test `tests/Feature/Api/V1/Availability/PublicAvailabilityApiTest.php`

**Interfaces:**
- Routes in the PUBLIC (non-sanctum) v1 group (near `api/v1/remittance`, ~`tenant-api.php:256`), each `->middleware('module:availability_networks')`:
  - `GET api/v1/availability/{network:slug}` → `show` name `api.v1.availability.show` — envelope `data: { network:{slug,title,description}, districts:[{code,name,available_count,total_count}], counts:{code:count} }`.
  - `GET api/v1/availability/{network:slug}/districts/{code}` → `districts` name `api.v1.availability.districts` — `data: { items:[{business_name, is_available, custom_fields, district_name}] }`.
- Controller: `ApiResponse::success([...])`, `?lang` via `$request->query('lang', app()->getLocale())`, `abort_unless($network->status==='published', 404)` (404 for a draft even though module-gated). Reuse `AvailabilityMapService`.
- `ApiEndpointDescriptionsSeeder`: add 2 entries (mirror the `api/v1/remittance` block shape).

- [ ] **Step 1: failing test** `PublicAvailabilityApiTest` (module-enable + flushCache + skip tenancy mw in setUp; NO auth): (a) `GET api/v1/availability/{slug}` published → 200 envelope `data.network.slug` + `data.counts` includes the seeded district; (b) draft → 404; (c) `GET .../districts/{code}` → 200 `data.items[0].business_name`; (d) module-disabled path → 403 (drop the AppSetting enable in one test).
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** controller + routes + seeder entries.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): public read API (network map + district providers) + api-tester sync`.

---

## Final verification
- [ ] `php artisan test --configuration=phpunit.availability.xml tests/Feature/Availability tests/Feature/Api/V1/Availability` + the touched account/business-directory tests (`tests/Unit/Actions/DeactivatePublicDataActionTest.php`, any AnonymizeUserAction test) — all green.
- [ ] **Browser-smoke** the public page at the phase gate (Playwright/Chrome MCP or on real NCDA after deploy): map renders, hover tooltip, district click loads providers, draft 404.
- [ ] Adversarial whole-branch review (opus).

## Self-Review vs spec
- §5 public map (server-rendered SVG choropleth) → Tasks 2,3. ✓
- §8 district-wise list + lazy drill → Tasks 3,4. ✓
- §10 public API → Task 5. ✓
- §12 unpublish/scrub edge (business deleted) → Task 1 (the Phase-3 prerequisite). ✓
- Cache freshness on moderation → Task 2 bust wiring. ✓
- Placeholder scan: none. Type consistency: `AvailabilityMapService::{districtCounts,districtSummary,providersForDistrict,bust}` stable across Tasks 2-5; delete events/listeners (Task 1) mirror Phase 2 unlist names.
- **Deferred to later phases:** mobile public view (P4), reports/export (P5), per-network menu-builder picker entries (optional; direct URLs used now). The other Phase 2 deferred minors (submit→admin audience, owner modal file/location inputs) are NOT Phase 3 scope.
