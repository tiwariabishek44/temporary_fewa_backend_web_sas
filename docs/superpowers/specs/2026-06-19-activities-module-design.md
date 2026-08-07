# Activities Module — Design Spec

- **Date:** 2026-06-19
- **Branch:** `feature/activities` (worktree `.worktrees/feature-activities`, off `main` @ `c3cc4f5e`)
- **Status:** Approved design — ready for implementation planning
- **Module key:** `activities` · **Admin label:** "Activities" · **Public label:** "Our Works"

## 1. Purpose

A tenant-facing module that lets an organization publish a portfolio of **Activities** (works/projects it has carried out), grouped into **Categories**. Each Activity carries a banner photo, a captioned photo gallery, a title, a description, a single date, and optional participant tags — where a tag is either a linked `Member` record or a free-text name. The public site presents these under the heading **"Our Works"**, and the mobile apps consume them through `/api/v1`.

This module is the structural twin of the shipped **Services** module (Category → Item scaffolding, module gating, per-tenant enablement, first-install-guarded example seeding) combined with the **News/Notices** banner + captioned-gallery pattern.

## 2. Locked decisions

| Decision | Choice |
|---|---|
| Surface scope | **Full vertical**: superadmin toggle + tenant-admin CRUD + public pages + `/api/v1` |
| Field model | **Fixed typed schema** (real columns), not a JSON custom-field engine |
| Member tags | **Linked `Member` records + free-text names**, unified in one ordered list |
| Dates | **Single date** per Activity (`event_date`), nullable |
| Category banner | **No** — banner lives only on each Activity |
| Naming | module `activities`; admin "Activities"; public "Our Works" at `/our-works`; entity `Activity` |
| Bilingual | `_en` / `_ne` field pairs throughout, per codebase convention |
| Visibility | single `is_published` boolean (public gate); admin sees all |

## 3. Module shell

### 3.1 Registration (`config/modules.php`)
New entry keyed `activities`:
- `name`: "Activities", `description`, `icon`, `color`, `category`
- `default_install: false`, `default_sectors: ['*']`
- `permissions`: `activities.view`, `activities.manage`, `activities.categories.manage`
- `routes`: admin route group key + public/default menu link metadata
- `version: 1`

### 3.2 Gating chain (all required — partial wiring is the historical failure mode)
1. **Routes** gated by `module:activities` middleware.
2. **`ModuleSectorSeeder`** — add `activities` availability row(s) for `['*']` sectors (central DB). Without this, `setInstalled` throws `SectorDoesNotAllowException`.
3. **Permissions** seeded in `RolesAndPermissionsSeeder` (group `activities`) **and** declared in `config/modules.php`; route/seeder/Livewire permission strings must match exactly.
4. **Admin sidebar** — `if ($modules['activities'])` block in `AdminNavBuilder` (mirror the Services block).
5. **Public nav** — `MenuTree::reconcileModuleDefaults` default link **and** the parallel `Footer.php` menu-key resolver (footer resolves keys independently; missing it silently drops footer links).
6. **Superadmin** enables per tenant via the existing module toggle UI → `ModuleStateService::setInstalled()`.

### 3.3 Route map
- **Admin** (`module:activities`, prefix `admin/activities`, name `admin.activities.*`):
  - `GET /` → ActivitiesPage (`activities.view`)
  - `GET /create`, `GET /{activity}/edit` → ActivityForm (`activities.manage`)
  - `GET /categories` → CategoriesPage (`activities.categories.manage`)
- **Public** (`/our-works`, `/our-works/{slug}`) — gated so they 404 when the module is disabled.
- **API** (`/api/v1`): `GET /activity-categories`, `GET /activities` (filter by category, cursor paginated), `GET /activities/{slug}`.

## 4. Data model (4 tenant tables)

### 4.1 `activity_categories`
| col | type | notes |
|---|---|---|
| id | bigint pk | |
| name_en | string(160) | |
| name_ne | string(160) nullable | |
| slug | string unique | public URL segment |
| description_en | text nullable | optional category blurb |
| description_ne | text nullable | |
| sort_order | int default 0 | indexed |
| is_active | bool default true | indexed |
| timestamps | | |

