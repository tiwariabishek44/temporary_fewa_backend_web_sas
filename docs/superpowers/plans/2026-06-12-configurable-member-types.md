# Configurable Member Types — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `superpowers:subagent-driven-development` (recommended) or `superpowers:executing-plans` to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. Read **Shared Contracts** before any task. Every commit: branch-verify (`[ "$(git branch --show-current)" = "<expected>" ]`), stage **explicit paths only**, never `git add -A`/`.`.

**Goal:** Add a superadmin-managed, per-tenant **Member Types** registry that generalizes the hardcoded Board/Founding showcase lists into arbitrary configurable types — each with a superadmin-defined field schema — surfaced in the tenant admin, the public site, the v1 API, and the NCDA Flutter app (public directory + registration).

**Architecture:** One `member_types` registry (tenant DB) with `mode ∈ {curated, registration}`. **Curated** types store cards in a new `member_type_entries` table (Board/Founding migrate here). **Registration** types link to a `membership_type` and reuse the existing production application→payment→approval pipeline plus the existing `registration_fields`/`document_types` schema system (now edited only from superadmin). Companion fix: close the eSewa auto-approve bypass. Mobile gains a typed field renderer and member-type-driven directory + registration.

**Tech Stack:** Laravel 11 (PHP 8.4), stancl/tenancy (separate tenant DBs), Livewire 3 + Blade + Tailwind, MySQL, PHPUnit (two-DB trait), Flutter (NCDA app, bloc/cubit + dio).

**Spec:** `docs/superpowers/specs/2026-06-11-configurable-member-types-design.md`. This plan resolves the spec's §16 open questions (see Shared Contracts §G).

---

## Shared Contracts (READ FIRST — every task depends on these)

### A. Database tables (tenant DB; `database/migrations/tenant/`)

**`member_types`** — the registry.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `slug` | string unique | `board`, `founding`, `advisory`, … |
| `name_en` | string | |
| `name_ne` | string nullable | |
| `mode` | enum(`curated`,`registration`) | |
| `membership_type_id` | foreignId nullable, nullOnDelete → `membership_types` | non-null ⇔ `mode=registration` |
| `icon` | string nullable | icon **key** from a fixed set (Contracts §F), not an uploaded asset |
| `color_token` | string nullable | `brand-primary`\|`brand-secondary`\|`brand-accent`\|`brand-neutral` |
| `order_index` | unsignedInteger default 0 | |
| `is_active` | boolean default true | |
| `public_visible` | boolean default true | drives public site + mobile directory |
| `registration_open` | boolean default false | registration mode only |
| `description_en` | text nullable | |
| `description_ne` | text nullable | |
| `field_schema` | json nullable | curated-mode field defs (Contracts §E); null for registration |
| `created_by` | unsignedBigInteger nullable | admin_users id (acting superadmin in tenant ctx) |
| `updated_by` | unsignedBigInteger nullable | |
| timestamps | | |

Indexes: `unique(slug)`, `index(mode)`, `index(['is_active','public_visible','order_index'], 'member_types_visibility_idx')`. `created_by`/`updated_by` are plain `unsignedBigInteger` (no hard FK) **by choice** — `admin_users` is a **tenant** table (same DB), so a real FK would be legal, but we avoid a hard constraint on a frequently-seeded actor; not a cross-DB concern.

**`member_type_entries`** — curated entries only.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `member_type_id` | foreignId constrained → `member_types`, cascadeOnDelete | |
| `values` | json nullable | field values keyed by field `slug` (bilingual values, role_title, bio, extra file_ids) |
| `photo_path` | string nullable | primary card image on `public` disk (matches Board/Founding) |
| `photo_file_id` | unsignedBigInteger nullable | optional private-file ref |
| `member_id` | foreignId nullable, nullOnDelete → `members` | optional link, off by default |
| `order_index` | unsignedInteger default 0 | |
| `publish_status` | enum(`draft`,`published`,`archived`) default `draft` | |
| `published_at` | timestamp nullable | |
| `is_active` | boolean default true | |
| `created_by` | unsignedBigInteger nullable | |
| `updated_by` | unsignedBigInteger nullable | |
| timestamps | | |

Indexes: `index(['member_type_id','publish_status','order_index'], 'mte_type_status_order_idx')`, `index('member_id')`.

> Both migrations MUST use the repo convention: `return new class extends Migration` with `if (! Schema::hasTable(...))` guards (template: `database/migrations/tenant/2025_10_17_010700_create_member_categories_table.php`). After landing them, regenerate the schema dump (Task 0.5).

### B. Models

- `app/Models/MemberType.php` — tenant-scoped (no `$connection` pin). `$fillable` all columns above except id/timestamps. Casts: `field_schema => 'array'`, `is_active`/`public_visible`/`registration_open` => 'bool', `order_index` => 'int'. Relations: `belongsTo(MembershipType::class)` (`membershipType`), `hasMany(MemberTypeEntry::class)` (`entries`). Scopes: `scopeActive`, `scopePublic` (`where('is_active',true)->where('public_visible',true)`), `scopeOrdered` (`orderBy('order_index')->orderBy('id')`), `scopeCurated`, `scopeRegistration`. `booted()`: on `saved`/`deleted` call `MemberTypeCache::flush()` (Contracts §H). Constants: `MODE_CURATED='curated'`, `MODE_REGISTRATION='registration'`.
- `app/Models/MemberTypeEntry.php` — tenant-scoped. Casts: `values => 'array'`, `published_at => 'datetime'`, `is_active` => 'bool'. Relations: `belongsTo(MemberType::class)`, `belongsTo(Member::class)`. Constants: `STATUS_DRAFT`, `STATUS_PUBLISHED`, `STATUS_ARCHIVED`. Scope `scopePublished`. Helper `valueFor(string $slug, ?string $locale=null)`.

### C. Services

- `app/Services/MemberTypes/MemberTypeService.php` — orchestrates registry writes. Methods (all run inside the current tenant connection; superadmin callers wrap in `$tenant->run(...)`):
  - `create(array $attrs): MemberType`
  - `update(MemberType $type, array $attrs): MemberType`
  - `delete(MemberType $type): void` (guard: registration types with existing members cannot be deleted, only deactivated)
  - `reorder(array $orderedIds): void` (batch `order_index` update, FieldsConfig pattern)
  - For **registration** types it delegates field/document assignment to existing `RegistrationFieldService` + `RequirementService` (Contracts §D) — it does NOT reimplement validation/assignment.
- `app/Services/MemberTypes/MemberTypePublicService.php` — read side for public site + API: `sections(string $locale): array` returns ordered `public_visible` types each shaped `{id, slug, name, mode, icon, color_token, order_index, registration_open, entries|members}`. Replaces the board/founding/group logic in `MembersDirectory` for the new dynamic render (the old `MembersDirectory` methods are deleted in Wave 4 retirement, kept until then).

### D. Existing services reused (DO NOT duplicate)

