# Configurable Member Types — Design Spec

| | |
|---|---|
| **Date** | 2026-06-11 |
| **Status** | Approved design — ready for implementation planning |
| **Feature branch** | `feature/member-types` (worktree off `origin/main` @ `c966784`) |
| **Delivery** | Full vertical (web + API + mobile), production quality, orchestrated via parallel subagents/worktrees |

---

## 1. Goal

Give superadmins a per-tenant **Member Types** registry that generalizes today's hardcoded
Board Members / Founding Members into an arbitrary, configurable list. Each type carries a
**superadmin-defined field schema**. Types surface as:

- a new **"Member Types"** tab on the superadmin tenant-detail page (CRUD + field builder),
- a **dropdown** of types in the tenant admin **Members** section (manage entries / members),
- **dynamic sections + a type dropdown** on the public website,
- entries/types in the **API** and the **NCDA Flutter app** (public directory + registration).

## 2. Background — current state (two separate systems today)

The codebase already has **two distinct "member type" concepts**. The whole design hinges on
keeping them distinct in storage while unifying them in *configuration and presentation*.

**(a) `MembershipType`** — tenant DB (`membership_types`). Regular (code `11`), Lifetime (`22`),
Board (`33`). This is **what a person registers as**: it drives the membership application
wizard, payments, renewals, approval, lifetime flags. A `members.membership_type_id` FK links a
real `Member` (which wraps a `User`) to its type. Already admin-CRUD-able at
`/admin/membership/types`; already exposed at `GET /api/v1/membership/types`; already the "Select
Type" step (step 1) of the mobile membership application wizard.

**(b) `BoardMember` + `FoundingMember`** — separate tenant tables, **curated showcase lists**.
Manually entered cards (`full_name_en/ne`, `role_title_en/ne` (board only), `photo_path`,
`bio_en/ne`, `order_index`, `publish_status`, `published_at`). **Not** real users, no auth, no
lifecycle. Rendered publicly (`/members` → `MembersDirectory` → `public/members.blade.php`) and as
the module-gated **Board** / **Founding** tabs under tenant admin `/admin/membership/{tab}`.

There is also a `MemberCategory` model (slug + name + `is_active`, linked to membership types via
the `member_category_membership_type` pivot) used by the public/mobile **directory grouping**. It
is seeded/referenced but **not** admin-exposed. The mobile `MembersPage` groups by category; the
web `/members` page groups by membership type (excluding codes `33` and `_DF_`).

### Key code anchors (for implementers)

| Concern | Path |
|---|---|
| Member model | `app/Models/Member.php` |
| MembershipType model | `app/Models/MembershipType.php` |
| BoardMember / FoundingMember models | `app/Models/BoardMember.php`, `app/Models/FoundingMember.php` |
| Board/Founding migrations | `database/migrations/tenant/2025_10_12_014900_create_board_and_vision_tables.php`, `…/2025_10_17_031700_create_founding_members_table.php` |
| Superadmin tenant detail (Livewire) | `app/Livewire/Superadmin/Tenants/TenantDetail.php` |
| Superadmin tenant detail (view, tab strip ~L70-80) | `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` |
| Superadmin route | `routes/superadmin.php` (`GET /superadmin/tenants/{tenant}`) |
| Tenant admin Members page (Livewire) | `app/Livewire/Admin/Membership/MembershipPage.php` (`allowedTabs()`, `switchTab()`) |
| Tenant admin Members view (tab strip ~L1-34) | `resources/views/livewire/admin/membership/membership-page.blade.php` |
| Tenant admin route | `routes/tenant-web.php` (`GET /admin/membership/{tab?}`) |
| Public members | `app/Http/Controllers/Web/PublicMembersController.php`, `app/Services/PublicSite/MembersDirectory.php`, `resources/views/public/members.blade.php` |
| API — members/directory/categories | `app/Http/Controllers/Api/V1/Members/*`, `routes/tenant-api.php` |
| API — membership types | `app/Http/Controllers/Api/V1/Membership/MembershipTypeController.php` |
| Unified registration schema (SSOT) | `config/registration_schema.php` |
| Tenant seeders | `database/seeders/DatabaseSeeder.php`, `MembershipTypeSeeder.php`, `BoardSeeder.php` |
| Tenant provisioning seeder param | `config/tenancy.php` (`seeder_parameters` → `DatabaseSeeder`) |
| Mobile registration wizard | `fewaoms_clients_apps/ncda/lib/features/membership_application/` |
| Mobile membership catalog repo | `…/lib/features/membership/data/membership_catalog_repository.dart` |
| Mobile members directory | `…/lib/features/members/` |
| Mobile reference-data pattern | `…/lib/features/professional/data/http_locations_repository.dart` |