### 4.2 `activities`
| col | type | notes |
|---|---|---|
| id | bigint pk | |
| activity_category_id | bigint FK → activity_categories, nullable, nullOnDelete | |
| title_en | string(200) | |
| title_ne | string(200) nullable | |
| slug | string unique | public URL |
| description_en | longtext nullable | rich text |
| description_ne | longtext nullable | |
| event_date | date nullable | single date |
| banner_file_id | bigint FK → files, nullable | banner photo |
| is_published | bool default false | public visibility gate; indexed |
| is_example | bool default false | seeded demo rows, clearable; indexed |
| sort_order | int default 0 | indexed |
| created_by | bigint nullable | admin_user_id |
| timestamps | | |

### 4.3 `activity_photos` (gallery — mirrors `news_attachments`)
| col | type | notes |
|---|---|---|
| id | bigint pk | |
| activity_id | bigint FK → activities, cascadeOnDelete | |
| file_id | bigint FK → files | |
| caption_en | string nullable | |
| caption_ne | string nullable | |
| sort_order | int default 0 | indexed within activity |
| timestamps | | |

### 4.4 `activity_members` (unified tag list — net-new pattern)
| col | type | notes |
|---|---|---|
| id | bigint pk | |
| activity_id | bigint FK → activities, cascadeOnDelete | |
| member_id | bigint FK → members, nullable, nullOnDelete | linked member |
| name | string nullable | free-text name (non-member) |
| sort_order | int default 0 | |
| timestamps | | |

Each row is **either** a linked member (`member_id` set) **or** a free-text name (`name` set) — enforced at the application layer ("one of the two required"). The admin/public/API render this single ordered list, resolving `member_id` to the member's display name when present.

### 4.5 Models
- `App\Models\Activity` — `belongsTo(ActivityCategory)`, `hasMany(ActivityPhoto)` (ordered), `hasMany(ActivityMember)` (ordered), `belongsTo(File, 'banner_file_id')`; scopes `published()`, `ordered()`; `displayTitle()` en/ne fallback; `event_date` cast to date.
- `App\Models\ActivityCategory` — `hasMany(Activity)`; `is_active`/`sort_order` int casts; `ordered()`/`active()` scopes.
- `App\Models\ActivityPhoto` — `belongsTo(Activity)`, `belongsTo(File)`.
- `App\Models\ActivityMember` — `belongsTo(Activity)`, `belongsTo(Member)` (nullable); `displayName()` = linked member name or `name`.

## 5. Admin UX (Livewire, mirrors Services components)

- **ActivitiesPage** — paginated list, filter by category, publish toggle, delete. Permission `activities.view` (+ `activities.manage` for mutations).
- **ActivityForm** (create/edit, mounts `?activity`):
  - core fields: category picker, `title_en/ne`, `description_en/ne` (rich text), `event_date`, `is_published`.
  - **banner upload** — single image, cropper, ~16:9, ≤8MB; stored as `File` (`scope=public`, `collection=activity_banner`) via the `StoresProfessionalImages`-style trait; FK on `activities.banner_file_id`.
  - **gallery manager** — multi-upload with per-image caption (en/ne) and drag-reorder → `activity_photos` rows (`collection=activity_photo`).
  - **member tagger** — searchable `Member` dropdown **or** typed free-text name; reorderable; persists `activity_members` rows.
  - Validation + persistence centralized in an `ActivityService` (rules + save), so business logic is unit-testable independent of the Livewire layer.
- **CategoriesPage** — category CRUD + reorder + active toggle. Permission `activities.categories.manage`.

## 6. Public pages — Facebook-post style

The public presentation renders each Activity as a **Facebook-style post card**. Only `is_published` activities in active categories appear; routes 404 when the module is disabled.

