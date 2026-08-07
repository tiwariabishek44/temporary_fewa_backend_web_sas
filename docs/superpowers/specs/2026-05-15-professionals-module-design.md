# Professionals Module — Design Spec

**Date:** 2026-05-15
**Module key:** `professionals`
**Branch:** `feature/professionals` (based on `origin/production` at `ac526da`)
**Sector:** new `healthcare` sector

## Purpose

A tenant-scoped registry of **licensed individuals** (pharmacists, doctors, nurses, lab technicians, pharmacy assistants, etc.) for healthcare/pharmacy-sector tenants. Distinct from `members` (organizations) — a professional is a single human with credentials. Optionally linked to a registered mobile-app user (`users.id`) so the user can self-apply, view their own record, and edit it while it is pending or rejected.

## Scope (in)

- New `healthcare` sector with module attachments.
- Admin-configurable **professional categories** (per-tenant).
- **Hybrid field model**: fixed core columns for searchable/indexable fields + admin-defined extras per category stored in a single `custom_fields` JSON column.
- **Simplified approve/reject lifecycle** — no expiry, no renewal cron.
- Tenant admin Livewire UI (list, create, edit, approve/reject, manage categories + fields).
- Mobile API: self-registration (`apply`), `me` (read), `me` (patch); public directory list + show; categories index.
- Public website page (`/professionals`) on the tenant subdomain.
- Fast test suite (~14 tests, target <8s) — feature + unit only, no goldens, no browser, no end-to-end mobile.

## Scope (out)

- License expiry tracking, renewal cycles, expiry-reminder jobs.
- Multi-organization affiliation pivots (a professional cannot be linked to multiple `members`).
- Professional-issued certificates and ID cards (existing `certificates` / `id_cards` modules already cover member-issued ones; professional credentials live as documents in `custom_fields` only).
- Background-check workflows, peer endorsements, reviews/ratings.
- Mobile push notifications beyond the standard "your application was approved/rejected" `NotificationDispatcher` flow.
- Filtering by JSON `custom_fields` in SQL — only fixed columns are filterable server-side.

## Architecture

### 1. Module wiring

**New `Sector` row:**
- `key = healthcare`
- `name = Healthcare`
- Modules attached via the `module_sector` pivot (canonical source per the multi-tenant doc): the new `professionals` module plus the standard reusable set (`cms_pages`, `app_slider`, `media_gallery`, `members`, `certificates`, `training`, `chats`, `admin_mailbox`, `events`, `payments`).

**`config/modules.php` entry:**

```php
'professionals' => [
    'name' => 'Professionals',
    'description' => 'Licensed individual registry — pharmacists, doctors, nurses, lab techs.',
    'icon' => 'identification',
    'color' => 'emerald',
    'category' => 'People',
    'default_sectors' => ['healthcare'],
    'default_install' => true,
    'plan_capability' => 'people',
],
```

**Permissions** (seeded into `admin_permissions`):
- `professionals.view` — read-only access to admin pages.
- `professionals.manage` — create/edit/delete professionals + categories + field definitions.
- `professionals.approve` — approve/reject pending applications.

### 2. Database schema (4 migrations)

#### 2.1 `2026_05_15_000001_create_healthcare_sector.php`
Data-only migration: inserts a `sectors` row with `key=healthcare`, `name=Healthcare`. Attaches the modules listed above via `module_sector` pivot rows. Reversible by deleting the sector row + cascading pivot rows.

#### 2.2 `2026_05_15_000002_create_professional_categories_table.php`
```
id                bigint pk
key               string  unique  (e.g., 'pharmacist', 'doctor')
name              string          (display name)
description       text    nullable
position          unsignedSmallInt default 0
is_active         bool             default true
created_at, updated_at
```

#### 2.3 `2026_05_15_000003_create_professional_field_definitions_table.php`
```
id                bigint pk
category_id       fk -> professional_categories (cascade on delete)
key               string  (machine key, slug-cased)
label             string  (display label)
type              enum    ('text','textarea','number','date','select','multiselect','file','image')
options           json    nullable  (for select/multiselect: array of {value,label})
required          bool    default false
position          unsignedSmallInt default 0
public_visible    bool    default true   (shown on public profile + directory show)
created_at, updated_at

unique(category_id, key)
```