## 3. Locked decisions

1. **Unified registry, per-type mode.** One `member_types` registry; each type has
   `mode ∈ {curated, registration}`.
2. **Full per-type field builder, superadmin-only, per tenant.** Palette includes the existing
   membership fields and document/file fields. Tenant admins never edit the schema — only data.
3. **Replace & migrate** Board/Founding into the registry (seed as the first two types, backfill
   existing rows, retire old tables/tabs **in a later deploy**).
4. **Approach A — extend the existing pipeline.** Registration-mode types reuse the production
   membership pipeline (payments/renewals/approval + unified registration schema) by linking to a
   `membership_type`. Curated types get a lightweight `member_type_entries` table. The live
   members/payment path is touched as little as possible.
5. **Full vertical** delivery via parallel subagents + worktrees + production-level tests, with the
   main agent as orchestrator. Merge/deploy gated on user confirmation (code is already on prod).

### Defaulted (no objection raised)

- Registry config lives in the **tenant DB**, edited from superadmin via `$tenant->run()` (same
  mechanic as the Theme/Menu tabs), **not** central.
- Curated entries may optionally link to a real `Member` (`member_id` nullable) — **off by default**.
- The existing `membership_type` "Board" (code `33`) stays a **registration tier**, distinct from
  the curated **Board** showcase type. They coexist; per-type `public_visible` controls display.
- Feature is **always-on**; visibility is controlled per-type (`is_active`, `public_visible`),
  not by a module gate. (If gating is later wanted, follow the new-module rollout steps:
  `setInstalled` + `<key>.*` permissions + `module_sector` seed.)

## 4. Domain model & glossary

- **Member Type** — a row in `member_types`. Superadmin-defined, per tenant. Has a `mode`.
  - **`curated`** — admin manually enters "cards" (Board, Founding, Advisory, Donors…). Stored in
    `member_type_entries`. Not real users. Public display.
  - **`registration`** — people self-register as this type via web/mobile. Backed by a
    `membership_type` (`member_types.membership_type_id`), reusing the existing application
    pipeline. "Entries" of a registration type = existing `members` filtered by that membership
    type. **No new entries table for registration types.**
- **Field schema** — `member_types.field_schema` (JSON). Built only in superadmin. For curated
  types it defines what the admin enters per entry; for registration types it augments the
  membership application form (extra fields + document requirements) layered on
  `config/registration_schema.php`.
- **Entry** — a curated card in `member_type_entries`.

## 5. Data model (tenant DB)

Two new tenant migrations under `database/migrations/tenant/`. After adding tables, regenerate the
tenant schema dump via `php artisan tenants:dump-schema` (never hand-edit `tenant-schema.sql`).

### `member_types`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `slug` | string, unique | e.g. `board`, `founding`, `advisory` |
| `name_en` | string | |
| `name_ne` | string | |
| `mode` | enum(`curated`,`registration`) | |
| `membership_type_id` | bigint FK → `membership_types`, nullable | non-null ⇔ `mode = registration` |
| `icon` | string, nullable | icon key or uploaded asset path |
| `color_token` | string, nullable | `brand-primary` \| `brand-secondary` \| `brand-accent` \| `brand-neutral` |
| `order_index` | int, default 0 | drag-drop order |
| `is_active` | bool, default true | |
| `public_visible` | bool, default true | show on public site / mobile directory |
| `registration_open` | bool, default false | `mode = registration` only — self-registration toggle |
| `description_en` | text, nullable | |
| `description_ne` | text, nullable | |
| `field_schema` | json | array of field defs (see §6) |
| `created_by`, `updated_by` | bigint FK → `admin_users`, nullable | (superadmin acting in tenant ctx) |
| timestamps | | |

Indexes: unique(`slug`), index(`mode`), index(`is_active`,`public_visible`,`order_index`),
FK `membership_type_id` (nullOnDelete). Eloquent model `app/Models/MemberType.php` (tenant-scoped,
no connection pin); casts `field_schema => array`.

