# Sub-Orgs SP1 · Phase B — Fan-Out to Remaining CMS Content Models — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax. This plan continues numbering from Phase A (which ended at Task 13) — Phase B starts at **Task 14**.

**Goal:** Bring the remaining public CMS content models under the same `ContentSharingGate`/`SubOrgScope`/`BelongsToSubOrg`/`SharesContent` machinery proven in Phase A for News/Notices, fix a **pre-existing cache-bleed bug** the survey found in four public read services, and extend `HomeFeedService`/`SduiComposer` so every newly-scoped section respects the active suborg.

**Repo:** `fewaoms_web_saas` (`web/`), branch `feature/suborgs-sp1` (continue on the same branch/worktree used for Phase A, or a fresh `feature/suborgs-sp1-phaseB` off it — orchestrator's call).

**Status:** Phase A (gate core + News/Notices) SHIPPED. This document is the **planning output only** — no code has been written for Phase B yet. Written by a read-only planning pass over the current `main` (as of 2026-07-06, commit `b009e121`).

---

## 1. Survey — candidate content models

Every tenant-DB content model was checked for: public reads, admin CRUD, an author/owner concept, and whether `config/suborgs.php`'s `sharing_defaults` already anticipates it (11 of 13 seeded keys are **not yet wired** to any model — Phase A only wired `news`/`notices`).

### 1.1 Recommended for Phase B (fits the pattern cleanly)

| # | Module key (config) | Model(s) | Table | Public reads | Admin CRUD | Author field | Verdict |
|---|---|---|---|---|---|---|---|
| 1 | `events` | `Event` (+`EventCategory` shared taxonomy, `EventAttachment` child) | `events` | `EventBoard` service, `/api/v1/events*`, HomeFeed `upcoming_events` | `app/Livewire/Admin/Cms/Event{Form,Table,Page,Calendar}.php` | `author_id` | **Priority 1** — same shape as News almost exactly; highest visibility (home feed hero section) |
| 2 | `press_releases` | `PressRelease` (+`PressReleaseCategory` shared taxonomy, `PressReleaseAttachment` child) | `press_releases` | `PressRoom` service, `/api/v1/press-releases*`, HomeFeed | `app/Livewire/Admin/Cms/PressRelease{Form,Table,Page,CategoryForm,CategoryTable}.php` | `author_id` | **Priority 2** — near-identical to News (same fillable shape: title/summary/body/hero_media/publish_status/author_id) |
| 3 | `activities` | `Activity` (+`ActivityCategory` shared taxonomy, `ActivityPhoto` child via `activity_id`) | `activities` | `PublicActivitiesController` (queries `Activity::` directly, no dedicated service class) | `app/Livewire/Admin/Activities/{ActivitiesPage,ActivityForm,CategoriesPage}.php` | `created_by` | **Priority 3** |
| 4 | `media_gallery` | `MediaAlbum` (top-level, scope here) + `MediaItem` (scopes **through** `media_album_id`, no own `sub_org_id`) | `media_albums`, `media_items` | `MediaGallery` service, `/api/v1/media/albums*` | `app/Livewire/Admin/Media/{AlbumForm,AlbumTable}.php` | `created_by` | **Priority 4** |
| 5 | `downloads` | `Download` | `downloads` | `DownloadCenter` service, `/api/v1/downloads*` | `app/Livewire/Admin/Downloads/{DownloadForm,DownloadsPage,DownloadTable}.php` | `created_by` | **Priority 5** |
| 6 | `app_slider` | `Banner` (⚠️ see gotcha below — the admin UI is literally named "App Slider" (`AppSliderForm`/`AppSliderTable`) even though the model class is `Banner`) | `banners` | rendered via `BannerSlot`/`BannerSlotAssignment` placement, `/api/v1/banners*` | `app/Livewire/Admin/Cms/AppSlider{Form,Table}.php` | `created_by` | **Priority 6** |
| 7 | `announcement_banner` | `AnnouncementBanner` | `announcement_banners` | `/api/v1/announcements*` (`ApiV1\Announcements\AnnouncementController`) | `app/Livewire/Admin/Announcements/AnnouncementBannerManager.php` | `created_by` | **Priority 6** (bundle with #6 — same task group, smaller model) |
| 8 | `ad_banner` | `AdBanner` | `ad_banners` | `/api/v1/ad-banners*` (`ApiV1\AdBanner\AdBannerController`) | `app/Livewire/Admin/AdBanner/AdBannerManagerPage.php` | `created_by` | **Priority 6** (bundle with #6/#7) |

**Key naming gotcha (verify before coding):** the config's three "banner" keys map to **three distinct model classes**, not one — `ad_banner`→`AdBanner`, `announcement_banner`→`AnnouncementBanner`, `app_slider`→`Banner`. This is non-obvious from the names alone (the model called `Banner` is the one behind the "App Slider" admin screen; `BannerSlot`/`BannerSlotAssignment` are placement/weighting join tables, not a fourth content model — they inherit visibility from the `Banner` they point to and need no `sub_org_id` of their own).

### 1.2 Flagged: doesn't fit the pattern / recommend excluding or deferring

| Model | Why it doesn't fit / should wait |
|---|---|
| `TenantCustomPage` | **Spec inaccuracy to correct.** Lives on the **`central` connection** (superadmin-authored, keyed by `tenant_id`+`slug`, mirrors `TenantLegalDocument`) — it is NOT a tenant-DB model. `BelongsToSubOrg`/`SubOrgScope` assume a tenant-DB model with a tenant-local `sub_orgs` table; retrofitting central-DB scoping is a different (and much larger) mechanism. Exclude from Phase B; if ever wanted, it needs its own design, not a `BelongsToSubOrg` reuse. |
| `HomePage` / home section overlays | Spec's own §12 open question #4 already answers this: **inherit master in SP1, per-suborg overlay later.** Confirmed still correct — do not scope in Phase B. |
| `BoardMember`, `FoundingMember` | Config pre-seeds sharing defaults for both, but **project memory** (`reference_member_types_vs_legacy_board.md`) records these tables as **frozen/legacy** — admin now manages org structure via `MemberType`/`member_types`, and no dedicated admin CRUD Livewire component for `BoardMember`/`FoundingMember` exists today (confirmed: 0 hits beyond `IdCardGenerator`/`GuestAccessSettings` reads). They ARE still rendered publicly (HomeFeed `board_members` section, `/api/v1/board/members`), so a model-level `BelongsToSubOrg` scope would technically work, but **there is no live authoring surface to attach the per-item share-scope control to** — Task 11's pattern needs a form to bind to. Recommend **deferring**: either resurrect board-member admin CRUD first (separate effort) or ship these two as **read-scope-only** (skip the share-scope form control, master-only `sub_org_id` reassignment via tinker/seed) if the business genuinely wants a suborg's board roster to differ today. Flag to the user before deciding. |
| `EmergencyContact` | Config does **not even list it** among the spec's originally-named modules, and the survey found **zero public read sites** — it's small admin-only reference data (a phone-number list), not public CMS content. Exclude from Phase B entirely; drop its stray `sharing_defaults` entry or leave it unused (harmless either way since nothing reads `SubOrgSharingPolicy::mode('emergency_contacts', …)` yet). |
| `PriceCategory`/`PriceItem`(`Tier`), `Service`/`ServiceCategory`, `RemittancePage`/`RemittanceEntry`, `Professional` | None carry an `author_id`/`created_by` concept; all are **org-wide catalogs** (price sheet, service list, remittance providers, professionals directory) that a suborg would almost always want to **inherit wholesale from the master**, not fork/author independently. Forcing them through a per-item `share_scope` authoring model doesn't match how these are actually maintained (a handful of admins edit one shared catalog). If a real need emerges (e.g. a suborg wants its own local price sheet), that's a distinct feature decision, not a mechanical Phase-B application of the template — flag to the user rather than silently scoping. |
| `AvailabilityNetwork` (Medicine Availability Locator) | Just shipped (Phases 0-1, 2026-07-06) and still **admin-only**; public map/moderation/mobile phases (2-6) are still pending per its own project track. Too early to layer suborg-scoping onto a feature still mid-rollout — revisit after its own phases land. |

---

## 2. Recommended Phase B scope & priority order

**In scope, in this order:** Events → Press Releases → Activities → Media Gallery → Downloads → Banners (3 models) → HomeFeed/SDUI fan-out → zero-impact regression extension.

**Rationale for the order:** Events and Press Releases are near-identical in shape to News (already-proven template, lowest risk, highest visibility since they're on the home feed hero). Activities/Media/Downloads are progressively more novel (child-scopes-through-parent for MediaItem; no dedicated `PublicSite` service class for Activities). Banners come last because of the 3-models-behind-confusing-names wrinkle and because banners are a lower-stakes "decoration" surface. HomeFeed/SDUI fan-out and the zero-impact regression close out the phase once every model is scoped, mirroring Phase A's Task 13.

**Explicitly out of scope for Phase B** (see §1.2): `TenantCustomPage`, `HomePage` overlays, `BoardMember`/`FoundingMember` (pending an authoring-surface decision), `EmergencyContact`, catalog-type models (Price/Service/Remittance/Professional), `AvailabilityNetwork`.

---

## 3. The reusable template (recap from Phase A — apply verbatim per model)

Per Phase A's `News`/`Notice` (`app/Models/News.php`, `app/Support/SubOrgs/{BelongsToSubOrg,SharesContent,SubOrgScope,ContentSharingGate}.php`, migrations `2026_07_05_00000{2,3}_add_sub_org_scoping_to_{news,notices}_table.php`):

1. **Migration** (tenant): additive, nullable, un-backfilled —
   ```php
   $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
   $table->string('share_scope')->default('master_all')->after('sub_org_id');
   $table->json('share_targets')->nullable()->after('share_scope');
   ```
   No FK (matches the no-FK precedent). `share_scope` defaults to `'master_all'` at the column level so legacy rows read as master-broadcast with zero impact.
2. **Model:** `use BelongsToSubOrg, SharesContent;` + `protected string $subOrgModule = '<config-key>';` + add `sub_org_id`, `share_scope`, `share_targets` to `$fillable`.
3. **Reads:** verify the model's public/API read path (service class or controller) queries via the Eloquent model — **no `withoutGlobalScopes()`**, no raw `DB::table()` bypass. The global scope (`SubOrgScope` → `ContentSharingGate`) does all the filtering automatically once attached.
4. **Cache keys:** every `TenantCache::remember()` call site in that model's read service **must** fold in `current_sub_org()?->id` (mirror `Newsroom::cacheKey()`/`NoticeBoard::cacheKey()`'s `$parts['sub_org'] = current_sub_org()?->id;` pattern) — **this is the step most likely to be silently skipped**, see §4's cross-cutting finding below.
5. **Admin form:** add the `<x-admin.suborg-share-scope>` Blade component (already generic/reusable, built in Phase A Task 11) bound to the form's `shareScope`/`shareTargets` public properties, gated the same way `NewsForm`/`NoticeForm` gate it (`$suborgsEnabled`, `#[Locked] isMasterAdmin`, `shareScopeOptions()` narrowed by `SubOrgSharingPolicy::mode()`).
6. **Tests per model:** own+master visibility, a **leak test** (suborg A cannot read suborg B's rows), a no-op test (no active suborg ⇒ identical to pre-Phase-B output), and a cache-bleed regression test mirroring `PublicContentScopingTest`'s frozen-clock collision setup.
7. **Zero-impact:** with the suborgs module off / no active suborg, every one of the above is provably a no-op (this is `SubOrgScope`'s existing, already-generic guarantee — nothing model-specific to add here beyond the regression test assertion).

---

## 4. Cross-cutting finding: pre-existing cache-bleed bug (fix as part of scoping, not optional)

The survey read `EventBoard`, `PressRoom`, `MediaGallery`, and `DownloadCenter` (the four `PublicSite` services Phase B touches) and found **none** of their `cacheKey()`/`MediaCache::key()` calls include the suborg dimension — this is the **exact same bug** Phase A's Task 8 found and fixed in `Newsroom`/`NoticeBoard` (whose `cacheKey()` now does `$parts['sub_org'] = current_sub_org()?->id;`). Concretely:

- `EventBoard::cacheKey()` / `PressRoom::cacheKey()` (both `app/Services/PublicSite/*.php`) build keys from `md5(json_encode($parts))` with no suborg part.
- `MediaGallery` uses `MediaCache::key()` (`app/Support/Media/MediaCache.php`), whose `key()` method (`sprintf('%s_v%d_%s', $prefix, self::version(), md5(json_encode($parts)))`) also has no suborg dimension.
- `DownloadCenter::cacheKey()` — same shape as EventBoard/PressRoom.

**Without fixing this, scoping `Event`/`PressRelease`/`MediaAlbum`/`Download` via `BelongsToSubOrg` alone is insufficient** — a suborg viewer can still be served the master's (or a sibling's) cached list for up to 5 minutes (`now()->addMinutes(5)` TTL used throughout), exactly the leak Phase A's `PublicContentScopingTest`/`HomeFeedSubOrgCacheTest` were written to catch. Each model's task below includes fixing its owning service's `cacheKey()` as an explicit step (mirroring Task 8), with a regression test mirroring `PublicContentScopingTest`'s frozen-clock collision technique (seed master+UAE+Japan content under a frozen clock so the "version" part of the key collides by construction, isolating the suborg dimension as the only thing that can prevent a leak).

**`HomeFeedService::versionHash()`** (already suborg-dimensioned generically in Phase A Task 9 — it hashes `current_sub_org()?->id` alongside raw `max(updated_at)` over `events`, `press_releases`, `board_members`, etc.) needs **no further change** for the cache-key mechanism itself; it already covers any table added to its `$parts` array. It currently does NOT include `media_albums`, `downloads`, or `banners` in its `versionHash()` `$parts` list — add them so an edit to a banner/album/download busts the home-feed cache (currently it would take up to 5 min to reflect, same staleness window as today, not a suborg-leak issue, but worth closing while touching this method).

---

## 5. TDD task plan

### Task 14: Scope `Event` (+ `EventAttachment` via parent) — the Phase B proof

**Files:**
- Create: `database/migrations/tenant/2026_07_0X_000001_add_sub_org_scoping_to_events_table.php`
- Modify: `app/Models/Event.php` (add traits + `$subOrgModule = 'events'` + fillable)
- Modify: `app/Services/PublicSite/EventBoard.php` (fix `cacheKey()` to fold in `current_sub_org()?->id`, mirroring `Newsroom::cacheKey()`)
- Modify: `app/Livewire/Admin/Cms/EventForm.php` (+ view) — add the `<x-admin.suborg-share-scope>` control, mirroring `NewsForm`
- Test: `tests/Feature/SubOrgs/EventSubOrgScopingTest.php`, extend `tests/Feature/SubOrgs/PublicContentScopingTest.php`-style coverage for `EventBoard` (or a new `EventBoardSubOrgCacheTest.php`), `tests/Feature/SubOrgs/ContentShareScopeFormTest.php` (extend for Event)

**Interfaces:** identical shape to `News`/`NewsSubOrgScopingTest` (Task 6) — `Event::all()` no-op with no active suborg; UAE viewer sees master+UAE, not Japan; leak test. `EventAttachment` gets **no own `sub_org_id`** — it scopes through `event_id`'s parent (an attachment is only reachable by loading its owning `Event`, which is already gated); add one test asserting a suborg cannot load another suborg's event's attachments via the API detail endpoint.

- [ ] **Step 1:** Write the failing test (own+master, leak, no-op) mirroring `NewsSubOrgScopingTest`.
- [ ] **Step 2:** Run → fail.
- [ ] **Step 3:** Migration (verbatim shape from §3), add traits + fillable to `Event`.
- [ ] **Step 4:** Run → pass.
- [ ] **Step 5:** Write the failing cache-bleed regression test for `EventBoard::listUpcoming()`/`listEvents()` (frozen-clock master+UAE+Japan collision, mirroring `PublicContentScopingTest::seedMasterUaeJapanContent()`). Run → **should currently FAIL** (proves the pre-existing bug from §4 is real, not just theorized).
- [ ] **Step 6:** Fix `EventBoard::cacheKey()` to fold in `current_sub_org()?->id` (same one-line change as `Newsroom`/`NoticeBoard`). Run → pass.
- [ ] **Step 7:** Add the share-scope control to `EventForm` (mirror `NewsForm`'s `$suborgsEnabled`/`shareScopeOptions()`/`defaultShareScope()` wiring exactly, swapping `'news'` policy-module lookups for `'events'`). TDD per Phase A Task 11's acceptance: module-off ⇒ control absent and form saves unchanged; master `master_selected`+targets persists; suborg admin defaults to `suborg_private`.
- [ ] **Step 8:** Add `Event`'s two rows to `HomeFeedService::versionHash()`'s hashed table list if not already present (it already includes `events` — verify, no action needed if so).
- [ ] **Step 9:** Commit (migration, model, `EventBoard.php`, `EventForm.php`+view, tests).

---

### Task 15: Scope `PressRelease` (+ `PressReleaseAttachment` via parent)

Identical shape to Task 14, applied to `PressRelease`/`PressRoom`/`PressReleaseForm` (`$subOrgModule = 'press_releases'`). `PressReleaseCategory` stays an unscoped shared taxonomy (same treatment as `NewsCategory` in Phase A — never touched). Full TDD: own+master, leak, no-op, `PressRoom::cacheKey()` cache-bleed regression + fix, share-scope control on `PressReleaseForm`. Commit.

**Files:** migration `..._add_sub_org_scoping_to_press_releases_table.php`; `app/Models/PressRelease.php`; `app/Services/PublicSite/PressRoom.php`; `app/Livewire/Admin/Cms/PressReleaseForm.php`(+view); `tests/Feature/SubOrgs/PressReleaseSubOrgScopingTest.php` + cache regression test.

---

### Task 16: Scope `Activity` (+ `ActivityPhoto` via parent)

Same shape, `$subOrgModule = 'activities'`. **Novel wrinkle:** there is no dedicated `PublicSite` service class for Activities — `PublicActivitiesController` queries `Activity::` directly. READ that controller first to confirm it has no ad-hoc caching layer to fix (if it queries the model directly with no `TenantCache::remember()`, there is no cache-bleed bug here — the global scope alone suffices, and Task 16 skips the "fix cacheKey()" step that Tasks 14/15/18/19 need). Verify and document which case it is before writing the cache-bleed test (write it only if a cache layer actually exists). `ActivityCategory` stays unscoped shared taxonomy. Full TDD: own+master, leak, no-op, share-scope control added to `ActivityForm` (`app/Livewire/Admin/Activities/ActivityForm.php`). Commit.

**Files:** migration `..._add_sub_org_scoping_to_activities_table.php`; `app/Models/Activity.php`; `app/Http/Controllers/Web/PublicActivitiesController.php` (verify, fix only if needed); `app/Livewire/Admin/Activities/ActivityForm.php`(+view); `tests/Feature/SubOrgs/ActivitySubOrgScopingTest.php`.

---

### Task 17: Scope `MediaAlbum` (top-level) — `MediaItem` scopes through the album

**Novel wrinkle (per spec §3's "decide per table" rule):** `MediaItem` gets **no own `sub_org_id`** — a suborg's media items are reachable only by loading their owning `MediaAlbum` (already gated), matching `EventAttachment`'s treatment. Only `MediaAlbum` gets the trait + migration. `$subOrgModule = 'media_gallery'`.

- [ ] TDD: `MediaAlbum` own+master, leak, no-op. A leak test specifically for `MediaItem`: assert a suborg viewer cannot fetch another suborg's album's items via `/api/v1/media/albums/{album}` (should 404/empty since the album itself is unreachable, not because `MediaItem` has its own scope).
- [ ] Fix `MediaGallery`'s cache keys: it uses `MediaCache::key()` (`app/Support/Media/MediaCache.php`), which is **shared by other, non-suborg-related media caching** — READ `MediaCache::key()`'s other call sites first (grep) to confirm adding a suborg dimension there doesn't affect unrelated callers unexpectedly (or, safer, have `MediaGallery` pass `current_sub_org()?->id` in as one of `$parts` at its own call sites rather than changing `MediaCache::key()`'s signature — decide based on what's read).
- [ ] Add the share-scope control to `AlbumForm.php` (`app/Livewire/Admin/Media/AlbumForm.php`).
- [ ] Commit.

**Files:** migration `..._add_sub_org_scoping_to_media_albums_table.php`; `app/Models/MediaAlbum.php`; `app/Services/PublicSite/MediaGallery.php`; `app/Livewire/Admin/Media/AlbumForm.php`(+view); `tests/Feature/SubOrgs/MediaAlbumSubOrgScopingTest.php`.

---

### Task 18: Scope `Download`

Flat, no child tables. `$subOrgModule = 'downloads'`. Full TDD (own+master, leak, no-op) + `DownloadCenter::cacheKey()` cache-bleed regression + fix + share-scope control on `DownloadForm.php`. Commit.

**Files:** migration `..._add_sub_org_scoping_to_downloads_table.php`; `app/Models/Download.php`; `app/Services/PublicSite/DownloadCenter.php`; `app/Livewire/Admin/Downloads/DownloadForm.php`(+view); `tests/Feature/SubOrgs/DownloadSubOrgScopingTest.php`.

---

### Task 19: Scope the three banner models (`Banner`/`app_slider`, `AnnouncementBanner`, `AdBanner`)

**Verify the model↔config-key mapping from §1.1 first** (READ `AppSliderForm.php`/`AppSliderTable.php` to reconfirm they operate on `Banner`, not a separate "AppSlider" model — there isn't one). Three independent sub-tasks, same shape each, all flat (no child tables — `BannerSlotAssignment` is a placement join, not content, and needs no scoping: it just points at an already-gated `Banner`):

- **19a. `Banner`** — `$subOrgModule = 'app_slider'` (per config's naming, even though the class is `Banner`/admin screen is "App Slider"). Public read via `/api/v1/banners` (`ApiBannerController`) — READ it first to find/fix any cache-key gap. Share-scope control on `AppSliderForm.php`.
- **19b. `AnnouncementBanner`** — `$subOrgModule = 'announcement_banner'`. Public read via `/api/v1/announcements*`. Share-scope control on `AnnouncementBannerManager.php`.
- **19c. `AdBanner`** — `$subOrgModule = 'ad_banner'`. Public read via `/api/v1/ad-banners*`. Share-scope control on `AdBannerManagerPage.php`. Note `AdBanner` also has `AdBannerDismissal`/`AdBannerEvent` child tables (per-user dismissal/impression tracking) — these scope through `ad_banner_id`, no own `sub_org_id` (same "child inherits from parent" rule).

Each: full TDD (own+master, leak, no-op), a cache-bleed regression + fix if the read path caches (READ each controller first — some of these may query directly without `TenantCache::remember()`, in which case skip that step, same caveat as Task 16), share-scope control on its admin form. Three commits (one per model) or one combined commit if the reviewer agrees they're small enough — orchestrator's call.

**Files:** three migrations (`banners`, `announcement_banners`, `ad_banners` tables); `app/Models/{Banner,AnnouncementBanner,AdBanner}.php`; the three admin form files above (+views); `tests/Feature/SubOrgs/{Banner,AnnouncementBanner,AdBanner}SubOrgScopingTest.php`.

---

### Task 20: API reads — verify + close any gaps

**Files:** verify only (fix if broken): `app/Http/Controllers/Api/V1/{Events,PressReleases,Downloads,Media,AdBanner,Announcements}/*Controller.php`, `ApiBannerController`
**Test:** `tests/Feature/SubOrgs/ApiContentScopingTestPhaseB.php` (or extend Task 9's `ApiContentScopingTest.php`)

**Interfaces:** `ResolveSubOrgFromHeader` (Phase A Task 9) is already registered at the **whole tenant-api middleware group** level (`routes/tenant.php` line ~37, wrapping all of `routes/tenant-api.php`) — confirmed during this survey. This means **no new middleware wiring is needed**: every `/api/v1/*` route under Tasks 14-19 automatically gets suborg resolution via the `X-Sub-Org` test header once its model is scoped. This task is pure verification (confirm each controller queries the model, not a raw/bypassing query) + one feature test per module hitting the endpoint with/without the header set.

**API-tester sync:** **not required** for Task 20 — no routes are added/changed/removed, only the *data* a route returns changes when a suborg context is active (same non-event as Phase A's Task 9 for News/Notices, which needed no seeder update either).

- [ ] For each of Events/PressReleases/Downloads/Media/Banners/AnnouncementBanner/AdBanner: one feature test, hit the real `/api/v1/...` endpoint with `X-Sub-Org: uae` vs no header, assert the gate-scoped vs full result set. Fix any controller found bypassing the model (unlikely, but verify).
- [ ] Commit.

---

### Task 21: `HomeFeedService` + `SduiComposer` suborg fan-out

**Files:**
- Modify: `app/Services/Mobile/HomeFeedService.php`
- Modify: `app/Services/Sdui/SduiComposer.php` (verify only — see below)
- Test: extend `tests/Feature/SubOrgs/HomeFeedSubOrgCacheTest.php`

**Interfaces:** `HomeFeedService::versionHash()`'s cache-key mechanism is already fully generic (Phase A Task 9) — it just needs the newly-scoped tables added to its `$parts` array (it already has `events`, `press_releases`, `board_members`; **add** `media_albums`, `downloads`, `banners`, `announcement_banners`, `ad_banners`, `activities`). The section builders (`buildEvents()`, `buildPressReleases()`, `buildBoardMembers()`, etc.) already query via the Eloquent models, so once those models carry `BelongsToSubOrg` (Tasks 14-19), the sections are gate-scoped automatically — **no per-section code change expected**, only the `$parts` list addition + a regression test proving it (mirror `HomeFeedSubOrgCacheTest::test_build_does_not_serve_masters_cached_feed_to_a_suborg_viewer` but seeding Event/PressRelease/BoardMember-analog content — note `board_members` is explicitly NOT scoped per §1.2, so this test only needs Event/PressRelease/News as its 3-owner seed, same as the existing test).

`SduiComposer` composes purely from `$homeFeed` (HomeFeedService's already-scoped output) and `$modulesEnabled` — it has **no direct DB reads of its own** (confirmed by reading the file: it only maps `$homeFeed[...]` arrays). **Verify this holds** (no `Model::query()` call snuck into `composeHome()`/`composeNav()`) and, if so, this task is a **no-op for `SduiComposer.php` itself** — document that finding rather than changing a file with nothing to change.

- [ ] Add the 6 new table names to `versionHash()`'s `$parts` array. Write/run a test asserting `versionHash()` differs when e.g. a `Download` row is added (closes the "up to 5 min home-feed staleness for edits to newly-scoped models" gap noted in §4, distinct from the suborg-leak issue which Task 9 already covers structurally).
- [ ] Write the regression test extending `HomeFeedSubOrgCacheTest`: seed master+UAE+Japan `Event`/`PressRelease` content (mirroring the existing News-based test), assert `HomeFeedService::build()` for the UAE context omits Japan's items and the `etag` differs from master's.
- [ ] READ `SduiComposer.php` fully; confirm no direct model queries. If confirmed clean, note it in the commit message ("SduiComposer verified clean — composes only from already-scoped HomeFeedService output, no change needed") rather than editing the file.
- [ ] Commit (`HomeFeedService.php`, the test file).

---

### Task 22: Zero-impact regression extension (Phase B)

**Files:** Modify `tests/Feature/SubOrgs/ZeroImpactWhenDisabledTest.php` (extends Phase A's Task 13 file)

**Interfaces:** Same proof as Phase A Task 13, extended to every Phase B model: with the suborgs module OFF and no active suborg, `Event`/`PressRelease`/`Activity`/`MediaAlbum`/`Download`/`Banner`/`AnnouncementBanner`/`AdBanner` reads (model, the relevant `PublicSite` service, the API), the admin forms (share-scope control absent), and `HomeFeedService::build()` all return **byte-identical** output to pre-Phase-B.

- [ ] Add one assertion block per Phase B model (own the model + its read service + its form). Run the full `tests/Feature/SubOrgs` slice → all green (Phase A + Phase B). Commit.

---

## 6. Wrap

- Regenerate `database/schema/tenant-schema.sql` once at the end (`php artisan tenants:dump-schema` per the repo's non-negotiable rule — **never hand-edit** the dump).
- Final whole-branch review (adversarial diff review agent) before PR.
- PR → merge/deploy gate (confirm with user; this doesn't touch production data shape until a real suborg exists, but still gate per house rules).

---

## 7. Effort estimate

| Group | Tasks | Rough size |
|---|---|---|
| Events (proof) | 14 | Medium — first Phase B task, sets the exact per-model checklist the rest mechanically repeat; includes discovering+fixing the cache-bleed bug for real (not hypothetical) |
| Press Releases | 15 | Small — near-mechanical repeat of 14 |
| Activities | 16 | Small-Medium — one unknown to resolve (does `PublicActivitiesController` cache at all?) |
| Media Gallery | 17 | Medium — child-scopes-through-parent decision + shared `MediaCache::key()` blast-radius check |
| Downloads | 18 | Small — mechanical repeat |
| Banners (3 models) | 19 | Medium-Large — 3x the mechanical work, plus the naming-mapping trap must be verified before coding, plus dismissal/event child tables to reason about |
| API verification | 20 | Small — mostly reading + one test each, wiring is already in place |
| HomeFeed/SDUI | 21 | Small — cache-key list append + one regression test; `SduiComposer` likely needs zero code change |
| Zero-impact regression | 22 | Small |

**Overall: comparable to Phase A in total task count (14→22, 9 tasks vs Phase A's 13) but each Phase B task is individually smaller/more mechanical than Phase A's novel-infrastructure tasks (2-5).** Phase A built the gate; Phase B mostly repeats a proven checklist 6 times plus 3 small closing tasks. Expect Events (Task 14) to take the longest of the per-model tasks since it's where any second undiscovered wrinkle would surface first.

---

## 8. Risks & per-model gotchas (beyond the cross-cutting cache-bleed bug in §4)

| Risk | Where | Mitigation |
|---|---|---|
| **Model↔config-key name mismatch causes wrong `$subOrgModule`** | Banners (Task 19) | Explicitly verify `AppSliderForm`/`Table` → `Banner` model before writing `$subOrgModule = 'app_slider'` on the `Banner` class — an implementer skimming just the config file would guess `'ad_banner'` and silently resolve the wrong policy row (fails closed to `deny` per `SubOrgSharingPolicy::mode()`'s fallback, so it's a silent **over-restriction**, not a leak — still wrong behavior, worth a dedicated test asserting the exact module key resolved). |
| **`MediaCache::key()` is shared infrastructure** | Media Gallery (Task 17) | `MediaCache` may have other callers unrelated to suborgs (unread as of this survey — grep it before changing its shared signature). Prefer adding the suborg dimension at `MediaGallery`'s own call sites (extra `$parts` entry) over changing `MediaCache::key()` itself, unless every caller genuinely wants the same treatment. |
| **No dedicated `PublicSite` service for Activities** | Activities (Task 16) | Don't invent a caching layer that doesn't exist — read `PublicActivitiesController` first; if it has no `TenantCache::remember()` call, there's no cache-bleed bug to fix and no regression test to write for that specific gap (the model-level global scope alone is sufficient). |
| **Board Members / Founding Members ambiguity** | Out of Phase B scope | Config has sharing-policy defaults seeded for both, which could tempt an implementer to "complete the set." Don't — no live admin authoring surface exists (see §1.2); raise the authoring-surface question to the user before ever wiring these. |
| **`AdBannerDismissal`/`AdBannerEvent` per-user tracking rows** | Banners (Task 19c) | These are analytics/tracking rows tied to a `User`, not authored content — confirm they need no `sub_org_id` of their own (they scope through `ad_banner_id`, same as `EventAttachment`/`MediaItem`) rather than mechanically adding the trait everywhere it fits syntactically. |
| **`versionHash()` table list drifting from reality** | HomeFeed (Task 21) | Its `$parts` array is a hand-maintained list of table names — Phase B adds ~6 more by hand; a future model added without updating this list degrades to "stale for up to TTL" (not a leak, since the per-request Eloquent scope still gates correctly) but is easy to forget. Consider a code comment pointing future implementers here (Phase A's own comments already do this well — keep the convention). |
| **Notification fan-out on publish** | Verified, no action needed | `NotificationDispatcher` is only wired into `NoticeForm` (not `NewsForm`/`EventForm`/others) — Phase A didn't need to reason about suborg-scoped notification recipients for News, and Phase B's models (Event/PressRelease/Activity/Media/Downloads/Banners) have no publish-time notification fan-out either, so this is a non-issue for Phase B. Confirmed by grep; re-verify per-model during implementation in case a form does something bespoke. |
