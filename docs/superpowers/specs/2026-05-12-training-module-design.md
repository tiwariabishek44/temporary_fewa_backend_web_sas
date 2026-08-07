# Training Module — Design Spec

**Date:** 2026-05-12
**Status:** Approved, pending implementation plan
**Module key:** `training`

## Purpose

Tenants need to publish training programs — collections of files and external links — that users can enroll in with one click, mark as complete with one click, and receive a completion certificate generated through the existing Certificates module. No per-lesson progress tracking, no quizzes.

## Scope

**In scope**
- CRUD for training programs and training categories (admin web)
- Mixed materials per training: uploaded files **and** external links (e.g., YouTube), arbitrary count, drag-to-reorder
- Per-training access tier: `public` / `registered` / `member`
- Single-click enrollment by mobile app users
- Single-click self-declared completion
- Automatic certificate issuance on completion via existing Certificates module
- Admin view of enrollments per training (read-only)
- Mobile API endpoints for browse, enroll, complete, list-my-enrollments, download-certificate
- Notifications on enrolled and completed events (in-app feed + mobile push)

**Out of scope**
- Per-material progress tracking
- Quizzes or assessments
- Member-facing web portal (mobile-only for end users)
- Admin-driven completion approval (members self-declare)
- Public-website listing pages (public tier is "visible in mobile app without login", not "rendered on the public website")
- Capacity limits, start/end dates, prerequisites between trainings

## Module registry

Add to `web/config/modules.php` (the canonical module registry, loaded by `App\Support\Modules\ModuleRegistry`):

```php
'training' => [
    'name' => 'Training',
    'description' => 'Training programs with enrollment, materials, and completion certificates.',
    'icon' => 'academic-cap',
    'color' => 'indigo',
    'category' => 'Documents',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => 'documents',
    'requires' => ['certificates'],
],
```

Superadmin panel keeps the per-tenant sector/install overrides as it does for every other module.

## Data model

All four tables live in the **tenant** database. Naming follows the existing News / Notices / LegalDocument conventions.

Per the codebase's "Bilingual First" rule (CLAUDE.md), all user-facing string fields are stored as `_en` / `_ne` pairs. `_en` is required, `_ne` is nullable, mirroring the `events` / `news` / `notices` pattern.

### `training_categories`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `name_en` | string | |
| `name_ne` | string, nullable | |
| `slug` | string, unique | generated via `GeneratesUniqueSlugs` |
| `description_en` | text, nullable | |
| `description_ne` | text, nullable | |
| `order_index` | int | reorderable in admin |
| `is_active` | bool, default true | |
| timestamps | | |

### `trainings`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `training_category_id` | fk → `training_categories.id`, restrict on delete | |
| `title_en` | string | |
| `title_ne` | string, nullable | |
| `slug` | string, unique | |
| `summary_en` | string, nullable | |
| `summary_ne` | string, nullable | |
| `description_en` | text, nullable | rich text |
| `description_ne` | text, nullable | rich text |
| `cover_image_path` | string, nullable | tenant disk |
| `access_tier` | enum (`public`, `registered`, `member`) | |
| `certificate_template_id` | fk → `certificate_templates.id`, nullable, set null on delete | null = no cert issued |
| `is_published` | bool, default false | |
| `published_at` | timestamp, nullable | |
| `order_index` | int | |
| timestamps | | |
| `deleted_at` | softDeletes | |

### `training_materials`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `training_id` | fk → `trainings.id`, cascade on delete | |
| `type` | enum (`file`, `link`) | |
| `label_en` | string | display title |
| `label_ne` | string, nullable | |
| `file_path` | string, nullable | set when `type=file` |
| `url` | string, nullable | set when `type=link` |
| `order_index` | int | drag-to-reorder |
| timestamps | | |

DB-level check constraint: exactly one of `file_path` / `url` is non-null, consistent with `type`. Enforced in the model via a `saving` event guard if check constraints aren't available cross-DB.