### `member_type_entries` (curated types only)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `member_type_id` | bigint FK → `member_types`, cascadeOnDelete | |
| `values` | json | field values keyed by field `slug` (incl. bilingual values, role_title, bio, file_ids) |
| `photo_path` | string, nullable | primary card image |
| `photo_file_id` | bigint, nullable | reuses private-file authorization (`/files/private/...`) |
| `member_id` | bigint FK → `members`, nullable | optional link to a real member, off by default |
| `order_index` | int, default 0 | |
| `publish_status` | enum(`draft`,`published`,`archived`), default `draft` | matches board/founding |
| `published_at` | timestamp, nullable | |
| `is_active` | bool, default true | |
| `created_by`, `updated_by` | bigint FK → `admin_users`, nullable | |
| timestamps | | |

Indexes: index(`member_type_id`,`publish_status`,`order_index`), index(`member_id`).
Eloquent model `app/Models/MemberTypeEntry.php`; casts `values => array`; `belongsTo` MemberType;
optional `belongsTo` Member.

> **Why two storage paths (the crux of Approach A):** a curated Board card is a name+photo+bio with
> no login; a registered member is a `User` with auth, payments, and a renewal lifecycle. Unifying
> storage would mean bolting auth onto showcase cards or stripping the lifecycle off real members.
> The registry unifies configuration/presentation; data stays in its natural home.

## 6. Field schema & builder

`field_schema` is a JSON array. Each field:

```jsonc
{
  "slug": "role_title",          // stable key; used in entry `values`
  "label_en": "Role / Title",
  "label_ne": "भूमिका / पद",
  "type": "text",                // see palette below
  "required": false,
  "public_visible": true,        // show on public card / directory
  "order": 30,
  "help_en": null, "help_ne": null,
  "options": null,               // for select/multiselect: [{value,label_en,label_ne}]
  "accept": null,                // for file/document: ["pdf","jpg"]; reuses doc-requirement semantics
  "membership_field": null       // for registration types: maps to a config/registration_schema.php field key
}
```

**Palette (reuses the unified registration schema field types):** `bilingual_text` (en/ne),
`text`, `textarea`, `richtext` (Trix, e.g. bio), `number`, `date`, `boolean`, `select`,
`multiselect`, `image` (single), `file` / `document` (required + accepted types; reuses document
requirement + private-file authorization), `location` (province → district → local-level cascade).
The existing membership fields and document fields appear as **ready-made palette items**.

**Builder UI** — drag-drop list, add field from palette, per-field config panel, reorder. Lives in
the superadmin Member Types tab (§7). Validation: unique field `slug` per type; required-field
sanity; for registration types, `membership_field` must resolve against the registration schema.

**Seeded schemas (the two migrated types):**

- **Board** (`curated`): `name_en`, `name_ne`, `role_title_en`, `role_title_ne`, `photo` (image),
  `bio_en` (richtext), `bio_ne` (richtext), `order`, `publish_status`.
- **Founding** (`curated`): `name_en`, `name_ne`, `photo` (image), `bio_en` (richtext),
  `bio_ne` (richtext), `order`, `publish_status`. (No role_title — matches today.)

## 7. Superadmin UI — "Member Types" tab on tenant detail

Add a tab **after "Settings"** (alongside "Legal") in
`app/Livewire/Superadmin/Tenants/TenantDetail.php` + its view. Follow the established lazy-load
pattern: add `member-types` to the allowed-tabs whitelist and the `@foreach` tab strip; implement
`loadMemberTypesTab()` and lazy-load on `switchTab('member-types')`. **Data is read/written in the
tenant DB** via `$this->tenant->run(fn () => …)` (the Theme/Menu mechanic), wrapped in try/catch
that surfaces a "could not access tenant database" message.

Tab content: list of member types (drag-drop `order_index`), Add / Edit / Delete, Activate toggle.
Per-type editor: identity (`name_en/ne`, `slug`, `icon`, `color_token`, `description_en/ne`),
`mode`, `public_visible`; for `mode = registration`: choose/create the backing membership type and
its payment/approval settings (reuse existing membership-type config), plus `registration_open`;
and the **field builder** (§6). Save persists `member_types` (incl. `field_schema`) in tenant ctx.

Extract the editor + builder into a dedicated Livewire component (e.g.
`App\Livewire\Superadmin\Tenants\MemberTypes\*`) rather than growing `TenantDetail` further — that
file is already large.

## 8. Tenant admin UI — Members section

