# Medicines Module — Design Spec

**Date**: 2026-05-15
**Branch**: `feature/medicines` (worktree at `web-medicines/`, branched from `origin/production` @ `ac526da`)
**Sector**: medical / pharmacy
**Module key**: `medicines`
**Status**: design approved by user; pending spec review then implementation plan

---

## 1. Purpose

Per-tenant master catalog of medicines with a three-level hierarchy:

```
Company ─< Medicine >─ Generic
                       └─ Therapeutic ── Systemic (tree)
                       └─< Indication (M:N, with indication/contra-indication type)
```

A Medicine is a brand product made by one Company, containing one Generic. The Generic carries the clinical detail (doses, side-effects, mode of action) and links into a medical-classification hierarchy (therapeutic class → body-system).

Three surfaces consume this data:

1. **Tenant admin (web, Livewire)** — full CRUD on all entities + CSV import.
2. **Mobile app (authenticated API)** — read-only browse, search, detail.
3. **Front website (server-rendered Blade, no API)** — read-only browse, search, detail.

Plus integration: ADR and Recall report forms gain an autocomplete picker backed by this catalog, retaining the existing free-text drug-name field as a fallback.

### Out of scope for v1

- Member contributions / moderation queue
- Images (company logo, medicine photo)
- Pricing, inventory, stock ledger, dispensing
- Prescription / e-prescription workflow
- Drug-interaction engine
- Combination drugs (Medicine ↔ Generic is 1:N, not M:N)
- Central master catalog shared across tenants

---

## 2. Schema (9 tenant tables)

All tables live in the tenant connection. Migrations land under `database/migrations/tenant/`.

### 2.1 `companies`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `name` | varchar(255) | |
| `slug` | varchar(255) unique | auto-generated from name |
| `country` | varchar(2) nullable | ISO-2 from existing country picker |
| `is_active` | boolean default true | |
| `created_at`, `updated_at` | timestamps | |
| `deleted_at` | timestamp nullable | soft-delete |

Indexes: `slug` (unique), `is_active`, full-text on `name`.

### 2.2 `systemics` (self-referencing tree)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `name` | varchar(255) | e.g. "Cardiovascular system" |
| `slug` | varchar(255) unique | |
| `parent_id` | foreignId nullable → `systemics.id` | restrict on delete |
| `is_active` | boolean default true | |
| `sort_order` | integer default 0 | |
| `created_at`, `updated_at` | timestamps | |
| `deleted_at` | timestamp nullable | |

Indexes: `slug` (unique), `parent_id`, composite `(parent_id, sort_order)`.

### 2.3 `therapeutics`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `name` | varchar(255) | e.g. "Beta-blockers" |
| `slug` | varchar(255) unique | |
| `systemic_id` | foreignId → `systemics.id` | restrict on delete |
| `is_active` | boolean default true | |
| `sort_order` | integer default 0 | |
| `created_at`, `updated_at` | timestamps | |
| `deleted_at` | timestamp nullable | |

Indexes: `slug` (unique), composite `(systemic_id, sort_order)`.

### 2.4 `indications`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `name` | varchar(255) | e.g. "Hypertension" |
| `slug` | varchar(255) unique | |
| `is_active` | boolean default true | |
| `created_at`, `updated_at` | timestamps | |
| `deleted_at` | timestamp nullable | |

Indexes: `slug` (unique), full-text on `name`.

### 2.5 `generics`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `name` | varchar(255) unique | e.g. "Paracetamol" |
| `slug` | varchar(255) unique | |
| `therapeutic_id` | foreignId nullable → `therapeutics.id` | set null on delete |
| `description` | text nullable | short blurb |
| `adult_dose` | text nullable | |
| `child_dose` | text nullable | |
| `renal_dose` | text nullable | |
| `side_effects` | text nullable | |
| `precautions` | text nullable | |
| `administration` | text nullable | |
| `mode_of_action` | text nullable | |
| `is_active` | boolean default true | |
| `created_at`, `updated_at` | timestamps | |
| `deleted_at` | timestamp nullable | |

Indexes: `name` (unique), `slug` (unique), `therapeutic_id`, full-text on `name`.

### 2.6 `generic_indication` (M:N pivot)

| Column | Type | Notes |
|---|---|---|
| `generic_id` | foreignId → `generics.id` | cascade on delete |
| `indication_id` | foreignId → `indications.id` | cascade on delete |
| `type` | enum('indication', 'contra_indication') | default 'indication' |

Indexes: composite unique `(generic_id, indication_id, type)`.

