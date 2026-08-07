# Availability Networks ("Medicine Availability Locator") — Design

**Date:** 2026-07-05
**Status:** Approved design, pre-implementation
**Module key:** `availability_networks` (generic engine) · **NCDA-facing label:** "Medicine Availability Locator"
**Author:** brainstormed with product owner; grounded in codebase recon of Remittance, Form Generator, Business Directory, and the module machinery.

---

## 1. Summary

A generic, reusable tenant module that lets a tenant publish one or more **Networks** — duplicatable, each with its own public URL, its own custom "availability form", and its own draft/published toggle. Inside a network, **already-approved businesses** self-report whether they stock a given item (a required **Available? boolean**) plus network-specific custom fields. Submissions pass through **admin moderation** (pending → approved) before being **showcased publicly** on a **Nepal district map** (server-rendered SVG choropleth) and a **district-wise list**, and in the **admin panel**. Surfaces: **admin, public web, mobile app, and reports.**

The first instance is NCDA's "Rabies Vaccine Availability Network". The engine is deliberately generic so future networks (other medicines, equipment, blood, services) and future tenants require configuration, not a rebuild.

### Two independent reuse axes

1. **Many networks per tenant** — a network is a duplicatable instance (own slug/URL, own form schema, own map). "Duplicate" mints a new network.
2. **Many tenants in future** — the module is generic; the only tenant-specific coupling (which business directory the entries attach to) is behind a **resolver** with per-tenant adapters.

---

## 2. Goals / Non-goals

### Goals
- Enable/disable per tenant through the existing module machinery (App Store toggle, sector gate, permissions).
- Networks are duplicatable and each gets a separate public URL.
- Businesses that are **listed & approved** in the tenant's business directory self-report availability via a **modal** (boolean + custom fields); business identity/contact/location is pulled from the listing, never re-entered.
- Every submission and every subsequent edit is **moderated** (pending → admin approve/reject); the public keeps showing the last-approved version until a re-approval.
- Public view: an **optimized** map of Nepal aggregated **by district** + a **district-wise list**. Mobile + web + API.
- Reports: district coverage / gap analysis / submission funnel / CSV export.
- Generic enough to add a second network or a second tenant with configuration only.

### Non-goals (this iteration)
- No standalone/admin-entered providers — availability always originates from a real, approved business listing (self-report → moderate).
- No real-time stock counts or inventory integration — a boolean plus custom fields only.
- No public write access — the public view is read-only.
- No GPS-pin clustering map on the public page (the district choropleth is the primary, "most optimized" view). Business GPS may be used later for a drill-in; out of scope now.

---

## 3. Vocabulary

| Term | Meaning |
|---|---|
| **Module** `availability_networks` | The feature, enable/disable per tenant. NCDA label "Medicine Availability Locator". |
| **Network** | A duplicatable instance: own `slug`/public URL, own availability-form schema (custom fields), own `status` (draft·published·closed), own map settings. E.g. "Rabies Vaccine Availability Network". |
| **Network field** | One custom-field definition belonging to a network (label/type/options/conditional...). The availability form's schema. |
| **Submission** | One business's availability declaration inside a network: required `is_available` boolean + custom-field values, with its own moderation `status`, holding both a published (live) version and an optional pending edit. |
| **Business source** | Which business-directory table a network's businesses come from (`ncda_business_listings` for NCDA, `business_listings` generically), resolved via an adapter. |

---

## 4. Data model (tenant DB)

All tables are **per-tenant** (migrations under `database/migrations/tenant/`), consistent with the rest of the codebase (no `tenant_id` column; isolation is DB-per-tenant).

### 4.1 `availability_networks`
The duplicatable instance = Form Generator's `forms` fused with Remittance's page-settings.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `slug` | string(180) unique | route key (`getRouteKeyName()='slug'`); public URL segment |
| `title_en` / `title_ne` | string(160) | bilingual |
| `description_en` / `description_ne` | text (Trix HTML) | intro copy for the public page |
| `status` | enum(`draft`,`published`,`closed`) default `draft`, indexed | **this is the "activated for public" switch**; `draft`/`closed` ⇒ public 404 |
| `business_source` | string(64) | adapter key, e.g. `ncda_business_listings`; defaulted per tenant |
| `banner_file_id` | FK→`files` nullable | optional 3:2 cover (reuse Form banner pattern) |
| `settings` | json nullable | map options: `{ color_scale, mode: counts|binary, show_not_available }` |
| `created_by` | FK→`admin_users` | |
| timestamps, softDeletes | | |