In `MembershipPage`, replace the flat tab row for "other types" with: keep core tabs
(**Members**, **Membership Requests**, **Membership Types**, **Registered**) and add a
**"Member Types ▾" dropdown** listing every configured `member_types` row (label = localized name,
ordered by `order_index`; gated by `is_active`). Retire the hardcoded **Board** / **Founding** tabs
(their data now lives in the registry).

- Select a **curated** type → entries CRUD table (add/edit/delete using that type's `field_schema`;
  `publish_status`; drag-drop reorder; image/file upload via existing private-file flow). New
  Livewire component `App\Livewire\Admin\MemberTypes\EntryTable` + `EntryForm` (schema-driven).
- Select a **registration** type → the existing member table filtered to that membership type
  (reuse `admin.membership.member-table` with a `membership_type_id` scope).

Tenant admin manages **data only**; the schema is read-only here (defined in superadmin).
Follow tenant-admin design tokens (`text-text`, `border-border`, `bg-brand-primary`, sharp edges,
no `dark:`).

## 9. Public site

Replace the hardcoded board/founding sections in `MembersDirectory` + `public/members.blade.php`
with **dynamic iteration over `public_visible` member types** ordered by `order_index`:

- **curated** type → render `member_type_entries` (published only) as cards, showing the fields
  flagged `public_visible` in the schema;
- **registration** type → render its members as today (the existing membership-type grouping).

Add a **type dropdown / nav** (the "dropdown for member tabs"). Public pages have **no Alpine** —
use server-rendered sections with anchor nav + vanilla JS and `data-*` attributes; do not rely on
`x-data`. Build absolute tenant URLs via `CanonicalHost::hostFor()` where needed.

## 10. API (v1, tenant)

New/extended endpoints (envelope: `ApiResponse::success($data,$meta)`; lists use `data.items` +
`meta`):

- `GET /api/v1/member-types` — active + `public_visible` types: `{id, slug, name, mode, icon,
  color_token, order_index, registration_open, has_schema}` (+ `field_schema` for registration
  types, or a dedicated schema endpoint below).
- `GET /api/v1/member-types/{slug}/entries` — paginated curated entries for directory display
  (published, ordered), returning only `public_visible` field values + resolved photo URL.
- `GET /api/v1/member-types/{slug}/registration-schema` *(or extend
  `/api/v1/membership/application/schema`)* — per-type registration field schema incl. document
  requirements, for the mobile/web registration form.
- **Registration submission reuses** the existing `POST /api/v1/membership/application`
  (with the resolved `membership_type_id`). No new submission pipeline.

Update `ApiEndpointDescriptionsSeeder` in the **same commit** as any endpoint add/change/remove
(mandatory). Tenant-API feature tests 404 locally — verify via service-level tests or live curl on
`ncda.fewaoms.com`.

## 11. Mobile app (NCDA Flutter)

`fewaoms_clients_apps/ncda` (the deployed client app — build features here, not in `fewaoms/app`).

- **Registration wizard** (`features/membership_application/`): the "Select Type" step lists
  registration-mode member types (from `/api/v1/member-types`, filtered to `mode=registration` +
  `registration_open`); the existing fields + documents steps render the **per-type schema**
  (`/registration-schema`) dynamically. Reuse the `data.items → model` repository pattern
  (`membership_catalog_repository.dart` as the template; locations repo as the cascade reference).
- **Directory** (`features/members/`): member-type tabs/dropdown from `/api/v1/member-types`;
  curated types show entry cards (`/{slug}/entries`), registration types show members.
- Release: production flavor APK (dev flavor Firebase is broken); release signing needs
  `key.properties` + `temp-release.jks` (gitignored) — build from a properly provisioned checkout.

## 12. Migration & data backfill (production safety — code is live)

1. **Schema migrations** (tenant): create `member_types` + `member_type_entries`.
2. **Backfill** (tenant-aware migration or `artisan` command run across all tenants): for each
   tenant, upsert the **Board** + **Founding** member types (with seeded `field_schema`, §6), then
   copy `board_members` / `founding_members` rows → `member_type_entries` preserving
   `photo_path`/`photo_file_id`, `publish_status`, `published_at`, `order_index`, bilingual
   name/role/bio into `values`. Idempotent (upsert by `slug`; skip already-migrated entries).
3. **Verify** the registry path live (admin + public + API) on a real tenant
   (`ncda.fewaoms.com`) before retiring anything.
4. **Retire in a *separate later deploy*** (defense-in-depth): remove the hardcoded Board/Founding
   tabs/sections/components, then a final migration drops `board_members` / `founding_members`.
   Before dropping the relations, `grep` all consumers (3 prior cascading 500s came from skipping
   this).