### 6.1 Post-card anatomy
- **Header:** org avatar (tenant logo) + "author" line = tenant/org name + timestamp (`event_date` if set, else `created_at`) + a subtle category badge.
- **Body:** title (bold) + description (rich text).
- **Media — FB-style photo mosaic:** the banner is the first image; banner + `activity_photos` form one ordered set rendered with Facebook's signature responsive grid:
  - 1 photo → full-width.
  - 2 → two equal columns.
  - 3 → one large left + two stacked right.
  - 4 → 2×2 grid.
  - 5+ → 2×2 grid with a **`+N` overlay** on the last tile.
  - Any tile click opens a **lightbox** (swipeable through the full gallery, per-photo caption en/ne).
- **Tag line (footer of card):** participants rendered Facebook-style — "with **Member A**, **Member B**, Name C and N others", linked members deep-link to their profile where one exists; free-text names render as plain text.

### 6.2 Pages
- `/our-works` — a **feed** of post cards. A category **filter** (tab/dropdown, default "All") sits above the feed; cards ordered by `event_date` desc then `sort_order`. Cursor/"load more" pagination.
- `/our-works/{slug}` — the **expanded post**: full mosaic → lightbox, complete description, full participant list, category link.

### 6.3 Implementation constraints
- **No Alpine on the public layout** — the mosaic + lightbox use **vanilla JS** via `@push('scripts')`, with data passed through `data-*` attributes (`public_pages_no_alpine`). CSS handles the mosaic grid (grid-template-areas per count).
- Public image URLs built through `CanonicalHost` / `MediaResolver`, never raw paths.
- The card markup is a reusable Blade component (`<x-activities.post-card>`) shared by the feed and detail page.
- Use the **frontend-design** guidance when building the card so it reads as an intentional FB-style post, not a templated default.

## 7. API (`/api/v1`)

- `GET /activity-categories` → list (active, ordered).
- `GET /activities` → list; `?category=<slug>` filter; cursor paginated; envelope `data.items` + `meta.cursors`; published-only.
- `GET /activities/{slug}` → detail incl. `banner`, ordered `photos` (with captions), ordered `members` (resolved display names) — via `JsonResource` with `->resolve()` on the single.
- Update **`ApiEndpointDescriptionsSeeder`** in the same commit (mandatory for any `/api/v1/*` change).
- Tenant API feature tests use `withoutMiddleware` for central-domain guards; or assert at the service/resource level.

## 8. Image handling

- Reuse the `StoresProfessionalImages` trait pattern: persist a `File` row (`scope=public`, dedicated `collection`), then set the FK / create the pivot row. Banner = single FK; gallery = many `activity_photos`.
- Aspect-ratio validation via the existing `ApproximateAspectRatio` rule (banner ~16:9). Cropper.js client-side as in ServiceForm/ProfessionalForm.
- Known accepted limitation: `files` has no `user_id` (platform-wide IDOR gap, ref `file_id_ownership_gap`). Public images + admin-only management make this acceptable here, consistent with prior modules.

## 9. Seeding

First-install-guarded `ActivitiesSeeder`: a couple of example categories + a few `is_example` activities (with placeholder content), clearable — matching the Services `is_example` convention. Guard so re-running an existing tenant's seed does not duplicate.

## 10. Tests (`tests/Feature/Activities/`)

- **Module registration** — module present in registry, correct key/name, permissions declared, sector availability.
- **Model** — relations, scopes (`published`, `ordered`), casts, member display-name fallback, slug uniqueness.
- **Service** — `ActivityService` validation rules + save (banner/gallery/member-tag persistence, member-or-name constraint).
- **Seeder** — example rows guarded/idempotent.
- **Admin** — Livewire component tests **plus HTTP smoke** of `/admin/activities`, `/create`, `/{id}/edit`, `/categories` (Livewire `::test` renders only the fragment → misses layout-500, dead `->can()` buttons, mount-param 404; ref `livewire_fullpage_testing_gap`).
- **Public** — HTTP smoke of `/our-works` and a detail page (published vs unpublished visibility).
- **API** — service/resource-level assertions for list + detail (tenant-API tests 404 on raw `getJson` locally; ref `tenant_api_tests_404_locally`).
- **Gotcha:** running `php artisan test` from this worktree autoloads via main's shared `vendor` → can test main's code, not the worktree's (ref `worktree_tests_run_against_main`). Implementers must own-vendor + `dump-autoload` in the worktree, or apply-to-main-and-test.