**Duplicate action (net-new):** clone the network row (fresh unique slug via the existing `uniqueSlug` helper, force `status=draft`), deep-copy its `availability_network_fields`, do **not** copy submissions. Modelled on `app/Console/Commands/CopyMemberTypeEntries.php`.

### 4.2 `availability_network_fields`
Mirrors `form_fields`. The per-network availability-form schema.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `network_id` | FK→`availability_networks` cascade | |
| `key` | string(64) | snake_case, **unique per network** (`unique(network_id,key)`); JSON map key for the answer |
| `type` | string(20) | reuses `App\Support\Forms\FieldType` vocabulary (text, textarea, number, email, phone, url, date, select, radio, checkbox, file) |
| `label_en`/`label_ne`, `placeholder_en`/`ne`, `help_en`/`ne` | strings | |
| `options_json` | json | choice options `[{value,label_en,label_ne}]` |
| `validation_json` | json | `{min,max,regex}` |
| `settings_json` | json | file accept/max, date allowed-calendars |
| `conditional_json` | json nullable | `{source_key,operator,value}`; null = always visible |
| `is_required` | bool | |
| `sort_order` | int (gaps of 10) | |
| timestamps | | |

> The required **Available?** boolean is **not** modelled here — it is a fixed column on the submission so it is queryable for map aggregation. Custom fields are everything else.

### 4.3 `availability_submissions`
The heart. **One row per `(network_id, business_source, business_id)`** (unique). Holds two versions to satisfy "edit re-enters pending; public keeps last-approved".

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `network_id` | FK→`availability_networks` cascade | |
| `business_source` | string(64) | which directory table |
| `business_id` | bigint | listing id in the source table (no cross-DB FK; validated via resolver) |
| `user_id` | bigint | business owner (from listing) who submitted |
| `business_name` | string(180) | **denormalized** snapshot for display/list |
| `province_id` / `district_id` / `local_level_id` | bigint nullable, indexed | **denormalized from the listing at submit-time**; map aggregates on `district_id` |
| `is_available` | bool nullable | **PUBLISHED (live)** value; null until first approval; indexed with `district_id` |
| `custom_fields` | json | **PUBLISHED** custom-field values `{key: value}` |
| `pending` | json nullable | pending edit `{is_available, custom_fields}` awaiting approval; null when nothing pending |
| `status` | enum(`pending`,`approved`,`rejected`) indexed | state of the latest submission action |
| `is_published` | bool default false, indexed | true once an approved version exists and business is still active |
| `submitted_at`, `approved_at`, `approved_by`(FK admin_users), `rejected_at`, `rejected_by`, `reject_reason` | moderation trail | |
| timestamps | | |

**Indexes:** `unique(network_id, business_source, business_id)`; `(network_id, is_published, is_available, district_id)` for map aggregation; `(network_id, status)` for the moderation queue.

**State transitions**
- **First submit:** `pending` filled, `status=pending`, `is_published=false`, published cols null → not public.
- **Approve:** `pending → (is_available, custom_fields)`, `pending=null`, `status=approved`, `is_published=true`, stamp `approved_at/by`. Now public.
- **Edit after approval:** `pending` filled, `status=pending`; published cols **unchanged** → public still shows last-approved. Approve repeats the promotion.
- **Reject:** keep `pending` intact so the owner sees exactly what was rejected and can fix it, `status=rejected`, `reject_reason` set; published cols unchanged. (The next owner edit overwrites `pending` and returns `status=pending`.)
- **Business unlisted/rejected:** `is_published=false` (unpublish) via an event listener — nothing stale stays on the public map.