### 2.7 `medicine_forms` (lookup)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `name` | varchar(100) | e.g. "Tablet", "Syrup", "Injection" |
| `slug` | varchar(100) unique | |
| `is_active` | boolean default true | |
| `sort_order` | integer default 0 | |
| `created_at`, `updated_at` | timestamps | |

Seeded with: Tablet, Capsule, Syrup, Suspension, Injection, Cream, Ointment, Drops, Inhaler, Spray.

### 2.8 `pack_sizes` (lookup)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `label` | varchar(100) | e.g. "10x10 strips", "100 ml bottle" |
| `is_active` | boolean default true | |
| `sort_order` | integer default 0 | |
| `created_at`, `updated_at` | timestamps | |

Not seeded — admin-defined per tenant.

### 2.9 `medicines`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `name` | varchar(255) | brand name, e.g. "Crocin" |
| `slug` | varchar(255) unique | |
| `strength` | varchar(100) | e.g. "500mg", "250mg/5ml" |
| `description` | text nullable | |
| `form_id` | foreignId → `medicine_forms.id` | restrict |
| `pack_size_id` | foreignId → `pack_sizes.id` | restrict |
| `company_id` | foreignId → `companies.id` | restrict |
| `generic_id` | foreignId → `generics.id` | restrict |
| `is_active` | boolean default true | |
| `sort_order` | integer default 0 | |
| `created_at`, `updated_at` | timestamps | |
| `deleted_at` | timestamp nullable | |

Indexes: `slug` (unique), composite `(company_id, is_active)`, composite `(generic_id, is_active)`, composite `(form_id, is_active)`, full-text on `name`.

### 2.10 ADR / Recall integration columns (additive migration)

| Table | Column | Notes |
|---|---|---|
| `adr_reports` | `medicine_id` bigint unsigned nullable, FK → `medicines.id` | set null on delete; free-text `drug_name` column retained |
| `recall_reports` | `medicine_id` bigint unsigned nullable, FK → `medicines.id` | set null on delete; free-text product field retained |

Indexes: `(medicine_id)` on each.

---

## 3. Module registration & gating

### 3.1 Registry entry

Add to existing module registry (location to confirm at impl — likely `config/modules.php` or `database/seeders/ModuleRegistrySeeder`):

```php
'medicines' => [
    'key'         => 'medicines',
    'name'        => 'Medicines Catalog',
    'sector'      => ['medical', 'pharmacy'],
    'description' => 'Companies → Generics → Medicines with clinical classification',
    'permissions' => ['medicines.manage', 'medicines.import'],
    'routes'      => [
        'admin' => 'admin.medicines.index',
    ],
],
```

### 3.2 Middleware stack

- Admin web: `Route::middleware(['module:medicines'])->prefix('admin/medicines')` + per-route `admin.permission:medicines.manage` (or `medicines.import` for CSV routes).
- Mobile API: `Route::middleware(['auth:sanctum', 'module:medicines'])` for the whole `medicines` group.
- Front website: `Route::middleware(['module:medicines'])` (no auth) for the `/medicines*` public group. If the module is disabled for the tenant, all paths return 404.

### 3.3 Plan gate

Tenants without an active subscription currently get a 403 from `CheckModuleEnabled` for all module-gated routes (known bug, see `project_plan_gate_unbilled`). For v1, `medicines` is **plan-gated** — same as Training and Loans. Document in module-registry description so superadmin knows.

### 3.4 Permissions

- `medicines.manage` — view + create + edit + delete on all entities. Required for all admin Livewire routes.
- `medicines.import` — additional permission for CSV bulk import. A junior admin can have `manage` but not `import`.

Seeded in `database/seeders/tenant/AdminRolePermissionSeeder.php` and assigned to default admin role.

---

## 4. Admin web (Livewire)

### 4.1 Route table

Livewire classes live under `app/Livewire/Admin/Medicines/` (production convention — confirmed against `App\Livewire\Admin\Training\*` and `App\Livewire\Admin\Adr\*`). All routes under `admin/medicines/`, wrapped by `module:medicines`:

| Path | Component (`App\Livewire\Admin\Medicines\…`) | Permission |
|---|---|---|
| `/` | `MedicineTable` | `medicines.manage` |
| `/create`, `/{id}/edit` | `MedicineForm` | `medicines.manage` |
| `/generics` | `GenericTable` | `medicines.manage` |
| `/generics/create`, `/generics/{id}/edit` | `GenericForm` | `medicines.manage` |
| `/companies` | `CompanyTable` | `medicines.manage` |
| `/companies/create`, `/companies/{id}/edit` | `CompanyForm` | `medicines.manage` |
| `/systemics` | `SystemicTable` | `medicines.manage` |
| `/systemics/create`, `/systemics/{id}/edit` | `SystemicForm` | `medicines.manage` |
| `/therapeutics` | `TherapeuticTable` | `medicines.manage` |
| `/therapeutics/create`, `/therapeutics/{id}/edit` | `TherapeuticForm` | `medicines.manage` |
| `/indications` | `IndicationTable` | `medicines.manage` |
| `/indications/create`, `/indications/{id}/edit` | `IndicationForm` | `medicines.manage` |
| `/forms` | `MedicineFormLookupTable` | `medicines.manage` |
| `/pack-sizes` | `PackSizeTable` | `medicines.manage` |
| `/import` | `ImportWizard` | `medicines.import` |

The `/` landing route renders a tabbed shell: Medicines (default), Generics, Companies, Classification (Systemics / Therapeutics / Indications), Lookups (Forms / Pack-sizes), Import. Each tab is a deep-link to the corresponding component.

### 4.2 Service layer

`app/Services/Medicines/`:

| File | Purpose |
|---|---|
| `CompanyService.php` | CRUD + slug generation + uniqueness checks |
| `GenericService.php` | CRUD + sync `generic_indication` pivot with type-aware diff |
| `MedicineService.php` | CRUD + active-FK validation (company + generic + form + pack_size must be active) |
| `SystemicService.php`, `TherapeuticService.php`, `IndicationService.php` | CRUD on lookups |
| `MedicineSearchService.php` | Autocomplete/search used by both API and ADR/Recall admin pickers |
| `MedicineImportService.php` | Parse → validate → dry-run → commit for the 3 importers |

### 4.3 Form / table conventions

Lifted from `app/Livewire/Admin/Training/`:

- Tables: server-side filtered Livewire with `wire:model.live.debounce.300ms` on search; column sorting via query string.
- Forms: `$rules` property, validation in `save()` method, delegate persistence to service class.
- Soft-delete: row Delete action confirms then soft-deletes; trashed view via `?trashed=1`.
- Styling: theme tokens (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`); sharp edges; no `dark:` variants.
- Country picker: reuse existing `<x-country-select>` (or equivalent) — confirm exact component name at impl.

---

## 5. Mobile API

All endpoints under `/api/v1/medicines/`, all wrapped by `auth:sanctum` + `module:medicines`.

### 5.1 Endpoint table

| Method | Path | Returns |
|---|---|---|
| GET | `/api/v1/medicines/meta` | `{ forms[], pack_sizes[], therapeutics[] (with systemic_name), top_companies[] }`. Cached 5 min in `Cache::tags(['medicines-meta', "tenant:{id}"])`. |
| GET | `/api/v1/medicines` | Paginated medicines. Query: `q`, `company_id`, `generic_id`, `form_id`, `therapeutic_id`, `cursor`. Default 20/page. |
| GET | `/api/v1/medicines/search` | Autocomplete. `q` required (min 2 chars). Capped at 20 results. Ranking: prefix-match > word-start > contains. |
| GET | `/api/v1/medicines/{slug}` | Full medicine detail (eager loads company, generic + therapeutic + systemic, form, pack_size). |
| GET | `/api/v1/medicines/generics` | Paginated generics. Query: `q`, `therapeutic_id`, `systemic_id`, `cursor`. |
| GET | `/api/v1/medicines/generics/{slug}` | Generic detail with indications grouped by type, therapeutic + systemic, top 10 linked medicines. |
| GET | `/api/v1/medicines/companies` | Paginated companies. Query: `q`, `country`, `cursor`. |
| GET | `/api/v1/medicines/companies/{slug}` | Company detail with medicine count + top 10 linked medicines. |

### 5.2 Response envelope

Per `reference_api_envelope` memory: every response uses `ApiResponse::success($data, $meta)`.

- List: `data.items[]` + `meta.cursors{next, prev}`.
- Single resource: `Resource->resolve()` (not `Resource::make()`).

### 5.3 JsonResources

`app/Http/Resources/Medicines/`:

- `MedicineResource` (list-level: id, name, slug, strength, form_name, company_name, generic_name, is_active)
- `MedicineDetailResource` (extends list + description, pack_size_label, company, generic, generic.therapeutic, generic.therapeutic.systemic)
- `GenericResource`, `GenericDetailResource` (detail includes clinical fields, indications grouped by type, therapeutic + systemic, top 10 medicines)
- `CompanyResource`, `CompanyDetailResource` (detail includes medicine_count, top 10 medicines)
- `IndicationResource`, `TherapeuticResource`, `SystemicResource`, `MedicineFormResource`, `PackSizeResource` (lookup-light)

### 5.4 ApiEndpointDescriptionsSeeder sync

Per `feedback_api_tester_sync` memory: every endpoint addition must update `ApiEndpointDescriptionsSeeder` in the same commit. All 8 new endpoints get entries with auth requirements, query/path params, sample response, module requirement.

---

## 6. Front website (Blade, no API)

Server-rendered under `routes/tenant-web.php` public section, wrapped by `module:medicines`:

| Path | Controller method | Purpose |
|---|---|---|
| `/medicines` | `MedicinesPageController@index` | Browse/search list. GET form: `q`, `form_id`, `therapeutic_id`. Server-side pagination (15/page). |
| `/medicines/{slug}` | `MedicinesPageController@show` | Medicine detail page. |
| `/medicines/generics/{slug}` | `MedicinesPageController@generic` | Generic detail with all its medicines. |
| `/medicines/companies/{slug}` | `MedicinesPageController@company` | Company profile with its medicines. |

Front-site queries Eloquent models directly — no API hop. Views under `resources/views/frontend/medicines/`. Reuse existing front-site layout shell. SEO: each detail page renders `<title>`, `<meta description>`, and breadcrumb structured data.

---

## 7. ADR / Recall integration

### 7.1 Admin Livewire forms

- Add typeahead field to the ADR admin report Livewire components under `app/Livewire/Admin/Adr/` (and the equivalent Recall components under `app/Livewire/Admin/Recall/` — exact class names confirmed at impl).
- Typeahead is bound to `medicine_id` (nullable). Suggestions fetched by calling `MedicineSearchService::search($q)` directly server-side (Livewire round trip, no public API call).
- Existing free-text `drug_name` field stays. UX: when the user picks a suggestion, the free-text field auto-fills with the medicine's name + strength but stays editable.

### 7.2 Mobile API forms

The mobile ADR / Recall report forms call `/api/v1/medicines/search` (already authenticated and module-gated) for the typeahead. Submit payload carries both `medicine_id` (preferred) and `drug_name` (always).

### 7.3 Backwards compatibility

- `medicine_id` is **nullable** on both tables — existing rows untouched.
- Reports can carry medicine_id without drug_name OR drug_name without medicine_id OR both.
- Display logic: if `medicine_id` present, show linked medicine card; otherwise fall back to `drug_name` text.

---

## 8. CSV import

Wizard component `AdminMedicineImport` with three tabs (Companies / Generics / Medicines). Each tab is an independent importer.

### 8.1 Per-importer flow

1. **Upload** CSV (max 5 MB, 5000 rows hard cap for v1). Stored at `storage/app/tenant/medicines-imports/{tenant_id}/{uuid}.csv`, auto-cleaned after 24 h by a scheduled job.
2. **Parse** with `league/csv`. Map headers to fields. Reject if required headers missing.
3. **Validate** every row via Laravel `Validator`. Build preview state in `cache()` keyed by upload UUID, TTL 5 min.
4. **Preview** UI shows first 100 rows marked ✓ valid / ✗ errors, with summary count. Buttons: `Download error rows CSV`, `Commit valid rows`, `Cancel`.
5. **Commit** inserts in a single transaction batched 500/chunk; skips invalid rows; logs summary.
6. **Result** page: "1,247 inserted, 53 skipped (download error CSV)".

### 8.2 CSV header contracts

**Companies CSV**: `name, country, is_active`
**Generics CSV**: `name, therapeutic_name, description, adult_dose, child_dose, renal_dose, side_effects, precautions, administration, mode_of_action, is_active`
**Medicines CSV**: `name, strength, description, form_name, pack_size_label, company_name, generic_name, is_active`

Lookup columns resolve by exact-match (case-insensitive) to existing rows. Two classes:

- **Required lookups** (Medicines CSV: `company_name`, `generic_name`, `form_name`, `pack_size_label`): blank or unmatched → row marked invalid with reason "company 'Foo' not found".
- **Optional lookup** (Generics CSV: `therapeutic_name`): blank is valid (sets `therapeutic_id = null`). Non-blank but unmatched → row marked invalid.

### 8.3 Templates

Each tab has a `Download template CSV` button that returns a header-only file with the contract above. Saves admins from guessing column names.

---

## 9. Testing strategy (target < 5 minutes total)

Feature tests only — no Livewire UI tests in v1, no Dusk, no perf tests.

| File | Test count | Coverage |
|---|---|---|
| `tests/Feature/Medicines/Api/MedicinesApiTest.php` | 8 | list shape, cursor pagination, search ranking, filter by company/generic/form, 404 on bad slug, auth required, module gate, envelope shape |
| `tests/Feature/Medicines/Api/GenericsApiTest.php` | 5 | list, filter by therapeutic/systemic, detail loads indications+therapeutic+systemic, contra-indication grouping, slug 404 |
| `tests/Feature/Medicines/Api/CompaniesApiTest.php` | 3 | list, detail, country filter |
| `tests/Feature/Medicines/Api/MedicineMetaTest.php` | 2 | meta returns lookups, cached on second call |
| `tests/Feature/Medicines/CsvImportTest.php` | 4 | happy commit, mixed valid+invalid (skip bad rows), bad headers rejected, transaction rollback on commit failure |
| `tests/Feature/Medicines/Integration/AdrPickerTest.php` | 2 | `MedicineSearchService::search()` ranking; ADR report stores `medicine_id` alongside free-text `drug_name` |

**Total: 24 tests, ~2 minutes wall-clock** at ~50 ms each on the in-memory test tenant DB via existing `RefreshTenantDatabase` trait.

Test middleware bypass: per `reference_api_envelope` memory, tenant API tests must `withoutMiddleware` for central-domain guards.

**Skipped on purpose for v1**:
- Livewire component tests (admin UI verified manually before merge)
- Browser / Dusk
- Front-website route tests
- Load / perf

**Post-deploy smoke**: hit each of the 8 endpoints via the existing API tester seeder entry; expect 200 + correct envelope shape on a fresh test tenant.

---

## 10. Parallel-branch isolation

Multiple feature branches are active in parallel (`feature/professionals`, `feature/business-directory-admin-create`, `feature/loans`, etc.). Commits on this branch must not include WIP from any other branch.

### 10.1 Physical isolation — git worktree

```bash
# Already executed for this session:
git -C web fetch origin
git -C web worktree add -b feature/medicines ../../web-medicines origin/production
# All edits happen in web-medicines/, never in web/.
```

The main `web/` checkout and existing worktrees stay on their own branches. No cross-contamination at the filesystem level.

### 10.2 Commit hygiene

- **Never** `git add -A` / `git add .` / `git commit -am` (per `feedback_parallel_branch_commit_hygiene`).
- Always stage explicit paths.
- After every commit: `git show --stat HEAD` to verify only intended files.
- Before push: `git diff origin/production...HEAD --stat` to audit the full branch surface.
- Commit-message convention: `feat(medicines): <subject>` so the module is identifiable in `git log`.

### 10.3 Merge

`gh pr create --base main` from `feature/medicines`. Squash-merge. Then `git worktree remove ../../web-medicines`.

---

## 11. Build sequence (high-level)

Detailed phase-by-phase tasks belong in the implementation plan. Skeleton:

1. **Foundation**: 9 migrations, models with relationships, seeders for `medicine_forms`, factory classes, module-registry entry, permissions seeded.
2. **Service layer**: `CompanyService`, `GenericService`, `MedicineService`, lookup services, `MedicineSearchService`.
3. **Admin Livewire**: tables and forms for each entity, tabbed landing page.
4. **Mobile API**: controllers, resources, routes, `ApiEndpointDescriptionsSeeder` update.
5. **Front website**: controller + Blade views + public routes.
6. **CSV import**: `MedicineImportService` + `AdminMedicineImport` Livewire wizard + template downloads.
7. **ADR / Recall integration**: additive migration for `medicine_id` columns + typeahead field on admin and mobile forms.
8. **Tests**: 24 feature tests across 6 files.
9. **Smoke + PR**: post-deploy smoke through API tester; open PR base `main`.

---

## 12. Open items to confirm during implementation

These are details that don't change the design but need a one-line confirmation from existing code:

- ✅ **Module registry location**: `config/modules.php` (confirmed) + `database/seeders/ModuleSectorSeeder.php` for sector mapping.
- ✅ **Livewire namespace**: `App\Livewire\Admin\Medicines\` (confirmed against Training/ADR/Loans).
- **Country picker**: no existing `<x-country-select>` Blade component found — at impl, either add one (preferred) or use a plain `<select>` populated from a country-list helper. Either way it's a 1-component decision, not a design change.
- **`RefreshTenantDatabase` trait**: confirm it exists in `tests/Concerns/` or equivalent; if not, scaffold during the test step.
- **Front-site layout shell**: confirm the exact Blade layout name (`layouts/frontend.blade.php` or similar) by looking at existing public pages.
- **CSV-import helper**: confirm whether any existing import service can be extended; otherwise `MedicineImportService` is the first.

None of the above blocks design approval.