5. After schema lands, regenerate `tenant-schema.sql` via `php artisan tenants:dump-schema`.

## 13. Seeders & new-tenant provisioning

New tenant-scoped `MemberTypeSeeder` (registered in `DatabaseSeeder`) seeds the Board + Founding
types with their schemas (and, in local/testing only, sample entries — folding in / replacing
`BoardSeeder`). New tenants get the two types automatically via
`tenants:seed --class=DatabaseSeeder`. Existing tenants are covered by the §12 backfill (the deploy
auto-runs migrations + permissions, **not** arbitrary seeders).

## 14. Permissions / module gating

Feature is always-on; visibility per-type. Add `member_types.*` permissions
(view/create/update/delete + manage entries) seeded via `RolesAndPermissionsSeeder` so tenant admin
roles can manage entries while schema editing stays superadmin-only. No `module_sector` change
needed unless we later decide to gate it.

## 15. Testing strategy (production-level)

- **Data/model:** `member_types` + `member_type_entries` CRUD; `field_schema` cast + validation;
  curated entry value persistence; optional `member_id` link.
- **Superadmin (tenant ctx):** create/edit/delete a type via `$tenant->run()`; field-builder
  validation (unique slug, registration `membership_field` resolves); persistence round-trip.
- **Tenant admin:** dropdown lists active types; curated entry CRUD honors schema + publish status;
  registration type lists the right members.
- **Registration regression (critical):** registering as a new registration-mode type flows
  through the **existing** membership application/payment/renewal/approval unchanged; existing
  Regular/Lifetime registration + payments untouched.
- **Public:** dynamic sections render published curated entries + registration members; respects
  `public_visible` at type and field level; no-Alpine interactivity works.
- **API:** member-types list/entries/registration-schema (service-level given tenant-API
  404-locally); envelope shape; `ApiEndpointDescriptionsSeeder` in sync.
- **Migration correctness:** board/founding → entries with zero data loss (counts + field parity);
  idempotent re-run.
- **Mobile:** repo/model tests for member-types + entries + registration-schema; widget tests for
  the dynamic Select-Type step, schema-driven fields, and directory tabs.

## 16. Open questions — confirm during Wave 0 (research), not blockers

1. **Registration-type custom field values:** exactly where the membership application persists
   submitted field values today (member profile fields vs a dedicated table). The field builder for
   registration types must write/read through that existing mechanism — Wave 0 maps it before the
   builder is wired for registration mode.
2. **`MemberCategory` vs `member_types`:** confirm whether the public/mobile directory grouping
   should migrate onto `member_types` or keep `member_categories` as a parallel grouping. Default:
   leave `member_categories` as-is for now; `member_types` is the new presentation driver. Revisit
   if it causes duplicate tabs.
3. **Icon source:** icon key set vs uploaded asset — pick during the superadmin UI build.

## 17. Execution plan (orchestrated, dependency-ordered)

Detailed task breakdown is produced by the writing-plans step; high-level waves:

- **Wave 0 — research + foundation (sequential gate):** code-explorer pins §16.1 (membership field
  storage) + the exact superadmin tab/persistence + public render seams; then the data-model agent
  lands `member_types` + `member_type_entries` migrations, models, `MemberTypeSeeder`, schema dump.
  Everything else depends on this.
- **Wave 1 — parallel worktrees:** (a) superadmin tab + field builder; (b) tenant-admin dropdown +
  curated entry CRUD; (c) public rendering + API endpoints (+ `ApiEndpointDescriptionsSeeder`).
- **Wave 2 — mobile:** registration (dynamic Select-Type + schema-driven fields) + directory tabs.
- **Wave 3 — backfill + verified retirement:** run the tenant backfill, verify live, then the
  separate deploy that drops `board_members`/`founding_members` and removes dead code.
- Each wave: adversarial **review agent** on the diff before merge; **browser**/**emulator**
  verification; **PR → merge → ff-deploy** gate (user confirms before prod). Branch-verify +
  explicit-path staging on every commit; stage only the paths a task owns.

## 18. Out of scope (YAGNI)

- Rebuilding registration/payment/renewal (Approach A reuses it).
- Per-tenant-admin schema editing (superadmin-only by decision).
- Migrating `member_categories` away in this effort (see §16.2).
- A general-purpose form engine beyond the field palette in §6 (Form Generator stays separate).