Aggregation query (cloned from `LocationAnalyticsService::memberCountsByDistrict()`):
```sql
SELECT district_id, COUNT(*) FROM availability_submissions
WHERE network_id = ? AND is_published = 1 AND is_available = 1
GROUP BY district_id
```
Cached 5 min per (tenant, network) via `TenantCache`. Joined to `districts.code` to shade the SVG.

### 4.4 `availability_audit_logs`
Mirrors `business_directory_audit_logs`: `id`, `network_id`, `submission_id`, `actor_type`(member|admin), `actor_id`, `action`(submit|edit|approve|reject|unpublish), `meta` json, `created_at`. Moderation accountability.

---

## 5. Business-source resolver (the reusability seam)

```
interface BusinessSource {
    find(int $id): ?BusinessRef;         // name + province/district/local_level ids + status + gps
    forUser(int $userId): ?BusinessRef;  // the owner's approved listing (for the submit modal)
    isApproved(int $id): bool;
    tableExists(): bool;                  // graceful degrade if fork not merged
}
```
- Adapters: `NcdaBusinessSource` → `ncda_business_listings`, `GenericBusinessSource` → `business_listings`.
- A factory maps a network's `business_source` string → adapter.
- If `tableExists()` is false (NCDA fork not merged yet), admin sees a notice and submission is disabled for that network — so this module can be **built and merged before** the NCDA business-directory fork lands, then switched on at cutover.

`BusinessRef` is a small DTO (`id, name, province_id, district_id, local_level_id, gps_lat, gps_lng, status`) so the rest of the module never touches directory-specific columns.

---

## 6. Module wiring & lifecycle

Follows the confirmed "new-module rollout = 3 things" plus surfacing:

1. **Manifest** — entry in `config/modules.php` (`name`, `description`, `icon`, `color`, `category: 'Content'`, `default_sectors`, `default_install: false`, `plan_capability: null`, `permissions: [availability.view, availability.manage, availability.moderate]`, `routes: { admin_prefix: 'admin/availability' }`, `version: '1.0'`).
2. **Permissions** — `AvailabilityPermissionsSeeder` (idempotent, grants `superadmin`) + `SeedAvailabilityPermissionsOnInstall` listener on `ModuleStateChanged` + **a `tenants:run` line in `deploy/deploy.sh`** (the real backfill gap flagged in recon — no generic loop exists).
3. **Sector availability** — `default_sectors` drives `ModuleSectorSeeder` (runs centrally on deploy). NCDA reaches it via its sector (or an `only_tenants`/sector attachment).

**Surfacing**
- Admin sidebar: an `if ($modules['availability_networks'])` group in `AdminNavBuilder`.
- Public nav: a `MenuTree::defaultTree()` node (module-gated, reconciled into frozen menus).
- Routes: `Route::middleware('module:availability_networks')` groups in `routes/tenant-web.php` (public + admin) and `routes/tenant-api.php` (mobile).
- Mobile: flows automatically through `ConfigController`'s `Settings::enabledModules()` and `SduiNavController`.

**On install** — seed **one demo network** ("Rabies Vaccine Availability Network", status `draft`) with a few skeleton fields. No demo submissions (those need real businesses). Guard with a first-install check so deleted demo data is never resurrected (Remittance pattern).

---

## 7. Admin (Livewire, `layouts.dashboard`)

All components mount-guard with `PermissionHelper::adminCan(...)` → `abort(403)`.

- **Networks hub** (`availability.view`) — list of networks with title/slug/status and live counts (pending / approved). Actions: create, **duplicate**, publish/unpublish (status), copy-public-link, delete. Mirrors Form Generator's `FormsTable`.
- **Network builder** (`availability.manage`) — meta (bilingual titles/description, banner, status, `business_source`) + **field builder** (reuse `FormBuilder` field CRUD: modal add/edit, option repeater, conditional fields, SortableJS reorder) + map settings (`settings` json).
- **Moderation queue** (`availability.moderate`) — per network, submissions filtered **pending-first**; each row shows business name · district · Available? · custom values, and a **published-vs-pending diff** on edits. Approve / Reject (with reason). Writes audit log.
- **Admin routes** — group `module:availability_networks` + `prefix('admin/availability')` + `name('admin.availability.')`: `/` (hub), `/networks/create`, `/networks/{network}/edit`, `/networks/{network}/submissions` (moderation), `/networks/{network}/fields` (if split from builder).

