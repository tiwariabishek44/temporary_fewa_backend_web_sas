# Form Generator — Design Spec

**Date:** 2026-06-10
**Module key:** `form_generator`
**Status:** Approved (brainstorm) → implementation planning
**Branch:** `feature/form-generator`

---

## 1. Summary

A tenant-admin **module** that lets an admin build custom forms, publish each as a
**shareable public link** (`/forms/{slug}`) that anyone can submit without logging in,
collect the submissions into a shared store rendered as a **spreadsheet-style table whose
columns are derived from the form's fields**, export to CSV/XLSX, and **auto-link each
submission to a member by phone-number lookup**.

The module is gated per tenant exactly like `loans` / `medicines` (registry entry +
`module:form_generator` middleware). It introduces **no runtime DDL** — the "table with
custom columns" is a *rendered projection* of the form's field definitions over each
submission's `answers` JSON, mirroring the existing `RegistrationField` →
`MembershipRequestFieldValue` pattern.

### Decisions locked during brainstorming

| Decision | Choice |
|---|---|
| Submission storage | **Shared table + rendered columns** (no runtime DDL) |
| Answer storage shape | **Hybrid**: `answers` JSON map **+** real indexed key columns (`member_id`, `respondent_phone`, `submitted_at`) |
| "Links" meaning | (a) shareable **public form URL**, (b) a **URL/link field type**, (c) **member-link by phone lookup** |
| Audience | **Anonymous public via shareable link only** — **no** mobile/API submission surface in MVP |
| Field types | text, textarea, number, email, phone, **url**, date, select, radio, checkbox, **file/image**, **location cascade** |
| Public render tech | **Server-rendered Blade + plain POST + vanilla JS** (public layout has no Alpine/Livewire) |
| Admin builder tech | **Livewire + SortableJS** (mirrors `App\Livewire\Admin\BusinessDirectory\FieldsConfig`) |

---

## 2. Scope

### In scope (MVP)

- Admin **form builder** (Livewire drag-drop field editor) with bilingual labels.
- 12 **field types** (above), including choice options, file/image upload, and the
  Nepal province/district/local-level cascade.
- **Public form page** + submit (anonymous, server-rendered, vanilla JS cascade + file preview).
- **Submissions store** (hybrid JSON + key columns), no runtime DDL.
- **Submissions admin table** with columns derived from the form's fields, search, detail view.
- **CSV + XLSX export** (PHPSpreadsheet — already in the stack).
- **Member linking** by phone-number lookup.
- **Spam protection**: honeypot + submit-time trap + rate-limit throttle.
- **Module registry** entry, per-tenant gating, RBAC permissions.

### Out of scope (deliberately → Phase 2)

- Mobile/API submission (`/api/v1/*`) — audience was public-link-only, so no API surface,
  and therefore **no `ApiEndpointDescriptionsSeeder` changes**.
- Conditional / branching logic; multi-page wizard forms.
- Linking forms **to each other** (lookup relationships between forms).
- Respondent self-edit / magic-link receipts.
- CAPTCHA / hCaptcha / reCAPTCHA.
- Webhooks / outbound integrations / payment fields / e-signature.

---

## 3. Data model (3 tenant tables — `database/migrations/tenant/`)

> All tables live in the **tenant** database. No `connection` override on the models
> (they ride the dynamically-set tenant connection, like `Loan` / `Professional`).

### 3.1 `forms`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `slug` | string, **unique** | public URL segment (`/forms/{slug}`); generated from title, collision-safe |
| `title_en` | string | required |
| `title_ne` | string nullable | optional (bilingual: EN required, NE optional) |
| `description_en` | text nullable | |
| `description_ne` | text nullable | |
| `status` | enum(`draft`,`published`,`closed`) | default `draft`; documented in migration comment |
| `opens_at` | datetime nullable | submissions allowed only at/after this (Kathmandu tz → UTC, see gotcha) |
| `closes_at` | datetime nullable | submissions blocked at/after this |
| `max_submissions` | unsignedInt nullable | hard cap; null = unlimited |
| `member_match_field_id` | bigint nullable FK→`form_fields` | which phone field drives member linking (nullable to break circular create order) |
| `success_message_en` | text nullable | shown after submit; falls back to a default |
| `success_message_ne` | text nullable | |
| `notify_emails` | json nullable | admin addresses to email on new submission |
| `settings` | json nullable | future-proofing (e.g. `one_per_phone`) |
| `created_by` | bigint FK→`admin_users` | |
| `timestamps` | | |
| `softDeletes` | | |