### `training_enrollments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `training_id` | fk → `trainings.id`, cascade on delete | |
| `user_id` | fk → `users.id`, cascade on delete | the authenticated user account |
| `member_id` | fk → `members.id`, nullable, set null on delete | populated when the user is also a member at enroll time |
| `enrolled_at` | timestamp | |
| `completed_at` | timestamp, nullable | |
| `certificate_issue_id` | fk → `certificate_issues.id`, nullable, set null on delete | set when cert generated |
| timestamps | | |

Unique constraint: `(training_id, user_id)` — one enrollment per user per training.

## Backend structure

### Models (`web/app/Models/`)

- `Training` — `belongsTo(TrainingCategory)`, `hasMany(TrainingMaterial)`, `hasMany(TrainingEnrollment)`, `belongsTo(CertificateTemplate)`
- `TrainingCategory` — `hasMany(Training)`
- `TrainingMaterial` — `belongsTo(Training)`
- `TrainingEnrollment` — `belongsTo(Training)`, `belongsTo(User)`, `belongsTo(Member)`, `belongsTo(CertificateIssue)`

### Services (`web/app/Services/`)

- `TrainingAccessService`
  - `canView(?User $user, Training $training): bool`
  - `canEnroll(?User $user, Training $training): bool`
  - Encapsulates the three-tier policy. One source of truth used by admin, Livewire, mobile API.