---

## 8. Public web (controller + Blade + vanilla JS — no Alpine)

Per the codebase rule that public pages carry no Alpine/Livewire (controller + Blade + vanilla JS only).

- **Route** `GET /availability/{network:slug}` → `PublicAvailabilityController@show`, gated `module:availability_networks` **and** `status=published` (else 404). AJAX drill endpoint `GET /availability/{slug}/districts/{code}` (throttled) for lazy district lists.
- **View** (`@extends('layouts.public')`):
  1. **Hero** — title/description from the network.
  2. **Nepal district choropleth** — clone `NepalDistrictMap`: render `config('nepal-districts')` SVG paths, shade each district by approved-available count keyed on `districts.code`. Server-rendered inline SVG — **zero map libraries, zero external tiles, zero GeoJSON fetch** ⇒ the "most optimized" render. Province filter + legend.
  3. **District-wise list** — clicking a district loads its providers (name, Available/Not-available badge, custom fields, contact pulled live from the business via the resolver). Districts with no data render neutral, not a misleading "0".
- **Performance** — per-district counts cached 5 min (`TenantCache`); provider lists lazy-loaded on click; the full SVG is one server render.

`resources/js/availability-public.js` (vanilla) handles: district click → fetch + render list, province filter, and any conditional display — mirroring `forms-public.js`.

---

## 9. Business-owner submission (the modal — web + mobile)

- **Web** — an "Availability Networks" panel on the member's business page (the `/you/...` my-business area). Lists networks the business can join; a **modal** to submit/update: **Available?** toggle + the network's custom fields. Business identity/contact/location are shown read-only (pulled from the listing). Shows current status (pending/approved/rejected + reject reason). Any change creates/updates the submission's `pending` and sets `status=pending`.
- **Mobile API** — `GET /api/v1/me/availability` (networks + my submission status per network), `POST /api/v1/me/availability/{network}` (submit), `PATCH` (update). Mirrors the existing `MyBusinessListingController`. Guard: only owners of an **approved** listing may submit.

---

## 10. Public API (mobile public view)

- `GET /api/v1/availability/{slug}` — network meta + per-district counts + district summary.
- `GET /api/v1/availability/{slug}/districts/{code}` — providers in a district (paginated).
- Read-only, `ApiResponse::success` envelope; `?lang=en|ne`. Sync `ApiEndpointDescriptionsSeeder` in the same commit (mandatory).
- **Mobile UX** — leads with the **district-wise list** (primary, cheap) plus a compact SVG overview; the full interactive map is web's strength. Module tab auto-gated via `ConfigController` enabled-modules.

---

## 11. Reports

Per-network:
- **District coverage** — % of districts with ≥1 available provider; **gap list** of zero-coverage districts.
- **Submission funnel** — pending/approved/rejected counts; time-to-approval.
- **CSV export** — approved providers with district + Available? + custom fields (reuse `FormSubmissionExport` pattern).

---

## 12. Error handling & edge cases

- **Business not approved / no listing** — submission blocked (resolver `isApproved` / `forUser` guard).
- **Business later unlisted/rejected** — listener on the directory's status-change event sets `is_published=false` for that business's submissions ⇒ removed from public map/list immediately.
- **Business source table missing** (fork not merged) — resolver `tableExists()` false ⇒ admin notice, submission disabled; public map renders empty gracefully. Lets the module ship ahead of the fork.
- **Network deleted** — cascade submissions + fields; soft-deleted network 404s publicly.
- **Duplicate submission** — unique `(network, source, business)`; the owner path is upsert, never a second row.
- **Locale** — en/ne fallback throughout (title/description/labels/custom values).
- **Slug collisions on duplicate** — `uniqueSlug` incrementing suffix, checked against `withTrashed()`.
- **Denormalization drift** — the business's snapshot (name/district) refreshes on its next submit/edit. The unpublish-on-unlist listener is the primary guard against stale public data; a periodic reconcile command is a phase-2+ safety net, not required for launch.

---

## 13. Testing strategy