Indexes: unique(`slug`), index(`status`).

### 3.2 `form_fields`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `form_id` | bigint FK→`forms` cascade | |
| `key` | string | snake_case, **unique per form** (`unique(form_id, key)`); the JSON map key |
| `type` | enum | the 12 types (§4) — documented in migration comment |
| `label_en` | string | required |
| `label_ne` | string nullable | optional |
| `placeholder_en` / `placeholder_ne` | string nullable | |
| `help_en` / `help_ne` | string nullable | |
| `options_json` | json nullable | choice fields: `[{value, label_en, label_ne}]` |
| `validation_json` | json nullable | `{required, min, max, regex, ...}` |
| `is_required` | bool default false | |
| `settings_json` | json nullable | file: `{accept[], max_kb, multiple}`; location: `{deepest_level}` |
| `sort_order` | int default 0 | gaps of 10 for insert flexibility (matches `FieldsConfig`) |
| `timestamps` | | |

Index: `(form_id, sort_order)`.

### 3.3 `form_submissions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `form_id` | bigint FK→`forms` cascade | |
| `member_id` | bigint nullable FK→`members` nullOnDelete | set when phone matches a member |
| `respondent_phone` | string nullable | normalized; **indexed** for the lookup |
| `respondent_name` | string nullable | denormalized for the list column |
| `answers` | json | source of truth: `{field_key: value}` (file→`files.id`/array; location→`{province_id,district_id,local_level_id}`) |
| `ip_address` | string nullable | |
| `user_agent` | string nullable | |
| `submitted_at` | datetime | |
| `created_at` | | (no `updated_at` needed; immutable record — but keep timestamps for convention) |

Indexes: `(form_id, submitted_at)`, `(form_id, respondent_phone)`, `(member_id)`.

> **Files:** a file-field value is a `files.id` (or array of ids). Uploads go through the
> existing `FileUploader` into collection **`form-uploads`**, **scope `private`** (anonymous
> strangers control the bytes — private is the safe default). Admins download via the
> existing signed-file controller. Known limitation: `files` has no `user_id` (see memory
> `reference_file_id_ownership_gap`); acceptable here because these files are admin-only via
> signed URLs and never re-served to other respondents.

---

## 4. Field type catalog

Reuse the field-type vocabulary already used by `BusinessListingFieldDefinition` /
`RegistrationField`. Each type defines: how it renders (public Blade partial), how it
validates (rule fragment), and how its value serializes into `answers`.

| Type | Value in `answers` | Validation fragment | Render notes |
|---|---|---|---|
| `text` | string | `string,max:N` | text input |
| `textarea` | string | `string,max:N` | textarea |
| `number` | numeric | `numeric,min,max` | number input |
| `email` | string | `email` | email input |
| `phone` | string | `string,phone-ish` | tel input; candidate for `member_match_field_id` |
| `url` | string | `url` | url input ("links" = link field type) |
| `date` | Y-m-d string | `date` | date input (Kathmandu tz note for datetime) |
| `select` | string (one option value) | `in:options` | `<select>` |
| `radio` | string (one option value) | `in:options` | radio group |
| `checkbox` | array of option values | `array, each in:options` | checkbox group (multi) |
| `file` | `files.id` or `[ids]` | `file,mimes,max` | file input; private upload; preview via vanilla JS |
| `location` | `{province_id, district_id, local_level_id}` | `exists:provinces/districts/local_levels` | 3 dependent selects; cascade via public JSON endpoints |

A **dynamic validation builder** (`DynamicFormRequest` or a `FormValidationRuleBuilder`
service) compiles `form_fields` → a Laravel rules array at submit time.

---

## 5. Module registration, routing & RBAC

### 5.1 Registry (`config/modules.php`)

Add a `'form_generator'` entry mirroring `business_directory`:

```php
'form_generator' => [
    'name' => 'Form Generator',
    'description' => 'Build custom forms, share public links, collect & export submissions.',
    'icon' => 'list-checks',          // phosphor (default — tweakable)
    'color' => '#0EA5E9',             // default — tweakable
    'category' => 'Engagement',       // default — tweakable
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => null,        // INTENTIONAL: null so unbilled tenants aren't 404'd
                                      // (see memory project_plan_gate_unbilled)
    'permissions' => [
        'form_generator.view', 'form_generator.create', 'form_generator.update',
        'form_generator.delete', 'form_generator.publish',
        'form_generator.submissions.view', 'form_generator.submissions.export',
    ],
    'routes' => ['admin_prefix' => 'admin/forms'],   // no api_prefix
    'requires' => [],
    'version' => 1,
],
```

Permissions seeded by `RolesAndPermissionsSeeder`.

### 5.2 Admin routes (`routes/tenant-web.php`, `module:form_generator` group)

| Method | URI | Component / action | Permission |
|---|---|---|---|
| GET | `admin/forms` | `Livewire\Admin\Forms\FormsTable` | `form_generator.view` |
| GET | `admin/forms/create` | `Livewire\Admin\Forms\FormBuilder` | `form_generator.create` |
| GET | `admin/forms/{form}/edit` | `Livewire\Admin\Forms\FormBuilder` | `form_generator.update` |
| GET | `admin/forms/{form}/submissions` | `Livewire\Admin\Forms\SubmissionsTable` | `form_generator.submissions.view` |
| GET | `admin/forms/{form}/submissions/export` | `Admin\FormSubmissionExportController` | `form_generator.submissions.export` |

### 5.3 Public routes (`routes/tenant-web.php` public group — **no auth**, `module:form_generator`, throttled)

| Method | URI | Action | Notes |
|---|---|---|---|
| GET | `/forms/{form:slug}` | `Web\PublicFormController@show` | gated: published ∧ within open/close ∧ under cap |
| POST | `/forms/{form:slug}` | `Web\PublicFormController@submit` | `throttle:forms-submit`; honeypot; dynamic validation |
| GET | `/forms/locations/districts` | `Web\FormLocationController@districts` | `?province=` ; `throttle` |
| GET | `/forms/locations/local-levels` | `Web\FormLocationController@localLevels` | `?district=` ; `throttle` |

> **Collision check (must verify in implementation):** confirm `/forms` is free in the
> public route group before finalizing the prefix; fall back to `/f/{slug}` if taken.

---

## 6. Admin UX (Livewire)

- **FormsTable** — list with status badge, live submission count, **copy public link**
  button, publish/close toggle, create/edit/delete (soft delete). Layout `layouts.dashboard`,
  tenant design tokens (`text-text`, `bg-brand-primary`, sharp edges — see memory
  `feedback_tenant_admin_design_tokens`).
- **FormBuilder** — two regions:
  - *Form meta*: titles, description, success message, schedule (`opens_at`/`closes_at`),
    `max_submissions`, notify emails, and a **member-match field** picker (lists the form's
    phone fields).
  - *Field list*: **SortableJS drag-drop** (like `FieldsConfig`) with an add/edit-field
    modal (type, bilingual labels, placeholder/help, options for choice types, validation,
    required, file/location settings). Reorder persists `sort_order`.
- **SubmissionsTable** — **columns generated from `form_fields`** (label_en headers),
  paginated, searchable by phone/name, a **member-link indicator** (linked member name or
  "unlinked"), row → detail panel, file cells as **signed download links**, and an
  **Export** button (CSV / XLSX).

## 7. Public UX (server-rendered, vanilla JS)

Mirrors `PublicRemovalRequestController` / `PublicContactController`:

- `show()` renders the form in **`layouts.public`** with theme tokens; one Blade partial per
  field type. **Vanilla JS** (no Alpine) drives the location cascade (fetch
  districts/local-levels from the public JSON endpoints) and file-preview. A hidden
  **honeypot** field + a render-time **timestamp trap** are embedded.