#### 2.4 `2026_05_15_000004_create_professionals_table.php`
```
id                       bigint pk
category_id              fk -> professional_categories  (restrict on delete)
user_id                  fk -> users  nullable, unique  (one professional per user)
status                   enum('pending','approved','rejected') default 'pending'

full_name                string
email                    string
phone                    string  nullable
license_number           string
photo_path               string  nullable

address                  string  nullable
city                     string  nullable
district                 string  nullable

custom_fields            json    nullable    (admin-defined extras keyed by field_definitions.key)

rejection_reason         text    nullable
approved_at              timestamp nullable
approved_by              fk -> admin_users  nullable

created_at, updated_at, deleted_at

indexes:
  (status)
  (category_id, status)
  (email)
  (license_number)
  (city)
  fulltext(full_name)
```

### 3. Backend layer

**Models** (`app/Models/`):
- `Professional` — relations: `category()`, `user()`, `approver()`. Casts: `custom_fields` as `array`, `approved_at` as `datetime`. Scopes: `approved()`, `pending()`, `byCategory($id)`, `search($q)`.
- `ProfessionalCategory` — relations: `fieldDefinitions()`, `professionals()`. Scope: `active()`, ordered by `position`.
- `ProfessionalFieldDefinition` — relation: `category()`. Casts: `options` as `array`, `required`/`public_visible` as `bool`.