Feature tests (isolated test-DB pattern; tenant context via the established helpers):
- Module install seeds permissions + one demo network; uninstall guarded.
- Network CRUD; **duplicate** → new unique slug, cloned fields, `status=draft`, no submissions copied.
- Field builder: unique key per network, conditional rules validated.
- Submission lifecycle: first submit ⇒ pending, not public; approve ⇒ published + public; edit ⇒ pending while published stays; reject ⇒ reason recorded, published unchanged.
- Public page: 404 when draft/closed; renders map + list when published; district counts correct; neutral render for empty districts.
- Aggregation query correctness + cache behaviour.
- Business-source resolver: NCDA + generic adapters; `tableExists()` degrade; unlisting a business unpublishes its availability.
- API envelope shape (public + `/me/availability`); `ApiEndpointDescriptionsSeeder` present.

---

## 14. Build sequencing (phases)

Each phase = its own worktree + branch + tests + adversarial review + PR at the merge/deploy gate. Independent phases may run in parallel worktrees.

0. **Scaffold** — manifest entry, migrations, models, factories, install listeners, permissions seeder + listener + deploy.sh line, nav/menu wiring. Behind the module flag, zero UI.
1. **Admin** — networks CRUD + duplicate + field builder + business-source resolver (built against `GenericBusinessSource`; `NcdaBusinessSource` present but stubbed until the fork lands).
2. **Submission + moderation** — owner modal (web) + `/me/availability` API + approval workflow + audit log + unpublish-on-unlist listener.
3. **Public** — SVG map (public clone of `NepalDistrictMap`) + district-wise list + aggregation + caching + public API.
4. **Mobile** — my-availability (submit/update) + public network view (district-list-first + compact SVG) + config gating in the NCDA client app.
5. **Reports + export.**
6. **NCDA cutover** — point the demo network's `business_source` at `ncda_business_listings` once the fork merges; finalize the "Rabies Vaccine Availability Network"; enable for NCDA; deploy (at explicit approval).

---

## 15. Reuse map (what to clone, not build)

| Need | Existing asset to reuse/clone |
|---|---|
| Module manifest + install listeners + permissions + `ModuleStateChanged` | `config/modules.php` (remittance entry), `app/Services/Modules/ModuleStateService.php`, `app/Listeners/SeedRemittance*OnInstall.php` |
| JSON custom-field engine (definitions + `custom_fields`) | `RemittanceFieldDefinition`/`RemittanceEntry`, `App\Casts\JsonArrayPreserveFloat`, `RemittanceFieldValidator` |
| Per-instance form schema + conditional fields + submission JSON | `Form`/`FormField`/`FormSubmission`, `FormBuilder`, `FormValidationRuleBuilder`, `forms-public.js` |
| Duplicate an instance (deep copy + slug) | `CopyMemberTypeEntries.php`, `FormsTable::uniqueSlug()` |
| Nepal geo + district map | `provinces`/`districts`/`local_levels`, `NepalAdministrativeDivisionsSeeder`, `DistrictCodeSeeder`, `config/nepal-districts.php`, `NepalDistrictMap` component |
| District aggregation + cache | `LocationAnalyticsService::memberCountsByDistrict()`, `TenantCache` |
| Businesses + ownership + moderation + location | `ncda_business_listings` (fork) / `business_listings`, `MyBusinessListingController`, business status/moderation trail |
| Location cascade (admin/API) | `WithLocationCascade` trait, `LocationController` (`/api/v1/locations/*`) |
| Public page shell + API envelope + perms | `layouts.public`, `ApiResponse::success`, `PermissionHelper`, `InteractsWithToasts` |
| Admin nav + public menu | `AdminNavBuilder`, `MenuTree` |
| CSV export | `FormSubmissionExport` |

---

## 16. Open decisions (defaulted; revisit if needed)

- Public URL base `/availability/{slug}` (generic). *Confirmed.*
- Mobile leads with district-list + compact SVG; full interactive map on web only. *Confirmed.*
- Reports scope as in §11. *Confirmed.*
- Whether a network optionally links to a `medicines` row for richer metadata — **deferred**; the network title carries the specificity for now.