- `submit()` → `FormSubmissionService`:
  1. Drop silently if honeypot filled or submit is implausibly fast (bot).
  2. Build dynamic validation rules from `form_fields`; on failure redirect back with errors
     + old input (note: file inputs can't repopulate — acceptable, matches platform).
  3. Store any uploaded files (private, `form-uploads`).
  4. Assemble `answers` JSON; normalize the member-match phone → set `respondent_phone`,
     `respondent_name`, and `member_id` (unique match only; ambiguous/none → null + unlinked).
  5. Create the `form_submissions` row.
  6. Email `notify_emails` (failures swallowed + logged — never break the public submit).
  7. Redirect back with the `success_message` flash.
- Closed / not-yet-open / over-cap / unpublished → a friendly **closed state** (and 404 for
  unknown slug or module disabled).

## 8. Member linking by phone

`forms.member_match_field_id` (default at create: the first `phone` field, if any). On
submit the matched field's value is normalized (strip spaces/`+`, last-N-digits compare to
match platform phone storage) and looked up against `members` / `users`. **Link only on a
unique match**; ambiguous or no match → `member_id` null. `respondent_phone` is always
recorded.

## 9. Spam / abuse, bilingual, files

- **Spam:** honeypot + submit-time trap + `throttle` on POST & cascade endpoints; optional
  `max_submissions`. (CAPTCHA → Phase 2.)
- **Bilingual:** `_en` required, `_ne` optional; public render uses current locale, falls
  back to `_en`.
- **Files:** `FileUploader`, collection `form-uploads`, **private** scope, signed-URL admin
  download; per-field `accept`/`max_kb`/`multiple` from `settings_json`.

---

## 10. Component boundaries (isolation)

| Unit | Responsibility | Depends on |
|---|---|---|
| `Form`, `FormField` models + `FormBuilder` Livewire | **definition** — build & order fields | admin guard, SortableJS |
| `FormValidationRuleBuilder` + `FormSubmissionService` | **intake** — validate, store files, assemble answers, member-link | `FileUploader`, location models |
| `PublicFormController` + `FormLocationController` + Blade partials + vanilla JS | **public render & submit** | `layouts.public` |
| `FormSubmissionsQuery` + `FormSubmissionExport` (CSV/XLSX) | **reporting** — rendered table & export | PHPSpreadsheet |

Each is independently testable with a clear interface; no unit reaches into another's internals.

---

## 11. Testing plan

**Unit**
- `FormValidationRuleBuilder`: each field type → correct rules (required/min/max/options/file/location).
- Phone normalization + member match (unique/ambiguous/none).
- `answers` assembly (incl. checkbox arrays, location objects, file ids).
- Export formatting (column order from fields; file cells as references).

**Feature**
- Admin builder CRUD via Livewire (create form, add/reorder/delete fields, publish/close).
- Public `show()` gating: draft → 404; closed/expired/over-cap → closed state; module off → 404.
- Public `submit()`: happy path; validation errors; honeypot drop; file upload; location
  cascade values persisted; member-link set on matching phone.
- Export returns CSV/XLSX with expected headers/rows.

> Tenancy test caveat (memory `feedback_tenant_api_tests_404_locally`): these are **web +
> Livewire** routes (not `/api/v1`), so they're testable in the tenant context; follow the
> per-worktree test-DB setup from `feedback_parallel_worktree_testing`.

---

## 12. Phasing (suggested build order)

1. **Migrations + models** (`forms`, `form_fields`, `form_submissions`) + module registry
   entry + permissions + nav.
2. **Admin builder** (FormsTable + FormBuilder with drag-drop) — definition layer.
3. **Public render + submit** (PublicFormController, partials, vanilla-JS cascade,
   FormSubmissionService, member-link) — intake layer.
4. **Submissions table + export** — reporting layer.
5. **Hardening**: spam traps, gating edge cases, tests green, browser verification.

Phases 2–4 each have a clear interface to the data layer and can be parallelized across
subagents once Phase 1 lands.

---

## 13. Open defaults (override anytime)

- Icon `list-checks`, color `#0EA5E9`, category `Engagement`.
- File uploads **private** (admin-only via signed URL).
- Member-match field defaults to the first phone field.
- Publish scheduling + `max_submissions` **included** in MVP (cheap, on the `forms` row).
- `one_per_phone` deferred to `settings` (Phase 2 toggle).