**Services** (`app/Services/Professionals/`):
- `ProfessionalRegistrationService` — `apply(User $user, array $payload): Professional`, `updateOwn(Professional $p, array $payload): Professional`. Validates against the category's field definitions before persisting. Refuses updates when `status = approved` (admin-only path after approval).
- `ProfessionalApprovalService` — `approve(Professional $p, AdminUser $admin): void`, `reject(Professional $p, AdminUser $admin, string $reason): void`. Writes an `audit_logs` row + dispatches a `NotificationDispatcher` notification via array payload (topic `professional.status`, type `approved`/`rejected`, link to the user's `/professionals/me` view; channels IN_APP=1 + PUSH=2). No polymorphic columns — identification is by `topic + type + link` per the dispatcher convention.
- `ProfessionalFieldValidator` — `rulesFor(ProfessionalCategory $cat): array` — turns a category's field definitions into Laravel validation rules used by both API and Livewire layers.

### 4. Tenant admin UI (Livewire)

Routes registered under `Route::middleware('module:professionals')->prefix('admin/professionals')->name('admin.professionals.')` in `routes/tenant-web.php`:

| Page | Component | Permission |
|---|---|---|
| `/admin/professionals` | `ProfessionalTable` | `professionals.view` |
| `/admin/professionals/create` | `ProfessionalCreate` | `professionals.manage` |
| `/admin/professionals/{id}/edit` | `ProfessionalEdit` | `professionals.manage` |
| `/admin/professionals/{id}` | `ProfessionalShow` (approve/reject) | `professionals.view` (approve action requires `professionals.approve`) |
| `/admin/professionals/categories` | `ProfessionalCategoryTable` | `professionals.manage` |
| `/admin/professionals/categories/{id}/edit` | `ProfessionalCategoryEdit` (embeds `ProfessionalFieldDefinitionManager`) | `professionals.manage` |

`ProfessionalFieldDefinitionManager` is a child Livewire component handling add/edit/delete of field definitions inline. Field deletion shows a `"This will erase N stored values across M records — continue?"` confirm dialog before issuing the delete (the actual erase happens at the DB layer via a JSON-path update on `professionals.custom_fields` to unset that key).

All admin views use theme tokens per the project convention: `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`. Sharp edges, no `dark:` variants.

### 5. API endpoints

All registered under `Route::middleware('module:professionals')` in `routes/tenant-api.php`. Responses use `ApiResponse::success($data, $meta)`; lists wrap items under `data.items` + `meta.cursors`; single resources call `->resolve()` on the resource class.

**Public (no auth):**
| Method | Path | Notes |
|---|---|---|
| GET | `/api/v1/professionals` | Cursor-paginated. Query params: `category` (id), `q` (name/license substring), `city`, `limit` (default 20, max 50). Only `status=approved`. |
| GET | `/api/v1/professionals/{id}` | Single approved professional. 404 if not approved. |
| GET | `/api/v1/professional-categories` | Active categories with their `public_visible` field definitions. |

**Authenticated (sanctum, user-scoped):**
| Method | Path | Notes |
|---|---|---|
| POST | `/api/v1/professionals/apply` | Body validated dynamically per chosen category. 409 if user already has a professional record. |
| GET | `/api/v1/professionals/me` | Returns the caller's record at any status, or 404 if none. |
| PATCH | `/api/v1/professionals/me` | Edits permitted while `status in (pending, rejected)`. 403 when `status = approved` (admin must edit). |

**Every change here MUST update `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit** — the project rule: every `/api/v1/*` add/change/remove maintains the API tester catalog in lockstep.

**Resource classes:**
- `ProfessionalResource` — exposes core columns + `custom_fields` filtered to `public_visible` definitions (when called from the public endpoints) or the full set (when called from the authed `me` endpoints).
- `ProfessionalCategoryResource` — includes nested field definitions array.

### 6. Public website page

Route mounted on the tenant subdomain in `routes/tenant-web.php` (public, non-admin) under the `module:professionals` middleware:

- `GET /professionals` — Blade index. Renders category chips, search box, paginated cards. Mirrors `business_directory` public Blade layout. Cards link to `/professionals/{id}`.
- `GET /professionals/{id}` — Blade show. Renders core fields + `public_visible` custom fields in a clean profile layout.

If the module is disabled for a tenant, the routes return 404 (existing `module:` middleware behavior).

### 7. Testing strategy

**Goal:** ~14 tests, full suite under 8 seconds on the developer machine. Feature + unit only. SQLite in-memory + `RefreshDatabase`. **No** goldens, screenshots, browser tests, or end-to-end mobile harness.

**Unit tests** (`tests/Unit/Modules/Professionals/`):
1. `ProfessionalFieldValidatorTest` — converts field definitions to Laravel rules; required/select/file types covered.
2. `ProfessionalStatusTransitionTest` — only allowed transitions accepted (`pending→approved`, `pending→rejected`); illegal ones throw.

**Feature tests** (`tests/Feature/Modules/Professionals/`):
- **Admin (3):**
  1. List page renders + filters by category + status.
  2. Create flow persists a record (admin-entered, no `user_id`).
  3. Approve action flips status + writes audit log + dispatches notification (asserted with a fake dispatcher).
- **Public API (4):**
  4. List returns only `status=approved` rows, paginated by cursor.
  5. Show returns 404 when status ≠ approved.
  6. Categories index returns only `public_visible` field definitions.
  7. Search by `q` matches `full_name` substring + `license_number` exact.
- **Authed API (3):**
  8. `POST /apply` creates a pending record + sets `user_id`; second call returns 409.
  9. `GET /me` returns own record regardless of status.
  10. `PATCH /me` allowed while pending; 403 after approval.
- **Category fields (2):**
  11. Create a field definition under a category; renders in admin create form.
  12. Delete field with N stored values returns confirmation count; on confirm, JSON values are erased.

Tenant API tests use `withoutMiddleware` to bypass central-domain guards per the project's tenant-test pattern.

### 8. File layout

```
app/
  Models/
    Professional.php
    ProfessionalCategory.php
    ProfessionalFieldDefinition.php
  Services/Professionals/
    ProfessionalRegistrationService.php
    ProfessionalApprovalService.php
    ProfessionalFieldValidator.php
  Livewire/Admin/Professionals/
    ProfessionalTable.php
    ProfessionalCreate.php
    ProfessionalEdit.php
    ProfessionalShow.php
    ProfessionalCategoryTable.php
    ProfessionalCategoryEdit.php
    ProfessionalFieldDefinitionManager.php
  Http/Controllers/Api/
    ApiProfessionalController.php
    ApiProfessionalCategoryController.php
    ApiMyProfessionalController.php
  Http/Resources/
    ProfessionalResource.php
    ProfessionalCategoryResource.php
config/
  modules.php  (entry added)
database/
  migrations/
    2026_05_15_000001_create_healthcare_sector.php
    2026_05_15_000002_create_professional_categories_table.php
    2026_05_15_000003_create_professional_field_definitions_table.php
    2026_05_15_000004_create_professionals_table.php
  seeders/
    ProfessionalCategorySeeder.php           (5 starter categories: pharmacist, doctor, nurse, lab_technician, pharmacy_assistant)
    ApiEndpointDescriptionsSeeder.php        (updated with 6 new entries)
resources/views/
  admin/professionals/
    table.blade.php
    create.blade.php
    edit.blade.php
    show.blade.php
    categories/table.blade.php
    categories/edit.blade.php
    categories/_field-definition-manager.blade.php
  public/professionals/
    index.blade.php
    show.blade.php
routes/
  tenant-web.php  (admin + public-site routes added)
  tenant-api.php  (api routes added)
tests/
  Unit/Modules/Professionals/
    ProfessionalFieldValidatorTest.php
    ProfessionalStatusTransitionTest.php
  Feature/Modules/Professionals/
    AdminTableTest.php
    AdminCreateTest.php
    AdminApprovalTest.php
    ApiPublicListTest.php
    ApiPublicShowTest.php
    ApiCategoriesIndexTest.php
    ApiSearchTest.php
    ApiApplyTest.php
    ApiMeReadTest.php
    ApiMePatchTest.php
    CategoryFieldCreateTest.php
    CategoryFieldDeleteTest.php
```

### 9. Build sequence (3 PRs, merged to `main`, riding existing daily deploy)

**Phase 1 — Backbone (target: 1 day)**
- Sector migration + manifest entry + permissions seed
- 4 migrations + 3 models
- `ProfessionalRegistrationService`, `ProfessionalApprovalService`, `ProfessionalFieldValidator`
- Unit tests (2) + initial admin-create feature test (1)
- PR #1 → `main`

**Phase 2 — Admin UI (target: 1 day)**
- 7 Livewire components + Blade templates
- Field definition manager with confirm-erase flow
- Admin feature tests (2 remaining: list + approve)
- PR #2 → `main`

**Phase 3 — Public-facing surfaces (target: 1 day)**
- API controllers (3) + resources (2)
- Public site Blade pages (2)
- `ApiEndpointDescriptionsSeeder` update (in this same PR)
- Public + authed API feature tests (7) + category-field tests (2)
- PR #3 → `main`

Each phase merges directly to `main`; the daily push-to-`production` pipeline carries it to the VPS.

## Risks & mitigations

- **Sector pivot bootstrap order** — the `module_sector` pivot is the canonical visibility source. Phase 1 migration must seed the sector + pivots before the module appears in the App Store; failure to do so makes the module invisible to tenants. Mitigation: Phase 1 includes a smoke assert that `ModuleRegistry::forSector('healthcare')` includes `professionals`.
- **User↔Professional one-to-one collision** — if a user belongs to two tenants and is a professional in one, the `users` row is central but `professionals` is tenant-scoped. Mitigation: `professionals.user_id` is a tenant-DB FK; the same central `users.id` can have one `professionals` row per tenant DB without conflict.
- **Field deletion data loss** — admin can delete a field with stored values. Mitigation: hard confirm dialog with N affected records count; emit an audit log entry naming the field key + impacted IDs.
- **Public API pagination + custom_fields size** — JSON columns can balloon list-response size. Mitigation: public list resource omits `custom_fields` entirely; only `show` surfaces them, filtered to `public_visible` definitions.

## Open questions

None blocking. Naming and copy details (icon choice, sector display name) can be tuned during implementation without altering structure.
