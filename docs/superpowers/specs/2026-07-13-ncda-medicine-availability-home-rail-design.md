# Medicine Availability rail on the NCDA home screen

**Date:** 2026-07-13
**Status:** Approved (owner), pending implementation
**Repos:** `web` (fewaoms_web_saas) + `ncda` (fewaoms_saas_clients_ncda)
**Branches:** `feature/availability-home-api` (web) · `feature/availability-home-rail` (ncda)
**Related:** [2026-07-05-availability-networks-design.md](2026-07-05-availability-networks-design.md) — the original module design

---

## 1. Goal

Add a **Medicine Availability** section to the NCDA mobile home screen, between Shortcuts and
Latest Updates, showing the published availability networks and their district coverage, so a
user can reach the medicine locator from the home screen.

## 2. Why this is smaller than it sounds

The consumer-facing locator **already exists and ships in the app today**:
`AvailabilityNetworkPage` is registered at `/availability/:slug` (`lib/app/router/app_router.dart:410-416`),
is explicitly guest-allowed in the redirect guard (`:133-134`, `:144`), and renders the
district list + provider drill-down.

**Nothing in the app pushes it.** A grep of `lib/` for `AvailabilityNetworkPage`, `'/availability`,
and `availability-network` returns only its own definition, the route registration, and the guest
allow-list. The only availability entry point in the whole app is `AvailabilityYouTile`
(`lib/features/you/view/you_page.dart:549`), which leads to the **owner** submit screen, not the
locator.

So this task is **the missing front door to a feature that already shipped** — not a new feature.

## 3. Domain shape (read this before designing anything)

`availability_networks` has **zero coupling to the `medicines` catalog**. There is no `medicine_id`,
no join, no reference to `Medicine` anywhere under `app/Services/Availability/` or the models.

The real semantics:

> A **network** is a duplicatable campaign about **one item**, where the item exists only as the
> network's **title string** (the seeded demo is `"Rabies Vaccine Availability Network"`).
> Approved businesses (pharmacies, from the NCDA business directory) each get **one submission row
> per network** answering a single boolean — `is_available`, "do you have it in stock?" — plus
> admin-defined custom fields (the seeder ships `batch_no` + `stock_note`). Submissions land in a
> `pending` slot, an admin moderates them, and only then are they `is_published`. The public
> surface is an **aggregate**: per-district counts of published+available submissions, rendered as
> a Nepal choropleth, with a drill-down list of providers when a district is tapped.

The unit is **network → district → provider**. Two medicines = two networks, created by hand in
admin. There is no "search a medicine, see who stocks it" — that is a different feature.

**Consequence:** the backend can answer *"where is Rabies Vaccine stocked?"* but **cannot** answer
*"what is stocked near me?"* — there is no cross-network aggregate, and the submissions index is
`(network_id, is_published, is_available, district_id)`, shaped for the first question only. A
"near me" section was considered and **rejected for this iteration** as a materially larger
backend change.

## 4. What "dynamically rendered" means here (decided)

**Data-dynamic**, not SDUI.

The repo *does* contain a real server-driven-UI system (`resources/sdui/manifest.json` widget
catalog, `app/Services/Sdui/SduiComposer.php`, superadmin `LayoutBuilder`, and
`GET /api/v1/app/screen/{screen}`). **The NCDA app does not use it for sections.**
`lib/features/home/view/home_page.dart` is a hardcoded `ListView` + `Column`; it calls
`GET /api/v1/app/home` only for viewer + navigation flags and renders none of the composed
`sections[]`.

Making the section SDUI-driven would therefore require retrofitting NCDA's entire home screen onto
the SDUI renderer — a separate project with broad regression risk. **Out of scope.**

This spec builds a hand-written Flutter section whose **content** comes from a new public API. The
layout is compiled into the app; the data, and whether the section appears at all, come from the
backend.

## 5. Backend leg (repo: `web`)

### 5.1 The gap

There are exactly **four** availability API routes today (`routes/tenant-api.php:320-326`, `:579-583`):

| Method | Path | Auth |
|---|---|---|
| GET | `/api/v1/availability/{network:slug}` | public |
| GET | `/api/v1/availability/{network:slug}/districts/{code}` | public |
| GET | `/api/v1/me/availability` | sanctum, business-owner only |
| POST | `/api/v1/me/availability/{network:slug}` | sanctum, business-owner only |

**There is no index.** The app cannot ask "what networks exist?" — it can only fetch a network it
already knows the slug of. The web has the index controller
(`app/Http/Controllers/Web/PublicAvailabilityController.php:24-34`, routed at
`routes/tenant-web.php:524`); the API leg was never built.