- `app/Services/Registration/RegistrationFieldService.php` — `fields(bool $includeInactive=false)`, `membershipTypes(bool $includeInactive=false)`, `setForMembershipTypes(RegistrationField, int[])`, `activeFieldsForMembershipType(int)`, `validateFieldValues(array,int)`. The field types (`text,number,email,phone,date,select,radio,checkbox,location`) are handled in the service's rule builder (a `match()` in `rulesForFieldType()`, with `location` handled specially) — **not** a `RegistrationField::FIELD_TYPES` constant. Reference the service, or add the constant as part of Task 1A.4 if a single source is wanted.
- `app/Services/Documents/RequirementService.php` — `documentTypes()`, `membershipTypes()`, `setForMembershipTypes(DocumentType, int[])`, `activeRequirementsForMembershipType(int)`.
- Membership pipeline (unchanged): `MembershipApplicationService`, `MembershipOnboardingService` (`shouldOnboard()` guards on `status='approved'` AND payment in `[paid,not_required]`), `InvoiceService`, `ManualSlipService`, `CatalogService`.
- Settings: `Settings::membershipHasTypes()` (`membership.has_types`), `defaultMembershipTypeId()` (`membership.default_type_id`), `membershipRequiresPayment()`, `membershipRequiresApproval()`. Write via `AppSetting::updateValue($key, ['value_bool'=>...]|['value_int'=>...])` + `Settings::flushCache()`.

### E. `field_schema` JSON shape (curated types)

Array of objects:
```jsonc
{ "slug":"role_title", "label_en":"Role / Title", "label_ne":"भूमिका / पद",
  "type":"text", "required":false, "public_visible":true, "order":30,
  "help_en":null, "help_ne":null, "options":null }
```
Curated field `type` palette (subset of `BusinessListingFieldDefinition::ALL_TYPES`): `text, textarea, richtext, number, date, select, image, url`. An `image` field saves to the **`public` disk** (path in `values`, mirroring Board/Founding); the entry's primary photo uses the dedicated `photo_path`/`photo_file_id` columns. `richtext` is Purifier-sanitized on save. **`file`/`document` is NOT in the curated v1 palette** (no private-file `accept` semantics for curated entries) — registration types use the real `document_types` system instead.

Registration types do **not** use `field_schema`; their fields/documents are `registration_fields`/`document_types` rows scoped by `for_membership_type_ids` (Contracts §D).

### F. Icon key set + color tokens

`MemberType::ICONS = ['users','star','shield','award','briefcase','heart','flag','book']` (Heroicon names already bundled). `MemberType::COLORS = ['brand-primary','brand-secondary','brand-accent','brand-neutral']`. Superadmin picks from these (no uploaded icon asset in v1 — spec §16.3 resolved).

### G. Spec §16 resolutions

1. **§16.1 (registration field-value storage):** RESOLVED — registration types reuse `registration_fields` + `document_types`; submitted values persist in `membership_requests.custom_field_values` + `membership_request_field_values` + `membership_request_documents`. No new value store for registration types.
2. **§16.2 (MemberCategory overlap):** RESOLVED — `member_types` becomes the public/mobile **directory driver**. The legacy `/api/v1/members/directory` + `/members/categories` endpoints and `member_categories` table stay untouched (backward-compat) but the **mobile directory tabs switch to `/api/v1/member-types`**, so no duplicate tabs. `member_categories` is NOT migrated or removed (YAGNI).
3. **§16.3 (icon source):** RESOLVED — fixed icon-key set (§F), no uploads.

### H. Cache

`app/Support/Cache/MemberTypeCache.php` — thin wrapper over `TenantCache`. Because keys embed variable `{locale}`/`{slug}` parts, a literal "forget every key" is impossible without cache tags; instead use a **version-counter** bust: keys embed a version (`member_types.public.v{N}.{locale}`, `member_types.entries.v{N}.{slug}.{locale}`) and `flush()` increments `member_types.cache_version`, making all prior-version keys unreachable (they expire on TTL). `MemberType::booted()` and `MemberTypeEntry::booted()` call `MemberTypeCache::flush()` on `saved`/`deleted` (same trigger as `MembershipType::booted()` → `CatalogService::flushCache()`).

### I. Permissions

Permissions: `member_types.view`, `member_types.manage_entries`, `member_types.publish` (schema editing is superadmin-only — no tenant permission for it). Grant all three to the tenant Admin role.

**Rollout (critical — `RolesAndPermissionsSeeder` does NOT run per-tenant on deploy).** `deploy/deploy.sh` only runs specific permission seeders via `tenants:run db:seed` (e.g. `LoanPermissionsSeeder`, `VotingPermissionsSeeder`). So: (1) add the three to `RolesAndPermissionsSeeder` (for fresh tenants), AND (2) create a dedicated idempotent `MemberTypePermissionsSeeder` (mirror `app/...Seeders/LoanPermissionsSeeder.php`) that creates the permissions + grants them to the Admin role, AND (3) append a `tenants:run db:seed --argument='class=Database\\Seeders\\MemberTypePermissionsSeeder'` line to `deploy/deploy.sh` so **existing** tenants get them. This is the project's "new-module rollout needs 3 things" rule.

### J. API endpoints (all in `routes/tenant-api.php`, throttle group, envelope `ApiResponse::success(data, meta)`)