## 11. Provisioning

After all tenant migrations land, regenerate the tenant schema dump: `php artisan tenants:dump-schema` (never hand-edit `tenant-schema.sql`). New-tenant provisioning loads the dump, so the four tables must be present in it before deploy. `ModuleSectorSeeder` runs centrally; confirm deploy seeds module availability (deploy auto-runs migrations + permissions but **not** `ModuleSectorSeeder` — ref `new_module_rollout_steps`).

## 12. Out of scope / follow-ups

- No JSON custom-field engine (fixed schema chosen).
- No category banner.
- No date range (single date chosen).
- Mobile UI build in the NCDA / client Flutter apps is a separate follow-up after the API ships.
- Closing the `files.user_id` IDOR gap remains a platform-wide follow-up, not addressed here.

## 13. Defaults applied (override before build if undesired)

- `event_date` nullable (supports ongoing/undated activities).
- Single `is_published` flag rather than a draft/published enum.
- Public path `/our-works`; admin path `/admin/activities`.
- Banner aspect ~16:9.
- FB-post **author identity** = tenant org (logo + name); timestamp = `event_date` else `created_at`.
- Public feed is a single chronological feed with a **category filter** (not separate per-category pages).

## 14. Build strategy — parallel worktrees, foundation first

Goal: fastest safe path with tests and real-browser verification. The 4 phases are **not** all independent (admin/public/API all import the models + tables), so:

### Phase 1 — Foundation (sequential, blocks the rest)
In the `feature/activities` worktree: 4 migrations, 4 models + relations/scopes, `config/modules.php` entry, `RolesAndPermissionsSeeder` perms, `ModuleSectorSeeder` availability, `AdminNavBuilder` sidebar block, `MenuTree`/`Footer` public-nav defaults, `ActivityService` (shared validation/persistence), `ActivitiesSeeder`, `tenants:dump-schema`. Foundation feature tests (module registration, model relations, service). This commit is the base every surface branches from.

### Phase 2 — Three surfaces in parallel (after foundation lands)
Branch three child worktrees off the foundation commit, each with its own isolated test DB pair + copied `.env` + vendor strategy (`parallel_worktree_testing`). Per orchestration protocol, dispatch one implementer subagent per surface, plus shared specialists:
- **Worktree A — Admin:** `ActivitiesPage`, `ActivityForm` (banner upload, gallery manager, member tagger), `CategoriesPage` + views; admin Livewire tests **+ HTTP smoke**.
- **Worktree B — Public (FB-post):** routes, controller, `<x-activities.post-card>` mosaic+lightbox (vanilla JS), feed + detail; public HTTP smoke; uses **frontend-design** guidance.
- **Worktree C — API:** `/api/v1` list+detail controllers, `JsonResource`s, `ApiEndpointDescriptionsSeeder` update; service/resource-level tests.

**Shared-file discipline:** `routes/tenant-web.php`, `routes/api.php`, `config/modules.php`, `AdminNavBuilder`, menu/footer resolvers are touched by Phase 1 only (or by the orchestrator at integration) to avoid cross-worktree merge collisions; surface worktrees add **new** files + clearly delimited route blocks.

### Phase 3 — Integration & verification
Merge surfaces back into `feature/activities` sequentially (resolve any route-block overlaps), run the full suite green, **adversarial review gate** (review agent on the diff), and **real-browser verification** of the FB-post feed/lightbox (tests can't catch the vanilla-JS interactions). Then open PR → confirm at the merge/deploy gate → `tenants:dump-schema` check → deploy.