`GET /api/v1/me/availability` is **not** a usable substitute: it filters to networks where the
caller owns an *approved business listing* (`MyAvailabilityController.php:77-80`), so an ordinary
member gets `{"items": []}`.

### 5.2 The new endpoint

```
GET /api/v1/availability
```

- **Auth:** none (public), consistent with the two existing public routes.
- **Middleware:** `module:availability_networks` (returns 403 JSON on non-NCDA tenants).
- **Returns:** published networks only. `status !== 'published'` networks are simply absent —
  this is what makes the client-side self-hide work with no extra flag.
- **Ordering:** `orderBy('title_en')`, matching every other query in the module
  (`Web/PublicAvailabilityController.php:28`, `MyAvailabilityController.php:43`). No `is_featured`
  column is added; none exists and none is needed.
- **Pagination:** none. Networks are a handful; the response is a complete array. This matches the
  other three availability routes, none of which paginate. It intentionally departs from the
  cursor convention, which would be ceremony here.

**Response** (standard `ApiResponse::success` envelope, `data.items` per the list convention):

```json
{
  "data": {
    "items": [
      {
        "slug": "rabies-vaccine-availability-network",
        "title": "Rabies Vaccine Availability Network",
        "description": "…",
        "banner_url": "https://ncda.fewaoms.com/tenancy/assets/availability-banners/…jpg",
        "districts_covered": 34,
        "districts_total": 77,
        "providers_available": 61
      }
    ]
  },
  "meta": {},
  "error": null
}
```

> **Envelope correction.** `App\Support\Api\ApiResponse::success()` emits **`{data, meta, error}`** —
> singular `error`, and there is **no `success` key**. The `{success: false, errors: [...]}` shape
> appears only in the module-gate 403 body (`CheckModuleEnabled.php:33-38`). The `{success, data,
> meta, errors}` shape documented in CLAUDE.md is **stale**; do not write the Flutter model against
> it.

- `?lang=en|ne` selects the localized `title` / `description`, exactly as the existing `show`
  endpoint does (`Api/V1/Availability/PublicAvailabilityController.php:61-64`).
- `banner_url` may be `null` (no banner uploaded). The client must handle that.

### 5.3 No new SQL, no migration

Every number is already computed by `app/Services/Availability/AvailabilityMapService.php`:

- `districts_covered` / `districts_total` ← `coverageStats()` (`:135-180`), which returns
  `{total_districts, covered_districts, coverage_pct, gap_districts[]}` and already filters
  `districts.is_active`.
- `providers_available` ← sum of `districtCounts()` values (`:35`).

Both are already cached for 5 minutes via `TenantCache` and busted by `bust()` (`:229`). They are
currently called **only** from the admin Livewire reports page; this endpoint gives them a public
route. **No schema change.**

### 5.4 `banner_url` — the one genuinely new serialization

`availability_networks.banner_file_id` is uploaded via admin
(`AvailabilityNetworkForm.php:245-250`, media collection `availability-banners`) but is
**serialized into no API response today** — the existing `show` endpoint omits it
(`Api/V1/Availability/PublicAvailabilityController.php:34-40`). The index must expose it, or the
rail has no image to render.

**There is no file-URL helper, service, or trait in this codebase** — do not invent one. The
established idiom is `Storage::disk($file->disk)->url($file->path)`, wrapped as `File::url()`
(`app/Models/File.php`). The closest sibling endpoint — `Api/V1/Remittance/RemittanceController.php:39-59`,
also public + module-gated — serializes `logo_url` exactly this way.

**This is domain-switch-safe, and the `theme_logo_absolute_url_stale` warning does not apply.**
`TenancyServiceProvider.php:93-108` already sets `filesystems.disks.public.url` to
`CanonicalHost::baseUrlFor(...) . '/tenancy/assets'` on every tenant bootstrap, so `Storage::url()`
resolves against the canonical host **per request** and is never persisted. The landmine is
*hand-building or storing* a host-absolute URL (via `url()`, `asset()`, or
`$request->getSchemeAndHttpHost()`) — **do none of those**, and do not call `CanonicalHost::hostFor()`
yourself.

`AvailabilityNetwork` has `banner_file_id` in `$fillable`/`$casts` but **no `banner()` relation**.
Add one, mirroring `Form::banner()` (`app/Models/Form.php:100-104`) verbatim, and eager-load it with
`->with('banner')` in the index — otherwise the index N+1s one `File::find()` per network.

### 5.5 Mandatory sync

`database/seeders/ApiEndpointDescriptionsSeeder.php` must gain the `GET api/v1/availability` entry
**in the same commit** (project rule; existing availability entries are at `:1370-1398`). Then:

```
php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

### 5.6 Tests

- Published network appears; `draft` and `closed` networks do not.
- Coverage numbers match `AvailabilityMapService` for a seeded fixture.
- `?lang=ne` returns the Nepali title.
- Network with no banner returns `banner_url: null`.
- Non-NCDA tenant gets 403 (module gate).
- Zero published networks returns `{"items": []}` — **not** a 404.

## 6. Mobile leg (repo: `ncda`)

### 6.1 Files

All under `lib/features/availability_networks/` unless noted.

| Layer | File | Note |
|---|---|---|
| Model | `models/availability_network_summary.dart` | new — the §5.2 JSON |
| Repository | `data/availability_repository.dart` | add `fetchPublicNetworks()` to the abstract class |
| Repository | `data/http_availability_repository.dart` | implement against `GET /api/v1/availability` |
| Repository | `data/in_memory_availability_repository.dart` | implement the fake (used by dev/tests) |
| Cubit | `bloc/availability_rail_cubit.dart` + `_state.dart` | states: `loading / failure / empty / ready` |
| Widget | `../home/widgets/home_availability_section.dart` | new home section |

No new DI: `HttpAvailabilityRepository` is already constructed in `lib/main_production.dart:196`
and provided app-wide as `RepositoryProvider<AvailabilityRepository>.value`
(`lib/app/view/app.dart:297-299`).

### 6.2 The widget

**Clone the structure of `HomeBoardMembersSection`**
(`lib/features/home/widgets/home_board_members_section.dart`). It is the only home section with the
complete pattern, and the new section sits directly beside it:

- header row: title + subtitle (`theme.textTheme.headlineSmall`, w600/w700 — the Board /
  Latest-Updates variant, **not** the Shortcuts variant, which is inconsistent with its neighbours)
- fixed-height rail: `SizedBox(height: …, child: …)` wrapping a horizontal `ListView.separated`
- a **state switch** with a `ValueKey` per state — `homeAvailabilityLoading` / `…Error` /
  `…Empty` / `…Ready` — mirroring the board section's keys, which its widget tests key off
- `initial` → `SizedBox.shrink()`

**There is no shared section-header/rail widget in the codebase** (grep for `SectionHeader`,
`HorizontalCardList`, `SectionTitle` → zero hits; `lib/core/widgets/` holds only `fewa_empty_state`,
`fewa_hero`, `fewa_pill`, `fewa_segmented_tabs`, `keyboard_dismiss`). Extracting one is a real
improvement but is **explicitly out of scope** — it would touch sections this task has no business
touching.

**Card:** banner (3:2) on top, item title, then the two stat lines
(`"34 of 77 districts"` / `"61 pharmacies"`).

`banner_url == null` → the banner **area keeps its 3:2 box** and is filled with a tinted
placeholder (`AppColors.primary.withOpacity(0.12)` background, centred `medication` glyph in
`AppColors.primary`), reusing the tinted-glyph idiom the home cards already use for leading icons.
The card's height must not change between the image and no-image case, or the rail will jitter. A
missing or failed image must never break the card — set an `errorBuilder` on the network image that
falls back to the same placeholder.

**Tap** → `context.push('/availability/$slug')` → the existing `AvailabilityNetworkPage`.

**Theming:** tokens from `lib/core/theme/app_colors.dart` (`fewaBorder`, `fewaSurface`, `fewaInk`,
`fewaInk2`, `primary`). Card radius 14–16, `Material` + `InkWell` + `Border.all`. Do **not** add
horizontal page padding — the section inherits `LayoutInsets.pageHorizontal` from the home content
column (`home_page.dart:148`, `:212`).

**i18n:** all strings via `context.l10n`, ARB pairs in `lib/l10n/arb/app_en.arb` + `app_ne.arb`.
Note the second, **dynamic** i18n layer (`lib/i18n/gen/dynamic_app_localizations.g.dart`) that had
to be regenerated when the availability keys were added (commit `9734630`) — new keys need that
regen too.

### 6.3 Placement

`lib/features/home/view/home_page.dart:228` — immediately above `HomeLatestUpdatesSection`, plus a
trailing `const _SectionGap()`.

"Below Shortcuts and above Latest Updates" is ambiguous because three auth-only cards sit in that
gap (`_HomeInvoiceSection` :224, `_HomeApplyMembershipCard` :226, `_HomeMemberOverview` :227). For
**guests** the two candidate slots are identical — all three collapse to `SizedBox.shrink()`. For
**members**, inserting at :228 preserves the payable-invoice / renewal cards' priority. Hence :228.

Follow the `HomeShortcutsSection` convention: the section emits **no** trailing padding of its own;
`home_page.dart` adds the `_SectionGap()`.

### 6.4 Gating

```dart
context.watch<ThemeCubit>().state.config?.modules.availabilityNetworks ?? false
```

The flag is **already parsed** — `ModuleFlags.fromJson` reads `json['availability_networks']`
(`lib/core/meta/models/meta_config.dart:200`). Nothing to add.

Two non-negotiables, both already documented in the codebase
(`availability_you_tile.dart:20-31`, `home_shortcuts_section.dart:26-38`):

- **`watch`, not `read`.** `ThemeCubit.load()` is fire-and-forget at boot, so `config` is absent at
  first build; a non-reactive `read` froze this flag at `false` for an entire session.
- **`try/catch → false`** around the lookup, for isolated widget/golden tests with no `ThemeCubit`
  in scope.

`only_tenants: ['ncda']` (`config/modules.php:555`) is a **server-side** concept; the app never
sees it, only the resolved boolean from `GET /api/v1/meta/config`.

### 6.5 Staleness — the trap

Home is index 0 of an `IndexedStack` (`lib/app/view/home_shell_page.dart:223-252`), and
`_HomeDashboardState` uses `AutomaticKeepAliveClientMixin` with `wantKeepAlive => true`
(`home_page.dart:90-91`, `:108`). **The home tab never rebuilds or refetches on tab re-entry, and
there is no on-resume refetch.**

The new cubit **must** be registered in both places or it silently goes stale:

1. the pull-to-refresh `Future.wait` fan-out — `home_page.dart:159-172`
2. the locale-change `BlocListener` — `home_page.dart:68-76`

It is provided in the `MultiBlocProvider` at `home_page.dart:48-63` with `..load(locale: locale)`,
alongside `HomeLatestUpdatesCubit` / `BoardCubit` / `TickerCubit`.

### 6.6 Tests

Widget tests for all four states (the `ValueKey` convention makes this mechanical), plus a cubit
test per state transition. `flutter analyze` must be clean before push.

## 7. Empty state (decided)

**Self-hide.** No published network → `SizedBox.shrink()`, and home looks exactly as it does today.

This is not a theoretical case. `app/Services/Availability/AvailabilitySeeder.php:26-34` creates the
one demo network with `'status' => 'draft'`, and its docblock (`:11`) states it seeds **no demo
submissions** ("those need real approved businesses"). Nothing in `database/` or `app/` seeds a
`published` network. So there are **two stacked empty-gates**:

1. **Network gate** — the seeded network is `draft`; the public API 404s on it
   (`PublicAvailabilityController.php:28`). An admin must publish it.
2. **Data gate** — even once published, `counts` is `{}` and `districts` is `[]` until real
   pharmacies submit **and** an admin approves them (`is_published` is set only by moderation).

Self-hiding decouples the app release from content readiness entirely: ship whenever, and the
section appears by itself the moment content lands — **no app release required**. It also matches
what `HomeLatestUpdatesSection` already does (`home_latest_updates_section.dart:30`).

## 8. Verification

Green tests are **not** the gate. The gate is the populated path on a real device:

1. Seed a **published** network with ≥1 **approved** submission in the local tenant DB, so the rail
   renders with real numbers rather than only proving the empty case.
2. Run the app on the already-booted emulator via `code_4` (reuse the running AVD; never spawn a
   second).
3. Confirm: rail renders → tap a card → lands on `AvailabilityNetworkPage` → district list →
   drill-down. This is the first time that page has ever been reachable from the UI.
4. Confirm the section is **absent** when no network is published, and absent when the module flag
   is off.

An adversarial review agent must pass on both diffs before merge.

## 9. Sequencing (hard constraint)

**The web endpoint must be merged and deployed to production before the ncda branch is testable** —
the app has nothing to call until `GET /api/v1/availability` is live.

```
web PR  →  review  →  merge  →  DEPLOY (owner approval)  →  ncda PR  →  review  →  merge to main
```

Two repos, two branches, two worktrees, **sequenced, not parallel**. Deploys require explicit
per-deploy owner approval, every time.

## 10. Explicitly out of scope

- **"Near me" / cross-network district query** — more useful, materially larger backend. Revisit.
- **SDUI integration** — would require retrofitting all of NCDA's home onto the SDUI renderer.
- **Extracting a shared section-header/rail widget** — a real gap, but unrelated refactoring.
- **`is_featured` / manual network ordering** — no column exists; alphabetical is fine at this scale.
- **"View all" link** — the rail already shows every published network (realistically one to three),
  and there is no networks-index screen to link to. Add one only if the network count grows.
- **Any coupling to the `medicines` catalog** — the modules are unrelated by design (§3).