| Method | URI | Returns |
|---|---|---|
| GET | `api/v1/member-types` | `data.items[]`: `{id,slug,name,mode,icon,color_token,order_index,registration_open,member_count?}` (active+public_visible, ordered); `meta.count` |
| GET | `api/v1/member-types/{slug}/entries` | curated entries (published), `data.items[]` with public_visible field values + `photo_url`; `meta` cursor/count |
| GET | `api/v1/member-types/{slug}/registration-schema` | registration type only: `data` = `{fields:[...], document_requirements:[...], settings:{...}}` (same shape as `/membership/application/schema`, resolved for that type's `membership_type_id`) |

Registration **submission is unchanged**: `POST /api/v1/membership/application` with the resolved `membership_type_id`. Every endpoint add → matching entry in `database/seeders/ApiEndpointDescriptionsSeeder.php` in the **same commit**.

### K. Naming used across tasks (consistency anchor)

`MemberType`, `MemberTypeEntry`, `MemberTypeService`, `MemberTypePublicService`, `MemberTypeCache`, Livewire `Superadmin\Tenants\MemberTypesTab`, `Admin\MemberTypes\EntryTable`, `Admin\MemberTypes\EntryForm`, route names `api.v1.member-types.*`, blade `livewire.superadmin.tenants.member-types-tab`, mobile `MemberTypeSummary`/`MemberTypeEntry`/`member_types_repository.dart`.

---

## Execution Waves & Orchestration

Each wave runs in its **own worktree+branch** off latest `main`, gets an **adversarial review-agent pass** on the diff before merge, and stops at the **merge/deploy gate** (user confirms — it reaches production). Branch-verify + explicit-path staging on every commit.

```
Wave 0  Foundation (data model, models, seeder, schema dump, permissions)   ── BLOCKS ALL
   │
   ├── Wave 1A  Superadmin Member Types tab + field builder + retire tenant field/doc screens
   ├── Wave 1B  Tenant-admin Members dropdown + curated entry CRUD
   ├── Wave 1C  Public rendering + API
   └── Wave 1D  eSewa approval-gate fix              (independent; can start immediately)
   │
Wave 2  Backfill (board/founding → member_type_entries)   [after 0; before Wave 4]
   │
Wave 3  Mobile (typed renderer, member-types registration + directory)  [after 1C deployed]
   │
Wave 4  Retirement deploy (drop old board/founding tables + dead code)  [after 1B,1C,2 verified live]
   │
Wave 5  Production E2E verification (manual, after deploy)  [final gate]
```

Branch names: `feature/member-types-foundation`, `-superadmin`, `-tenant-admin`, `-public-api`, `fix/esewa-approval-gate`, `feature/member-types-backfill`, `feature/member-types-mobile`, `chore/retire-board-founding`.

Test commands (web): `php vendor/bin/phpunit --filter <Name>` (uses `phpunit.xml`, port 3306). Tenant feature tests use `use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;`. Authenticated tenant-API tests must `withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class])` + `RefreshTwoDatabases` — with this, API **feature** tests PASS against the local MySQL `lak_100`/`lak_101` pair (proven by ~60 existing passing tests, e.g. `tests/Feature/Modules/Professionals/ApiSearchTest.php`). Do NOT skip API feature tests in favor of service-level only. Mobile: `flutter test` (the repo already has a `test/` harness + `bloc_test`/`mocktail`).

---

## Wave 0 — Foundation

**Branch:** `feature/member-types-foundation`

### Task 0.1: `member_types` migration

**Files:** Create `database/migrations/tenant/2026_06_12_000100_create_member_types_table.php`; Test `tests/Feature/MemberTypes/MemberTypesSchemaTest.php`

- [ ] **Step 1 — failing test**
```php
<?php
namespace Tests\Feature\MemberTypes;
use Tests\TestCase;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Schema;
class MemberTypesSchemaTest extends TestCase {
    use RefreshDatabase;
    public function test_member_types_table_has_expected_columns(): void {
        $this->assertTrue(Schema::hasTable('member_types'));
        foreach (['id','slug','name_en','name_ne','mode','membership_type_id','icon','color_token',
                  'order_index','is_active','public_visible','registration_open','description_en',
                  'description_ne','field_schema','created_by','updated_by'] as $c) {
            $this->assertTrue(Schema::hasColumn('member_types', $c), "missing $c");
        }
    }
}
```
- [ ] **Step 2 — run, expect fail:** `php vendor/bin/phpunit --filter test_member_types_table_has_expected_columns` → FAIL (table missing).
- [ ] **Step 3 — write migration** (full code, anonymous class, `Schema::hasTable` guard, columns + indexes per Contracts §A; `mode` via `$table->enum('mode',['curated','registration'])`; `field_schema` via `$table->json('field_schema')->nullable()`; nullable FK `membership_type_id` via `->foreignId('membership_type_id')->nullable()->constrained('membership_types')->nullOnDelete()`).
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit** `git add database/migrations/tenant/2026_06_12_000100_create_member_types_table.php tests/Feature/MemberTypes/MemberTypesSchemaTest.php`

### Task 0.2: `member_type_entries` migration

**Files:** Create `database/migrations/tenant/2026_06_12_000200_create_member_type_entries_table.php`; extend `MemberTypesSchemaTest`.

- [ ] **Step 1 — add failing test** `test_member_type_entries_table_has_expected_columns` asserting `member_type_entries` + its columns (Contracts §A).
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — migration** (cascade FK to `member_types`, nullable FK to `members`, enum `publish_status`, json `values`, indexes per §A).
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit** (both new files).

### Task 0.3: `MemberType` model

**Files:** Create `app/Models/MemberType.php`; Test `tests/Feature/MemberTypes/MemberTypeModelTest.php`

- [ ] **Step 1 — failing test:** create a `MembershipType`, then a curated `MemberType` (`mode=curated`, `field_schema=[...]`) and a registration `MemberType` (`mode=registration`, `membership_type_id=$t->id`). Assert `field_schema` casts to array, `scopePublic()` filters, `membershipType` relation resolves, `scopeOrdered()` orders.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement model** per Contracts §B (fillable, casts, relations, scopes, constants, `booted()` flush — but stub `MemberTypeCache::flush()` to a no-op until Task 0.7/§H ships; create §H wrapper in this task to avoid a dangling ref).
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit** `app/Models/MemberType.php app/Support/Cache/MemberTypeCache.php tests/Feature/MemberTypes/MemberTypeModelTest.php`

### Task 0.4: `MemberTypeEntry` model

**Files:** Create `app/Models/MemberTypeEntry.php`; Test `tests/Feature/MemberTypes/MemberTypeEntryModelTest.php`

- [ ] Steps mirror 0.3: failing test (create entry under a curated type; assert `values` array cast, `belongsTo` MemberType, `scopePublished`, `valueFor('role_title','ne')` returns the ne value); implement; pass; commit.

### Task 0.5: Tenant schema dump

- [ ] **Step 1 — regenerate:** `php artisan tenants:dump-schema` (writes `database/schema/tenant-schema.sql` with new cutoff line).
- [ ] **Step 2 — verify cutoff** matches the latest tenant migration filename (the CI gate `schema-dump-check.yml` compares this). Run `composer schema:check` → expect pass.
- [ ] **Step 3 — commit** `git add database/schema/tenant-schema.sql`

### Task 0.6: `MemberTypeSeeder` (Board + Founding schemas)

**Files:** Create `database/seeders/MemberTypeSeeder.php`; Modify `database/seeders/DatabaseSeeder.php` (register after `MembershipTypeSeeder`); Test `tests/Feature/MemberTypes/MemberTypeSeederTest.php`

- [ ] **Step 1 — failing test:** run `(new MemberTypeSeeder)->run()`; assert two curated `member_types` exist (`slug=board`, `slug=founding`) with the seeded `field_schema` (board has `role_title_*`, founding does not — exact schemas from spec §6), `mode=curated`, `public_visible=true`; idempotent on second run (still 2 rows).
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement seeder** using `MemberType::updateOrCreate(['slug'=>...],[...])` (idempotent, mirrors `MembershipTypeSeeder`). Field schemas per Contracts §E + spec §6. Register in `DatabaseSeeder::run()` call array right after `MembershipTypeSeeder::class`. Do NOT seed entries here (backfill = Wave 2; dev sample entries gated to `local/testing` only, replacing `BoardSeeder`'s role — leave `BoardSeeder` in place until Wave 4 retirement).
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit** (seeder + DatabaseSeeder + test).

### Task 0.7: Permissions (+ existing-tenant rollout)

**Files:** Modify `database/seeders/RolesAndPermissionsSeeder.php`; Create `database/seeders/MemberTypePermissionsSeeder.php`; Modify `deploy/deploy.sh`; Test `tests/Feature/MemberTypes/MemberTypePermissionsTest.php`

- [ ] **Step 1 — failing test:** assert the three `member_types.*` permissions exist and are on the Admin role after running `MemberTypePermissionsSeeder`; idempotent on re-run.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement** per Contracts §I: (a) add the three to `RolesAndPermissionsSeeder` (fresh tenants); (b) create idempotent `MemberTypePermissionsSeeder` (mirror `LoanPermissionsSeeder`); (c) append the `tenants:run db:seed --argument='class=Database\Seeders\MemberTypePermissionsSeeder'` line to `deploy/deploy.sh` next to the existing per-tenant permission-seeder lines.
- [ ] **Step 4 — pass. Step 5 — commit** (seeders + deploy.sh + test).

**Wave 0 DoD:** all foundation tests green; schema dump committed + `composer schema:check` passes; `php vendor/bin/phpunit --filter MemberType` green. **Review-agent pass on the diff. Merge gate (user confirm). Deploy migrations + run the new permission seeder across tenants.** New tenants provision the two seeded types + permissions; existing tenants get the **permissions** via the deploy.sh seeder line and the **member-type rows** via Wave 2 backfill. **DoD check:** verify `member_types.*` permission rows exist on an existing tenant (e.g. `ncda`) post-deploy.

---

## Wave 1A — Superadmin Member Types tab + field builder

**Branch:** `feature/member-types-superadmin` (off main after Wave 0 merged)

> Pattern anchors: child-component tab precedent = `<livewire:superadmin.tenants.secrets-tab :tenant=...>` (TenantDetail blade L733/737); tenant-DB read/write inside `$this->tenant->run(...)` = `TenantDetail::loadThemeTab()` (L207-230) + `selectMenuVariant()` (L286-309); field builder UI = `app/Livewire/Admin/BusinessDirectory/FieldsConfig.php` (repeater `addOption/removeOption`, `@script` batch `reorder`); registration field/doc reuse = `RegistrationFieldManagement` / `DocumentManagement` (call the same services).

### Task 1A.1: Insert the tab + child component scaffold

**Files:** Modify `app/Livewire/Superadmin/Tenants/TenantDetail.php` (whitelist L135; `switchTab()` L161-187), `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` (tab strip `@foreach` L73; add `@if ($activeTab==='member-types')` block rendering `<livewire:superadmin.tenants.member-types-tab :tenant="$tenant" :key="'member-types-'.$tenant->id" />`); Create `app/Livewire/Superadmin/Tenants/MemberTypesTab.php` + `resources/views/livewire/superadmin/tenants/member-types-tab.blade.php`; Test `tests/Feature/Superadmin/MemberTypesTabTest.php`.

- [ ] **Step 1 — failing test:** mount `MemberTypesTab` with a tenant that has two seeded member types (seed inside `$tenant->run()`); assert the component lists both (loaded via `$tenant->run()`), and that an unauthenticated/non-superadmin mount is rejected.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement:** add `'member-types'` to the L135 whitelist array; add `'member-types' => 'Member Types'` to the L73 `@foreach`; add the blade `@if` block. Create `MemberTypesTab` (public `Tenant $tenant`; `loadTypes()` reads via `$this->tenant->run(fn () => MemberType::ordered()->get()->toArray())` inside try/catch with `session()->flash('member_types_error', ...)` on `\Throwable`, mirroring `loadThemeTab`).
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit** explicit paths.

### Task 1A.2: Create / edit / delete a member type (both modes)

**Files:** `MemberTypesTab.php` (+ view); Create `app/Services/MemberTypes/MemberTypeService.php`; Test extend `MemberTypesTabTest`.

- [ ] **Step 1 — failing tests:** (a) creating a curated type persists a `member_types` row in the tenant DB with name/slug/icon/color/order; (b) creating a registration type also (i) creates/links a `membership_type` and (ii) sets `membership.has_types=true` + `membership.default_type_id` when first registration type is created; (c) deleting a registration type that has members is blocked (throws/flashes), deleting a curated type cascades its entries.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement** `MemberTypeService` (Contracts §C) + wire `MemberTypesTab` save/delete to call it inside `$this->tenant->run(...)`. For registration mode: create/select the backing `MembershipType` (include `period_months` — not exposed elsewhere), and flip the settings via `AppSetting::updateValue(...)` + `Settings::flushCache()` (research: these have no other UI). Slug auto-derived from `name_en` (unique, kebab).
- [ ] **Step 4 — run, expect pass.**
- [ ] **Step 5 — commit.**

### Task 1A.3: Curated-type field builder

**Files:** `MemberTypesTab.php` (+ view) — add a `field_schema` editor; Test extend.

- [ ] **Step 1 — failing test:** for a curated type, add/edit/reorder/remove fields (slug, label_en/ne, type from §E palette, required, public_visible, options for `select`); assert persisted into `member_types.field_schema` as the §E shape; unique-slug validation enforced.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement** the builder by adapting `FieldsConfig` (copy its repeater `addOption()/removeOption()` + `@script` drag-drop batch `reorder()` into the tab; type palette restricted to §E). Persist to `field_schema` (JSON) — NOT to `registration_fields`.
- [ ] **Step 4 — run, expect pass.** **Step 5 — commit.**

### Task 1A.4: Registration-type field/document management (reuse existing services)

**Files:** `MemberTypesTab.php` (+ view); Test extend.

- [ ] **Step 1 — failing test:** for a registration type, assign existing `registration_fields` + `document_types` to its `membership_type_id` and create new ones; assert `RegistrationField.for_membership_type_ids` / `DocumentType.for_membership_type_ids` updated via the services; assert `activeFieldsForMembershipType()` then returns them.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement** by calling `RegistrationFieldService` + `RequirementService` inside `$this->tenant->run(...)` (Contracts §D). Reuse, do not reimplement (Risk: their `validateField()` may need extraction to a shared validator — if so, extract to `app/Support/Registration/FieldValidator.php` and have both the old screen-removal and this tab use it).
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 1A.5: Retire tenant-admin field/document screens

> **Reality:** these are NOT standalone routes — they are tabs inside `SettingsPage` (single route `Route::get('/admin/settings/{tab?}', SettingsPage::class)`), with `registration-fields` + `documents` as values in `SettingsPage::ALLOWED_TABS`, rendered as `@if` partials in `settings-page.blade.php`. So the work is removing tab entries + partials, not removing a route.

**Files:** Modify `app/Livewire/Admin/Settings/SettingsPage.php` (`ALLOWED_TABS`), `resources/views/livewire/admin/settings/settings-page.blade.php` (tab buttons + the two `@livewire(...)`/`@include` partial blocks); decide whether to delete `RegistrationFieldManagement`/`DocumentManagement` components (delete only if the superadmin tab does NOT reuse them — it calls the *services*, not these components, so they can be deleted); Test `tests/Feature/Admin/RetiredFieldScreensTest.php`.

- [ ] **Step 1 — failing test:** as a tenant admin, GET `/admin/settings/registration-fields` → assert it falls back to the default settings tab (assert against `SettingsPage`'s actual invalid-tab behavior — likely renders the default tab, NOT a 404); assert the two tab buttons are absent from the rendered settings page.
- [ ] **Step 2 — run, expect fail** (tabs still present today).
- [ ] **Step 3 — `grep` consumers first** (`rg -i "registration-field-management|registration.fields|document-management|RegistrationFieldManagement|DocumentManagement" resources app routes`), then remove `'registration-fields'` + `'documents'` from `ALLOWED_TABS`, strip the tab buttons + partial blocks from `settings-page.blade.php`, and delete the two components + views. Confirm no remaining `@livewire('admin.settings.registration-field-management')` / nav references.
- [ ] **Step 4 — pass. Step 5 — commit** explicit paths.

**Wave 1A DoD:** superadmin can fully define curated + registration types incl. fields/documents + settings; tenant-admin field/doc editors gone; `--filter MemberTypesTab` + `--filter RetiredFieldScreens` green. Review-agent pass; **browser verify** the tab on a local superadmin login; merge gate.

---

## Wave 1B — Tenant-admin Members dropdown + curated entry CRUD

**Branch:** `feature/member-types-tenant-admin`

> Anchors: `MembershipPage::allowedTabs()` (L49-61) + module-gated board/founding (L31-37, blade L22-33/77-80); entry CRUD template = `app/Livewire/Admin/Board/MemberForm.php` (218 lines) + `MemberTable.php` (182) with `AutoAssignsOrderIndex` (supports `scopeColumn`/`scopeValue`), `WithFileUploads`, image-cropper component, publish_status, drag reorder.

### Task 1B.1: Add "Member Types ▾" dropdown; retire board/founding tabs

**Files:** Modify `app/Livewire/Admin/Membership/MembershipPage.php` + `resources/views/.../membership-page.blade.php`; Test `tests/Feature/Admin/MembershipPageMemberTypesTest.php`.

- [ ] **Step 1 — failing test:** mount `MembershipPage` with seeded member types; assert a dropdown lists active types (ordered); selecting a curated type sets `$selectedMemberTypeId` and renders `EntryTable`; selecting a registration type renders the member table filtered by that `membership_type_id`; the old `board`/`founding` tab keys are gone from `allowedTabs()`.
- [ ] **Step 2 — run, expect fail.**
- [ ] **Step 3 — implement:** keep core tabs (`members`,`requests`,`types`,`registered`); replace board/founding logic with a `$selectedMemberTypeId` prop + a dropdown built from `MemberType::active()->ordered()->get()`. Curated → `@livewire('admin.member-types.entry-table', ['memberTypeId'=>$id], key(...))`; registration → existing `admin.membership.member-table` scoped by `membership_type_id`. Remove the `$boardEnabled/$foundingEnabled` blocks (board/founding now come through the registry after Wave 2 backfill).
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 1B.2: `EntryTable` (schema-driven list)

**Files:** Create `app/Livewire/Admin/MemberTypes/EntryTable.php` + view; Test `tests/Feature/Admin/MemberTypeEntryTableTest.php`.

- [ ] **Step 1 — failing test:** with a curated type + 3 entries, assert table lists them ordered, filters by publish_status/search, `moveUp/moveDown` reorders within the type (scoped), `toggleActive`/`changeStatus` work, `delete` removes the entry + its photo.
- [ ] **Step 2 — fail.**
- [ ] **Step 3 — implement** by copying `Board/MemberTable.php`, changing model→`MemberTypeEntry`, scoping every query by `member_type_id=$this->memberTypeId`, and rendering columns dynamically from the type's `field_schema` (the `public_visible`/primary fields). Use FieldsConfig's `@script` batch reorder (better than Board's iterative calls). Cache flush via `MemberTypeCache::flush()`.
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 1B.3: `EntryForm` (schema-driven create/edit + image upload)

**Files:** Create `app/Livewire/Admin/MemberTypes/EntryForm.php` + view; Test `tests/Feature/Admin/MemberTypeEntryFormTest.php`.

- [ ] **Step 1 — failing test:** for a curated type whose schema has `name_en` (required), `role_title_en`, `photo` (image), `bio_en` (richtext): creating an entry validates required fields, stores typed values into `member_type_entries.values` keyed by slug, stores the uploaded photo to `member-type-entries/{typeId}/...` on the `public` disk → `photo_path`, sets order via `$this->nextOrderIndex(MemberTypeEntry::class, scopeColumn: 'member_type_id', scopeValue: $id)` (the trait method is `protected` + non-static — call on `$this`, NOT `Trait::method()`; component must `use AutoAssignsOrderIndex`); editing updates; `removePhoto` clears it.
- [ ] **Step 2 — fail.**
- [ ] **Step 3 — implement** by copying `Board/MemberForm.php`; replace fixed properties with a `$values=[]` map keyed by field slug; build `$this->validate()` rules dynamically from `field_schema` (`required`, type→rule). Reuse `<x-image-cropper>` for image fields. For `richtext` in the tenant-admin layout (no Trix today): create `<x-admin.trix-editor>` (copy the superadmin one + inject `@assets`) OR fall back to `<textarea>` + Purifier on save — pick textarea for v1 to avoid asset wiring (note in DoD).
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 1B.4: Registration-type member list

- [ ] Covered by 1B.1's registration branch; add an explicit test asserting the filtered `member-table` shows only members of that `membership_type_id`. Commit if separate.

**Wave 1B DoD:** tenant admin manages curated entries per type + views registration members; no schema editing in tenant admin; `--filter MemberType` admin tests green. Review-agent pass; **browser verify**; merge gate.

---

## Wave 1C — Public rendering + API

**Branch:** `feature/member-types-public-api`

> Anchors: `MembersDirectory` (board/founding/group builders + 3 cache namespaces); `public/members.blade.php` (3 stacked server-rendered sections, NO Alpine, query-string pagination); `MemberController`/`MemberDirectoryController`/`MembershipTypeController` (envelope + `data.items`+`meta`, `profilePhotoUrl()`); `ApiEndpointDescriptionsSeeder` entry shape; `code_numeric ['33','_DF_']` exclusion is hardcoded — new render uses `public_visible`.

### Task 1C.1: `MemberTypePublicService`

**Files:** Create `app/Services/MemberTypes/MemberTypePublicService.php`; Test `tests/Feature/MemberTypes/MemberTypePublicServiceTest.php`.

- [ ] Failing test → `sections('en')` returns ordered `public_visible` types; curated types include published entries (with resolved `photo_url`), registration types include their public members (reuse the member-visibility filter from `MembersDirectory`: `is_active`+`is_public`+active user). Implement (cache via `MemberTypeCache`). Pass. Commit.

### Task 1C.2: Public page dynamic render + dropdown nav (no Alpine)

**Files:** Modify `app/Http/Controllers/Web/PublicMembersController.php` (pass `sections`), `resources/views/public/members.blade.php` (iterate `sections`, add an anchor-based type nav); Test `tests/Feature/PublicSite/PublicMembersPageTest.php`.

- [ ] Failing test → GET `/members` renders a section per public type + a nav with `#type-{slug}` anchors; curated entries + registration members appear; no `x-data` in the output. Implement (server-rendered sections + `@php` style tokens like today; vanilla anchor nav; keep query-string pagination per type). Pass. Commit.

### Task 1C.3: API list + entries endpoints

**Files:** Create `app/Http/Controllers/Api/V1/MemberTypes/MemberTypeController.php`; Modify `routes/tenant-api.php`; Test `tests/Feature/Api/V1/MemberTypes/MemberTypeApiTest.php` (with the `withoutMiddleware` pattern).

- [ ] Failing tests → `GET /api/v1/member-types` returns active+public types in envelope; `GET /api/v1/member-types/{slug}/entries` returns published curated entries with public fields + `photo_url`; registration slug on entries endpoint returns empty/clear. Implement controller + routes (throttle group, no module gate). Pass. Commit.

### Task 1C.4: Registration-schema-per-type endpoint

**Files:** Add `registrationSchema()` to the controller; route; Test extend.

- [ ] Failing test → `GET /api/v1/member-types/{slug}/registration-schema` for a registration type returns `{fields,document_requirements,settings}` resolved for its `membership_type_id` (delegate to the same services `MembershipApplicationService::getApplicationSchema()` uses). Implement. Pass. Commit.

### Task 1C.5: ApiEndpointDescriptionsSeeder

**Files:** Modify `database/seeders/ApiEndpointDescriptionsSeeder.php`; run it.

- [ ] Add the three endpoints using the exact entry shape `['method' => 'GET', 'uri' => 'api/v1/member-types', 'description' => '...']` — **`uri` has NO leading slash** (matched against `ApiEndpoint` by bare `api/v1/...`); not `path`. → `php artisan db:seed --class=ApiEndpointDescriptionsSeeder` → commit. (Mandatory rule: API change ⇒ seeder update in same commit. **Wave 1C is the sole owner of `ApiEndpointDescriptionsSeeder` among Wave-1 tracks** — no other track edits it.)

**Wave 1C DoD:** public page + API serve member types; `--filter MemberTypeApi`/`PublicMembers` green; API tester seeded. Review-agent pass; **browser verify** `/members`; **live curl** the 3 endpoints on a deployed tenant after merge; merge gate + deploy (mobile Wave 3 depends on this being live).

---

## Wave 1D — eSewa approval-gate fix (independent, can start with Wave 0)

**Branch:** `fix/esewa-approval-gate`

> **Real structure of `EsewaController::verify()` success path (~L154-168) — read before fixing:**
> - `if ($membershipRequest->status === 'approved')` → `markAsPaid` + `onboardingService->handle()`. **Correct, keep.**
> - `elseif ($membershipRequest)` → **force-sets `status='approved'`** (+ reviewed timestamps) and onboards. **This is the bug** — it approves ANY non-approved request on payment, including *unreviewed self-service* (`pending_review`).
> - `MembershipOnboardingService::shouldOnboard()` (~L160) guards on `status==='approved'` AND `payment_status ∈ [paid, not_required]` (plus a `pending` + `grace_expires_at` case).
> - **Three real states reach this branch** — the fix must distinguish them, NOT blanket-skip:
>   1. `pending_review` (unreviewed self-service) → the bypass to CLOSE: mark paid, do **not** approve/onboard.
>   2. `awaiting_payment` (admin already reviewed and issued the invoice — see `RequestPayments::createInvoice()` ~L99-106; the manual-slip equivalent `RequestPayments::approvePayment()` ~L121-126 *does* promote `awaiting_payment → approved`) → must promote to `approved` + onboard, else eSewa payers silently never onboard (**regression**).
>   3. `approved` → handled by the first `if`.
> - Rationale note: auto-approve types are already `status='approved'` (set in `MembershipApplicationService` ~L295) **before** any payment callback, so they flow through the first `if` — the `elseif` never served them.

### Task 1D.1: Failing tests — three states

**Files:** Test `tests/Feature/Membership/EsewaApprovalGateTest.php`.

- [ ] **Step 1 — three tests:**
  (a) **bypass closed:** `auto_approve=false`, application `pending_review` (self-service, no admin review), simulate successful eSewa verify → assert `invoices.status='paid'` + `membership_requests.payment_status='paid'` BUT `status` stays `pending_review` and NO `Member` row is created.
  (b) **no regression (admin-gated):** `auto_approve=false`, admin issued the invoice so `status='awaiting_payment'`, eSewa verify → assert `status='approved'`, payment paid, and a `Member` IS created.
  (c) **no regression (auto-approve):** `auto_approve=true` so `status='approved'` pre-payment, eSewa verify → `Member` IS created.
- [ ] **Step 2 — run, expect fail** (current `elseif` force-approves case (a) too).

### Task 1D.2: Fix `verify()` — three-way logic

- [ ] **Step 3 — implement:** in the success path keep the `if ($status === 'approved')` branch unchanged. Rewrite the `elseif ($membershipRequest)` branch to:
  - always `InvoiceService::markAsPaid(...)` (sets `payment_status='paid'`);
  - **if `status === 'awaiting_payment'`** → promote to `'approved'` (set reviewed timestamps as `approvePayment()` does), then `$onboardingService->handle($membershipRequest->fresh())`;
  - **else (`pending_review`)** → do NOT change `status`; do NOT onboard (the bypass is closed; the request now shows as *paid, pending review* in the admin queue).
  Do not blindly call `handle()` for the `pending_review` case relying on `shouldOnboard()` alone — be explicit, and key the branch on `awaiting_payment`, not "any non-approved status."
- [ ] **Step 4 — run, expect pass** (all three). Run `--filter Membership` + `--filter Esewa` for regression.
- [ ] **Step 5 — commit** `app/Http/Controllers/Api/V1/Payments/EsewaController.php tests/Feature/Membership/EsewaApprovalGateTest.php`

**Wave 1D DoD:** unreviewed self-service eSewa payment → paid + pending review (no auto-onboard); admin-gated `awaiting_payment` eSewa payment → approved + onboarded (no regression); auto-approve unaffected. Review-agent pass (security-sensitive — emphasize). Merge gate. **Riskiest prod change — deploy attentively, verify with Wave 5 eSewa leg.**

---

## Wave 2 — Backfill (board/founding → member_type_entries)

**Branch:** `feature/member-types-backfill`

### Task 2.1: Idempotent backfill command

> **Iteration template:** `app/Console/Commands/AccountingBackfillMembershipIncome.php` — already does safe per-tenant iteration (`tenancy()->initialize($tenant)` / `tenancy()->end()`, a `--tenant=` option, transaction-aware connection handling). Copy its structure.

**Files:** Create `app/Console/Commands/BackfillMemberTypeEntries.php` (signature `member-types:backfill {--tenant=} {--dry-run}`); Test `tests/Feature/MemberTypes/BackfillMemberTypeEntriesTest.php`.

- [ ] **Step 1 — failing test:** seed `board_members` + `founding_members` rows, run the backfill; assert each becomes a `member_type_entries` row under the right type, with the **explicit column→slug map**:
  - **board:** `full_name_en→name_en`, `full_name_ne→name_ne`, `role_title_en→role_title_en`, `role_title_ne→role_title_ne`, `bio_en→bio_en`, `bio_ne→bio_ne`; preserve `photo_path`, `photo_file_id`, `publish_status`, `published_at`, `order_index`.
  - **founding:** same **minus** `role_title_*` (founding has no role title).
  - Store the source id as `values['_source_id']` for idempotency. Running twice does not duplicate (skip if an entry with that `_source_id` already exists for that type).
- [ ] **Step 2 — fail.**
- [ ] **Step 3 — implement** the command: ensure the two `member_types` exist (call `MemberTypeSeeder` first), then map rows per the column→slug map; `--dry-run` reports source vs target counts per type and writes nothing; `--tenant=` limits to one tenant, else iterate all (AccountingBackfillMembershipIncome pattern). Read `founding_members`/`board_members` defensively.
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 2.2: Run across tenants (manual deploy step — NOT a migration)

- [ ] **DoD:** after Wave 0+1 deployed, on the VPS run a dry-run first: `docker compose exec -T app php artisan member-types:backfill --tenant=ncda --dry-run` → confirm `board_members`==target-board and `founding_members`==target-founding counts. Then the real run per tenant (or all): `docker compose exec -T app php artisan member-types:backfill` (drop `--dry-run`). Re-verify count parity on `ncda`. **Old tables are NOT dropped here** — that's Wave 4, a separate later deploy.

**Wave 2 DoD:** backfill idempotent + verified on a real tenant; old data intact. Review-agent pass; merge gate; run backfill in prod; verify.

---

## Wave 3 — Mobile (NCDA Flutter)

**Branch:** `feature/member-types-mobile` (in `fewaoms_clients_apps/ncda`). Depends on Wave 1C deployed (live endpoints on `ncda.fewaoms.com`).

> Anchors: registration wizard `lib/features/membership_application/` (cubit step machine; `_FieldsStep` renders ALL fields as `TextFormField` — the gap to fix); cubit holds `Map<String,String> fieldValues` + `updateFieldValue(String,String)` and submits the string map directly (state-shape change needed for typed values — Task 3.2a); repo template `membership_catalog_repository.dart` (closest analog; envelope is already unwrapped → read `response.data['items']`, single-nested, NOT `data['data']['items']`); models `membership_term.dart`, `completion_schema.dart` (`RegistrationFieldSchema` parses `fieldType`+`options`); directory `lib/features/members/` (tabs from `/members/categories`, already accepts a `membershipTypeId` filter in `listMembers()`); status surface `application_status_card.dart`. **`test/` ALREADY EXISTS** with ~208 tests + helpers (`test/helpers/pump_app.dart`, `test/flutter_test_config.dart`) + `bloc_test` + `mocktail` in `pubspec.yaml` — reuse them. Prod base URL `https://ncda.fewaoms.com` (all flavors; isolate during testing via `--dart-define=APP_BASE_URL=...`). Prod pkg `com.fewatechnologies.oms_ncda`.

### Task 3.0: Reuse existing test harness (no new harness)

- [ ] Read an existing test as the template (e.g. `test/features/membership_application/view/membership_application_guard_test.dart`) and note its mock/`ApiClient`/`bloc_test`/`mocktail` setup + `test/helpers/pump_app.dart`. All new mobile tests below follow these conventions. **Do NOT scaffold a new harness or a `1+1` smoke test** — the repo already has one. Run `flutter test` once to confirm the baseline is green before starting.

### Task 3.1: Member-types models + repository

**Files:** Create `lib/features/member_types/models/member_type_summary.dart`, `member_type_entry.dart`; `lib/features/member_types/data/member_types_repository.dart`; Test `test/features/member_types/member_types_repository_test.dart`.

- [ ] Failing test (mock `ApiClient` per existing test helpers) → `fetchTypes(locale)` GETs `/api/v1/member-types`, parses **`response.data['items']`** (single-nested — the client already unwraps the envelope) → `List<MemberTypeSummary>`; `fetchEntries(slug, locale)` parses entries the same way. Implement following `membership_catalog_repository.dart`. Pass. Commit.

### Task 3.2a: Widen cubit field-value state (own sub-task — touches the submit contract)

**Files:** Modify `membership_application_cubit.dart` + `_state.dart`; Test extend the cubit test.

- [ ] **Step 1 — failing test:** `updateFieldValue` accepts non-string values (date/bool/selected-option) and `submit()` serializes them to the exact strings the backend `/membership/application` expects (date→ISO `yyyy-MM-dd`, bool→`"1"`/`"0"` or per backend, select→option value). Assert the serialized payload.
- [ ] **Step 2 — fail.**
- [ ] **Step 3 — implement:** change `Map<String,String> fieldValues` → `Map<String,dynamic>` (and `updateFieldValue(String, dynamic)`); add a `_serializeFieldValues()` used in `submit()`. Keep the wire payload identical to today for text fields (no backend change).
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 3.2b: Typed field renderer

**Files:** Create `lib/features/membership_application/view/widgets/dynamic_field.dart`; Modify `_FieldsStep` in `membership_application_page.dart`; Test `test/features/membership_application/dynamic_field_test.dart`.

- [ ] **Step 1 — failing widget test:** given a `RegistrationFieldSchema` of each `fieldType`, the renderer shows: `text/number/email/phone`→`TextFormField` (typed keyboard/validators), `date`→date picker, `select`/`radio`→dropdown from `options`, `checkbox`→switch, `location`→province/district/local-level cascade (reuse the professional locations repo/widgets). Asserts the right widget renders + the value flows to the cubit (via the 3.2a `dynamic` updater).
- [ ] **Step 2 — fail.**
- [ ] **Step 3 — implement** `DynamicField` switching on `fieldType`; replace `_FieldsStep`'s blanket `TextFormField` with `DynamicField`.
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 3.3: Member types in registration

**Files:** Modify the select-type step + cubit to source registration-mode types from `/api/v1/member-types` (filter `mode=registration` + `registration_open`), then fetch the type's schema via `/member-types/{slug}/registration-schema`; Test.

- [ ] **Step 1 — failing test:** the wizard lists registration member types; selecting one loads its typed schema and renders typed fields + documents; submit posts to the unchanged `/membership/application` with the resolved `membership_type_id`.
- [ ] **Step 2 — fail.**
- [ ] **Step 3 — implement.** Concrete `has_types:false` guard: when `membershipConfig.hasTypes == false`, set `selectedMembershipTypeId` from the resolved default type id BEFORE allowing submit (today it stays null → submit blocked at cubit L226). 
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 3.4a: Switch directory tab source to member types

**Files:** Modify `lib/features/members/` bloc + repo to build tabs from `/api/v1/member-types` instead of `/members/categories`; reuse the existing `membershipTypeId` filter in `listMembers()` for registration tabs; Test.

- [ ] Failing test → tabs come from `/member-types` (ordered, public_visible); category tabs are **replaced, not coexisting** (§16.2); registration tab filters members by the type's `membership_type_id`. Implement. Pass. Commit.

### Task 3.4b: Dual-render tab body (curated entries vs members)

**Files:** Modify the members tab body to branch on `mode`; Test.

- [ ] Failing test → a curated tab renders entry cards (from `/member-types/{slug}/entries`), a registration tab renders member cards (existing `MemberSummary` list); correct card shape per mode. Implement. Pass. Commit.

**Wave 3 DoD:** `flutter test` green; `flutter analyze` clean; build the **production** flavor (`flutter build apk --flavor production -t lib/main_production.dart`; signing needs `key.properties`+`temp-release.jks` — build from a provisioned checkout, not a bare worktree). Review-agent pass; emulator verify (Wave 5). Merge gate. APK release is a deliberate separate beat.

---

## Wave 4 — Retirement deploy (separate, gated; AFTER 1B/1C/2 verified live)

**Branch:** `chore/retire-board-founding`

### Task 4.1: Remove board/founding code paths

**Files:** Remove `app/Livewire/Admin/Board/*`, `app/Livewire/Admin/Founding/*` + views + routes; remove board/founding sections from `MembersDirectory` + `public/members.blade.php` (now served via member types); remove `BoardSeeder` from `DatabaseSeeder`; Test `tests/Feature/...` updated.

- [ ] **Step 1 — `grep` ALL consumers** (`rg -i "board.member|founding.member|BoardMember|FoundingMember|admin.board|admin.founding"`). List every hit; each must be removed or repointed. (Rule: after deleting a relation, grep all consumers — 3 prior cascading 500s.)
- [ ] **Step 2 — failing/updated tests** reflect removal; run suite.
- [ ] **Step 3 — remove** code; keep `BoardMember`/`FoundingMember` **models** until the table drop (4.2) is deployed, to avoid load errors mid-deploy.
- [ ] **Step 4 — pass. Step 5 — commit.**

### Task 4.2: Drop old tables (final migration)

**Files:** Create `database/migrations/tenant/2026_06_2x_000000_drop_board_founding_tables.php` (drop `board_members`, `founding_members`); remove the models; regenerate schema dump.

- [ ] Failing test (assert tables gone after migrate) → migration (`Schema::dropIfExists`) → remove models → `tenants:dump-schema` + `composer schema:check` → pass → commit. **Deploy as its own release, after Wave 2 backfill verified in prod.**

**Wave 4 DoD:** no board/founding code/tables; everything served via member types; suite green; schema dump committed. Review-agent pass; merge gate; deploy; verify `/members` + admin unaffected.

---

## Wave 5 — Production E2E verification (manual, after deploy) — FINAL GATE

> The NCDA app has zero automated tests; this wave is the **full manual production run** you asked for: the entire chain from the superadmin field builder → API → mobile app → registration → payment → membership approval, verified in **both the app and the admin panel**, on **production** (`ncda.fewaoms.com`, prod-flavor emulator). Use the standard test credentials from memory (`reference_test_credentials`). Reuse the **booted** emulator (`adb devices` first; don't spawn a second AVD).

Checklist (each a checkbox; capture a screenshot per ✓):

- [ ] **Superadmin → create a registration type** "Volunteer" with: 2 custom fields (a `text` and a `select`), 1 document requirement, payment off OR on (run both), approval **required**. Confirm `membership.has_types=true` + `default_type_id` got set.
- [ ] **Superadmin → create a curated type** "Advisory Committee" with `name`, `photo`, `bio`; add 2 entries; publish one.
- [ ] **Public site (`/members`)** shows Board, Founding (from backfill), Advisory (curated, published only), and the registration types' members — via the new dynamic render + dropdown nav.
- [ ] **API live curl:** `/api/v1/member-types`, `/member-types/advisory-committee/entries`, `/member-types/volunteer/registration-schema` return the expected envelopes.
- [ ] **Mobile (prod flavor) registration:** register a new user → wizard lists "Volunteer" → typed fields render (select shows a dropdown, not a text box) → upload the document → (if payment) pay via **manual slip** AND, separately, via **eSewa**.
- [ ] **eSewa approval-gate (the fix):** after eSewa payment on the approval-required Volunteer type, the app shows **awaiting approval / paid** (NOT auto-approved); the admin panel shows the request as **paid, pending review** with NO member yet created.
- [ ] **Admin approval:** approve the application in the tenant admin → `Member` + membership term created → ID card issued.
- [ ] **App reflects approval:** within ~15s the app's status card flips to **approved**; the You-tab shows member profile + member code + type.
- [ ] **Manual-slip path** also reaches approval the same way.
- [ ] **Mobile directory:** tabs come from member types; curated shows entry cards, registration shows members; no duplicate tabs.
- [ ] **Regression:** an existing Regular/Lifetime registration + payment still works end-to-end (no pipeline regression).

**Wave 5 DoD:** every box ✓ with evidence. File a short verification report under `docs/superpowers/` and notify the user (desktop notification per global rule). Only after this is the feature "done."

---

## Self-Review

**Spec coverage:** every spec section maps to a wave — data model→W0; superadmin tab+field builder→W1A; tenant admin dropdown+entries→W1B; public+API→W1C; mobile→W3; migration/retirement→W2+W4; testing→per-task + W5; the three decisions (field-admin retire→1A.5, eSewa→1D, mobile renderer→3.2) each have tasks; spec §16 resolved in Contracts §G.

**Placeholder scan:** novel artifacts (migrations, models, services, API, eSewa fix, backfill) have full code or exact column/method contracts; component clones name the exact template file:line + the precise adaptations + the key test; no "TBD/handle edge cases/similar to".

**Type consistency:** names fixed in Contracts §K and reused verbatim across waves (`MemberType`, `MemberTypeEntry`, `MemberTypeService`, `MemberTypePublicService`, `MemberTypeCache`, `EntryTable`/`EntryForm`, route `api.v1.member-types.*`, mobile `MemberTypeSummary`).

## Consolidated risks / landmines (from research)

1. **eSewa force-approve** — fixed in W1D; verified in W5.
2. **`code_numeric ['33','_DF_']` hardcoded** exclusions in `MembersDirectory`/`CatalogService` — new public render uses `public_visible`, not code_numeric; don't reintroduce the coupling.
3. **3 public cache namespaces + API caches** — `MemberTypeCache` is the new one; flush on write (model `booted()`); old namespaces removed with the old render in W4.
4. **Schema-dump CI gate** — regenerate + commit after every tenant migration (W0.5, W4.2) or PR fails.
5. **Mobile: all-fields-as-text** (fixed W3.2); **`has_types:false` submit bug** (ensure type id set, W3.3); **all flavors hit prod URL** (use `--dart-define=APP_BASE_URL` to isolate during testing).
6. **`period_months` not in any type form** — include it when creating registration types from superadmin (W1A.2).
7. **Retire field/doc screens** must `grep` consumers (W1A.5); **drop tables** must `grep` consumers (W4.1) — keep models until table-drop deploy.
8. **Parallel worktrees** touching shared files: W1A/W1B both touch membership-area views — sequence the MembershipPage edit (W1B) vs any superadmin-only edits (W1A) so they don't collide; they're in separate files, but rebase W1B on W1A if both land same day.

## Out of scope (YAGNI)

Rebuilding registration/payment/renewal (reused); per-tenant-admin schema editing (superadmin-only by decision); migrating/removing `member_categories` (kept for backward-compat); uploaded icon assets (fixed key set); a general form engine beyond §E palette (Form Generator stays separate).