- `TrainingEnrollmentService`
  - `enroll(User $user, Training $training): TrainingEnrollment`
  - `complete(TrainingEnrollment $enrollment): TrainingEnrollment`
  - On `complete()`: if `training.certificate_template_id` is set, call `CertificateIssuanceService` with the configured template + recipient (the user's member record if present) → persist `certificate_issue_id` on the enrollment → dispatch `TrainingCompleted` notification.

### Admin UI (Livewire, `web/app/Livewire/Admin/Training/`)

Mounted at `/admin/training` and `/admin/training/categories`.

- `CategoryTable` + `CategoryForm` — CRUD for training categories
- `TrainingTable` + `TrainingForm` — CRUD for training programs; `TrainingForm` embeds:
  - a `MaterialsRepeater` sub-component (add file / add link, drag-to-reorder, remove)
  - access-tier radio, certificate-template select, cover-image upload, publish toggle
- `EnrollmentTable` — read-only list of enrollments scoped to one training; filters: completed | pending; columns: user, member code (if any), enrolled_at, completed_at, certificate link

Concerns reused: `AutoAssignsOrderIndex`, `InteractsWithToasts`, `GeneratesUniqueSlugs`.

### Mobile API (`web/app/Http/Controllers/Api/V1/Training/`)

All endpoints under `/api/v1/training`.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/training/categories` | optional | list active categories |
| GET | `/training` | optional | list trainings visible to the caller (filters: category_id) |
| GET | `/training/{slug}` | optional | training detail incl. materials, filtered by `canView` |
| POST | `/training/{slug}/enroll` | required | enroll the authenticated user |
| POST | `/training/enrollments/{id}/complete` | required | mark complete; triggers cert + notification |
| GET | `/training/enrollments` | required | list "my enrollments" with status + cert link |
| GET | `/training/enrollments/{id}/certificate` | required | signed download of the issued certificate PDF |

Every endpoint addition is registered in `ApiEndpointDescriptionsSeeder` in the same commit (per project rule).

### Notifications

- `App\Notifications\TrainingEnrolled` — channels: database + FCM. Subject: "Enrolled in {title}". Deep link to the training in the mobile app.
- `App\Notifications\TrainingCompleted` — channels: database + FCM. Subject: "Certificate ready — {title}". Deep link to the certificate download.

### Convention compliance

- All admin Blade/Livewire views use design tokens: `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, etc. No raw Tailwind color literals. No `dark:` variants. Sharp edges (matches app-slider / notes / app-store screens).
- File uploads go through the existing tenant-disk + signed-download pipeline (`PrivateFileDownloadController` extended to recognize `training_materials` paths if needed, matching how `payment_slip` was added).
- Slugs go through `GeneratesUniqueSlugs`. Sortable lists use `AutoAssignsOrderIndex`. Toasts use `InteractsWithToasts`.
- Plan gating wires through `CheckModuleEnabled` middleware on every `/api/v1/training/*` route, same as other module-gated APIs.

## UX flows

### Admin (web)

1. Settings → App Store → install **Training** (requires Certificates already installed; the existing dependency check enforces this).
2. Sidebar gets **Training** with two children: *Programs* and *Categories*.
3. Admin creates one or more categories, then trainings under them.
4. In the training editor, the materials sub-list lets the admin add any number of file rows and link rows, reorder by drag.
5. Admin picks the access tier, picks a certificate template (or "none"), publishes.
6. The enrollments tab on each training shows who enrolled, who completed, and a link to each issued certificate PDF.

### Mobile app (registered / member user)

1. User opens Training section in the app.
2. Sees the list of trainings visible to them (public + registered if logged in; member-only if a member).
3. Taps a training → detail screen with cover, description, materials list (file rows download to local storage, link rows open in an external browser/YouTube).
4. *Enroll* button → confirms → enrolled state recorded; notification fires.
5. *Mark as Complete* button replaces *Enroll* after enrolling. Tap → confirms → certificate generates if template assigned → toast + push notification "Certificate ready"; deep link opens the cert PDF.

### Mobile app (anonymous viewer)

1. Sees only trainings with `access_tier = public`.
2. Can view description and materials (file downloads + link opens) — no auth needed.
3. Where Enroll would appear, sees "Log in to enroll and get a certificate" call-to-action.

## Testing

Following the existing Feature-test conventions:

- **Models / DB**: factory + migration tests under `tests/Feature/Models/Training*`
- **Services**: `tests/Feature/Services/TrainingEnrollmentServiceTest` (enroll idempotency, complete-issues-cert, complete-no-template-skips-cert), `tests/Feature/Services/TrainingAccessServiceTest` (three-tier matrix × auth states)
- **Admin Livewire**: `tests/Feature/Livewire/Admin/Training/*Test` mirroring the existing AdminMediaAlbumTest / AdminNewsAndNoticesTest style
- **API**: `tests/Feature/Api/V1/Training/*Test` covering each endpoint × each access tier × authenticated/anonymous
- **API tester sync**: `tests/Feature/Database/Seeders/ApiEndpointDescriptionsSeederTest` confirms every new endpoint is registered

## Acceptance criteria

A correct implementation:

1. Installs cleanly via App Store with Certificates as a prerequisite; uninstall toggles the module off (admin nav hidden, API routes 403) — tenant data in the four tables persists, consistent with how every other module's install/uninstall behaves.
2. Admin can create category → training with mixed file+link materials, reorder materials by drag, publish.
3. A mobile user at each access tier sees exactly the trainings they should: anonymous sees only `public`; registered sees `public + registered`; member sees all three tiers.
4. Enroll endpoint is idempotent — second call returns the existing enrollment, not an error.
5. Complete endpoint, when the training has a certificate template, produces a `certificate_issue` row tied to the enrollment and the issued PDF downloads correctly via the signed URL.
6. Complete endpoint with no template still records `completed_at` but does not call the cert service.
7. Notifications fire on both events.
8. All `/api/v1/training/*` endpoints appear in the API tester with parameters and example payloads.
9. Plan-gated tenants without the `documents` capability get a 403 on training endpoints (existing `CheckModuleEnabled` behavior).

## Post-deployment validation

Per project standing rule (test admin panels and APIs after pushing):

1. Walk the admin panel on a real tenant: create category, training, materials, publish, view enrollments tab.
2. Run the multi-tenant API tester against every new `/api/v1/training/*` endpoint and confirm green.
3. Confirm one full end-to-end mobile-app flow on a staging tenant: enroll → complete → certificate downloads.

## Open questions / deferred

None at design time. If quizzes / progress tracking become a need later, the data model accommodates adding a sibling `training_progress` table without rewriting existing tables.
