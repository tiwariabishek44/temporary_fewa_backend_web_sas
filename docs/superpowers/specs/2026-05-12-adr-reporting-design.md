# ADR Reporting Module — Design Spec

- **Status:** Approved (brainstorming)
- **Date:** 2026-05-12
- **Author:** tech.fewa@gmail.com (with Claude)
- **Module key:** `adr_reporting`
- **Initial tenant:** NCDA (Nepal Chemists & Druggists Association)
- **Reference mockups:** Yellow Card Nepal — Pharmacovigilance App (11-screen mobile flow + ADR process flowchart)

## Goal

Provide a regulator-friendly Adverse Drug Reaction (ADR) reporting workflow inside FewaOMS:

1. NCDA member pharmacies submit ADR reports from a mobile app (Flutter).
2. Reports land in the NCDA tenant's admin panel for review and feedback.
3. NCDA admin manually exports reports to share with the Department of Drug Administration (DDA) — no DDA API integration in v1.
4. Pharmacy receives notifications when admin sends feedback or closes the report.

## Scope

### In scope (v1)
- New module `adr_reporting` registered in `config/modules.php`, superadmin-installable per tenant.
- New table `sector_pharma_dda_info` (1:1 with members) for DDA license + pharmacist-in-charge info; extensible for future pharmacy-sector fields.
- 4 new tables: `adr_reports`, `adr_report_attachments`, `adr_report_feedback`, `adr_report_counters`.
- 7 REST endpoints under `/api/v1/adr/*` (Sanctum-authed except `/meta`).
- 3 admin Livewire pages: report list, report detail (with feedback composer), export builder.
- 1 admin settings tab for feedback templates.
- 4 new permissions (`adr.reports.view|feedback|transition|export`).
- Flutter feature module in `clients_apps/ncda/lib/features/adr/` with 5-step submission wizard, My Reports, mock-mode toggle.
- Reuse of existing Notification + DeviceToken (FCM push) infrastructure.
- API tester sync (`ApiEndpointDescriptionsSeeder` updated in same commit per project rule).

### Out of scope (v1)
- Guidelines page (mockup tile is placeholder; will reuse `cms_pages` module later).
- News & Alerts page (mockup tile is placeholder; will reuse News module later).
- DDA API push / E2B (R3) WHO VigiBase XML export.
- Bilingual content (English-only — explicit deviation from project's "bilingual first" convention).
- Server-side drafts (drafts live client-side only).
- Editing or deleting reports after submission (immutable; admin can correct on behalf).
- Multiple suspected drugs per report (one drug, free-text reaction).
- Follow-up reports linked to originals.
- SMS notifications (in-app + FCM push only).
- PDF export (CSV only in v1).
- Offline submission queue (drafts only).

## Locked decisions (from brainstorming Q&A)

| # | Decision |
|---|---|
| Q1 | Reporter = NCDA Member (pharmacy). FK: `adr_reports.member_id`. Eligibility = active membership + pharmacy DDA license set. |
| Q2 | No DDA API integration. Admin exports CSV/PDF and forwards out-of-band. |
| Q3 | Module is superadmin-installable per tenant. `default_install: false`, `default_sectors: ['*']`. No new sector. |
| Q4 | ADR module owns Report ADR + My Reports only. Guidelines and News & Alerts are placeholders that will reuse existing modules later. |
| Q5 | Data model: one suspected drug per report; reaction is free-text (no normalized reaction list). |
| Q6 | Workflow: `submitted` → `under_review` → `reviewed`. Admin sends feedback messages; first feedback auto-transitions to `under_review`. Final close = "Mark as Reviewed" + final notification. |
| Q7 | Tracking ID format: `ADR-{YYYY}-{NNNNNN}` (year-reset, hardcoded `ADR` prefix). |
| Q8 | Attachments: max 3 files, 5 MB each, all common image mimes (jpg/jpeg/png/gif/webp/heic/heif/bmp) + PDF. Private storage, signed URL controller. |
| Q9 | Reports immutable after submission. No edit, no delete from anywhere. Admin can correct on behalf via separate admin-only endpoint (deferred unless needed). |
| Q10 | English-only. No `_en`/`_ne` field pairs. Form labels in English, user input in English (or whatever language pharmacist types — single text field). |
| Q11 | Pharmacy DDA fields live in new table `sector_pharma_dda_info` (1:1 with member), namespaced for future sector-pharma extensions. |

## Architecture overview

### File layout

```
app/Models/
├── AdrReport.php
├── AdrReportAttachment.php
├── AdrReportFeedback.php
└── PharmacyDdaInfo.php          # table: sector_pharma_dda_info

app/Http/Controllers/Api/V1/Adr/
├── AdrReportController.php
└── AdrPublicMetaController.php

app/Http/Requests/Api/V1/Adr/
└── SubmitAdrReportRequest.php

app/Http/Resources/Api/V1/Adr/
├── AdrReportResource.php
└── AdrReportSummaryResource.php

app/Livewire/Admin/Adr/
├── ReportListPage.php
├── ReportDetailPage.php
└── ReportExportPage.php

app/Services/Adr/
├── AdrReportService.php          # submit, transition, snapshot pharmacy info
├── AdrFeedbackService.php        # send feedback + fire notification
├── AdrExportService.php          # CSV builder
└── PharmacyEligibilityService.php

app/Support/Adr/
└── TrackingId.php                # ADR-{YYYY}-{NNNNNN} via adr_report_counters

config/
├── modules.php                    # +1 entry: 'adr_reporting'
└── adr.php                        # NEW: enums, attachment limits

database/migrations/
├── *_create_sector_pharma_dda_info_table.php
├── *_create_adr_report_counters_table.php
├── *_create_adr_reports_table.php
├── *_create_adr_report_attachments_table.php
└── *_create_adr_report_feedback_table.php

database/seeders/
├── AdrPermissionsSeeder.php
└── ApiEndpointDescriptionsSeeder.php  # AMENDED: 7 new endpoints

resources/views/admin/adr/
resources/views/livewire/admin/adr/

routes/
├── tenant-api.php                 # +/api/v1/adr/* routes
└── tenant-web.php                 # +admin /adr/* routes

tests/Feature/Api/V1/Adr/
tests/Feature/Admin/Adr/
tests/Unit/Services/Adr/
tests/Unit/Support/Adr/

# Mobile (parallel track)
clients_apps/ncda/lib/features/adr/
├── data/{models,repositories,datasources}/
├── domain/{entities,usecases}/
└── presentation/{bloc,pages,steps,widgets}/
```

### Module registry entry (`config/modules.php`)

```php
'adr_reporting' => [
    'name' => 'ADR Reporting',
    'description' => 'Adverse Drug Reaction reporting for pharmacies. Members submit reports via mobile; admin reviews and exports for DDA.',
    'icon' => 'shield-exclamation',
    'color' => 'red',
    'category' => 'Documents',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => null,
    'requires' => ['members'],
],
```

## Data model

### `sector_pharma_dda_info`
1:1 with members. Extensible namespace for future pharmacy-sector fields.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `member_id` | bigint FK → `members.id` | unique, cascade on delete |
| `dda_license_no` | varchar(64) | nullable, indexed |
| `pharmacist_in_charge_name` | varchar(255) | nullable |
| `pharmacist_in_charge_phone` | varchar(32) | nullable |
| `created_at`, `updated_at` | timestamps | |

### `adr_report_counters`
Race-safe per-year sequence source for tracking IDs.

| Column | Type | Notes |
|---|---|---|
| `year` | smallint PK | e.g., 2026 |
| `last_seq` | int unsigned | atomically incremented inside a transaction |
| `created_at`, `updated_at` | timestamps | |

### `adr_reports`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `tracking_id` | varchar(20) | unique, indexed (e.g., `ADR-2026-000123`) |
| `member_id` | bigint FK → `members.id` | indexed |
| `status` | enum(`submitted`, `under_review`, `reviewed`) | default `submitted`, indexed |
| `submitted_at` | timestamp | |
| `reviewed_at` | timestamp | nullable |
| `patient_initials` | varchar(20) | |
| `patient_age` | smallint unsigned | |
| `patient_gender` | enum(`male`, `female`, `other`) | |
| `patient_weight_kg` | decimal(5,2) | nullable |
| `drug_name` | varchar(255) | |
| `drug_strength_dose` | varchar(120) | nullable |
| `drug_route` | varchar(60) | nullable, see `config/adr.php` enum |
| `therapy_from` | date | nullable |
| `therapy_to` | date | nullable |
| `reaction_description` | text | required, free text |
| `reaction_onset_date` | date | nullable |
| `seriousness` | enum(`serious`, `non_serious`) | required |
| `outcome` | varchar(60) | nullable, see `config/adr.php` enum |
| `other_medicines` | text | nullable |
| `medical_history` | text | nullable |
| `other_comments` | text | nullable |
| `pharmacy_name_snapshot` | varchar(255) | captured at submit time |
| `dda_license_snapshot` | varchar(64) | captured at submit time, nullable |
| `created_at`, `updated_at` | timestamps | |

Indexes:
- `(member_id, status, submitted_at desc)` for "my reports"
- `(status, submitted_at desc)` for admin queue

No `deleted_at` column — immutability enforced at schema level.

### `adr_report_attachments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `adr_report_id` | bigint FK → `adr_reports.id` | cascade, indexed |
| `disk` | varchar(20) | default `private` |
| `path` | varchar(255) | |
| `original_name` | varchar(255) | |
| `mime_type` | varchar(100) | |
| `size_bytes` | int unsigned | |
| `created_at`, `updated_at` | timestamps | |

3-file cap enforced at request validation, not DB. Files served via existing `files.private` signed-URL controller.

### `adr_report_feedback`
Append-only audit log of admin → pharmacy messages.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `adr_report_id` | bigint FK → `adr_reports.id` | cascade, indexed |
| `admin_user_id` | bigint FK → `admin_users.id` | |
| `message` | text | |
| `read_at` | timestamp | nullable, set when reporter views |
| `created_at`, `updated_at` | timestamps | |

## REST API surface

Base: `https://<tenant>.fewaoms.com/api/v1`
Auth: `Authorization: Bearer <sanctum_token>` (existing member login flow).

**Envelope** (per `App\Support\Api\ApiResponse`):

Success (HTTP 2xx):
```json
{
  "data": <object|array>,
  "meta": <object>,
  "error": null
}
```

Error (HTTP 4xx/5xx):
```json
{
  "data": null,
  "meta": { "request_id": "..." },
  "error": {
    "code": "STRING_CODE",
    "message": "Human-readable message",
    "details": { "field_name": ["validation message"] }
  }
}
```

There is no `success` boolean — HTTP status code is authoritative. Errors are always a single `error` object (not an array). Field-level validation errors live under `error.details` keyed by field name (Laravel `MessageBag` shape).

### Endpoint matrix

| # | Method | Path | Auth | Purpose |
|---|---|---|---|---|
| 1 | GET | `/adr/meta` | none | Form metadata (enums + limits). Cache 24h client-side. |
| 2 | GET | `/adr/eligibility` | required | Whether logged-in member can submit. |
| 3 | POST | `/adr/reports` | required | Submit new report (multipart for attachments). |
| 4 | GET | `/adr/reports` | required | List my reports (paginated). |
| 5 | GET | `/adr/reports/{tracking_id}` | required | Show report + feedback thread. |
| 6 | GET | `/adr/reports/{tracking_id}/attachments/{id}` | required | Get signed download URL. |
| 7 | POST | `/adr/reports/{tracking_id}/feedback/read` | required | Mark all feedback as read. |

### Submit request fields (`POST /adr/reports`)

| Field | Type | Required | Constraints |
|---|---|---|---|
| `patient_initials` | string | yes | max:20 |
| `patient_age` | int | yes | 0–150 |
| `patient_gender` | enum | yes | `male\|female\|other` |
| `patient_weight_kg` | decimal | no | 0–500 |
| `drug_name` | string | yes | max:255 |
| `drug_strength_dose` | string | no | max:120 |
| `drug_route` | enum | no | `oral\|intravenous\|intramuscular\|subcutaneous\|topical\|inhalation\|rectal\|ophthalmic\|other` |
| `therapy_from` | date `YYYY-MM-DD` | no | — |
| `therapy_to` | date | no | ≥ `therapy_from` |
| `reaction_description` | string | yes | max:5000 |
| `reaction_onset_date` | date | no | — |
| `seriousness` | enum | yes | `serious\|non_serious` |
| `outcome` | enum | no | `recovered\|recovering\|not_recovered\|recovered_with_sequelae\|fatal\|unknown` |
| `other_medicines` | string | no | max:2000 |
| `medical_history` | string | no | max:2000 |
| `other_comments` | string | no | max:2000 |
| `attachments[]` | file | no | max 3, 5 MB each, mimes: jpg/jpeg/png/gif/webp/heic/heif/bmp/pdf |

### Error code reference

| Code | HTTP | When | `error.details` shape |
|---|---|---|---|
| `VALIDATION` | 422 | Field-level validation failure | `{field_name: ["message", ...]}` (Laravel default) |
| `MEMBERSHIP_INACTIVE` | 403 | Member not active when submitting | `{}` |
| `NO_DDA_LICENSE` | 403 | Pharmacy missing DDA license number | `{}` |
| `MODULE_DISABLED` | 403 | Tenant doesn't have ADR module installed | `{}` |
| `UNAUTHENTICATED` | 401 | No / invalid bearer token | `{}` |
| `NOT_FOUND` | 404 | Report not owned by caller, or attachment not found | `{}` |

### Sample payloads for mobile mocks

**Submit success (HTTP 201):**
```json
{
  "data": {
    "tracking_id": "ADR-2026-000123",
    "status": "submitted",
    "submitted_at": "2026-05-12T10:30:00Z",
    "report": { "...": "full AdrReportResource" }
  },
  "meta": {},
  "error": null
}
```

**Validation error (HTTP 422):**
```json
{
  "data": null,
  "meta": { "request_id": "abc-123" },
  "error": {
    "code": "VALIDATION",
    "message": "The given data was invalid.",
    "details": {
      "patient_age": ["The patient age field is required."],
      "attachments.0": ["The file must not exceed 5 MB."]
    }
  }
}
```

**Eligibility 403 (HTTP 403):**
```json
{
  "data": null,
  "meta": { "request_id": "abc-123" },
  "error": {
    "code": "MEMBERSHIP_INACTIVE",
    "message": "Your NCDA membership is not active.",
    "details": {}
  }
}
```

**Empty list (HTTP 200):**
```json
{
  "data": [],
  "meta": { "next_cursor": null, "prev_cursor": null, "per_page": 20 },
  "error": null
}
```

Mobile team places these under `clients_apps/ncda/assets/mocks/adr/*.json` as initial fixtures. Each fixture should declare the HTTP status code in its filename (e.g., `submit_success_201.json`, `submit_validation_422.json`).

## Admin panel (NCDA tenant)

### Routes
- `GET /admin/adr/reports` → `ReportListPage` (Livewire)
- `GET /admin/adr/reports/{tracking_id}` → `ReportDetailPage`
- `GET /admin/adr/reports/export` → `ReportExportPage`
- `GET /admin/settings/adr` → settings tab (feedback templates)

### Permissions

| Permission | Bundled in role |
|---|---|
| `adr.reports.view` | ADR Reviewer (default), Tenant Admin |
| `adr.reports.feedback` | ADR Reviewer, Tenant Admin |
| `adr.reports.transition` | ADR Reviewer, Tenant Admin |
| `adr.reports.export` | Tenant Admin only by default |

`AdrPermissionsSeeder` registers permissions and an `ADR Reviewer` role bundle.

### List page (`/admin/adr/reports`)
- Columns: tracking_id, pharmacy name, patient initials, drug name, seriousness badge, status, submitted_at, action
- Filters: status (multi-select), seriousness, date range, pharmacy autocomplete, drug name search
- Bulk-select → "Export selected as CSV"
- Empty state: "No ADR reports yet."

### Detail page (`/admin/adr/reports/{tracking_id}`)
Single scrollable page (matches member-detail style):
1. **Report card** — read-only patient/drug/reaction/additional fields + attachment thumbnails (download via signed URLs).
2. **Pharmacy card** — name, address, phone, DDA license, contact pharmacist; link to member detail page.
3. **Feedback thread** — append-only timeline (oldest first), composer at bottom. Sending fires:
   - Insert `adr_report_feedback` row
   - Status auto-transitions `submitted → under_review` (if not already)
   - Notification (in-app + FCM push) to reporter
4. **Status actions** — "Mark as Reviewed" button (enabled only when status = `under_review`). Sets `reviewed_at`, transitions to `reviewed`, fires `adr.report_closed` notification.

### Export page (`/admin/adr/reports/export`)
- Same filter UI as the list page
- "Generate CSV" button — streams CSV download (no server-side persistence)
- PDF export deferred to v2

### Settings tab (`/admin/settings/adr`)
- Default feedback templates (canned admin responses)
- Module status (read-only)

### Navigation
New top-level admin nav entry: **"ADR Reports"** under the Documents category. Hidden via middleware when `adr_reporting` is not installed for the tenant.

## Mobile app (Flutter — `clients_apps/ncda`)

### Feature module: `lib/features/adr/`

```
data/
├── models/{adr_meta, adr_eligibility, adr_report_summary, adr_report_detail, adr_report_draft, adr_feedback}.dart
├── repositories/{adr_repository, adr_repository_impl, adr_repository_mock}.dart
└── datasources/{adr_api, adr_local_storage}.dart

domain/
├── entities/
└── usecases/{submit_report, load_my_reports, load_report_detail, check_eligibility, load_meta, manage_drafts}.dart

presentation/
├── bloc/{adr_meta, eligibility, reports_list, report_detail, submit_wizard, drafts}_bloc.dart
├── pages/
│   ├── adr_dashboard_page.dart           # mockup screen 2
│   ├── submit_wizard_page.dart           # hosts 5 steps
│   ├── steps/{patient, drug, reaction, additional, review}_step.dart
│   ├── submission_success_page.dart      # mockup screen 8
│   ├── my_reports_page.dart              # mockup screen 9
│   ├── report_detail_page.dart           # full detail + feedback thread
│   └── eligibility_blocked_page.dart
└── widgets/{report_status_badge, attachment_picker, stepper_header, feedback_thread}.dart
```

### Mock-mode toggle
- `--dart-define=USE_MOCK_ADR=true` switches DI to `AdrRepositoryMock`.
- Fixtures under `clients_apps/ncda/assets/mocks/adr/*.json` editable by Flutter team during backend development.
- Single DI registration line decides real vs mock — no scattered `if (mock)` checks in BLoCs.

### Local-only drafts
- Hive box `adr_drafts`, auto-saved on each step transition.
- Draft count badge on Report ADR tile.
- On submit success → draft purged.
- On submit network failure → draft retained, toast: "Saved as draft. Try again when online."
- No conflict resolution (drafts never sync).

### Attachment picker
- Bottom sheet: Camera / Gallery / Document.
- `image_picker` for camera + gallery (multi-select to 3 cap).
- `file_picker` filtered to PDF for documents.
- Client-side validation enforces 3-file/5MB/mime limits before upload.
- HEIC kept as-is; server accepts.

### Dashboard tile placement
- "Report ADR" tile on existing NCDA member home.
- Tap → call `GET /adr/eligibility`. If `eligible: true` → ADR sub-dashboard with 4 tiles. If `eligible: false` → `eligibility_blocked_page`.
- Guidelines and News & Alerts tiles render as "Coming soon" placeholders in v1.

### Notifications integration
- Reuse existing `DeviceToken` + FCM infra.
- Push payload: `{type: "adr.feedback", tracking_id, preview}` and `{type: "adr.report_closed", tracking_id}`.
- Tap → deep-link to `report_detail_page` with that tracking ID.
- `has_unread_feedback` flag from list response drives badge dot.

## Cross-cutting concerns

### Tracking ID race-safety
Use `adr_report_counters` table inside a DB transaction:
```
BEGIN
  SELECT last_seq FROM adr_report_counters WHERE year = :year FOR UPDATE
  UPDATE adr_report_counters SET last_seq = last_seq + 1 WHERE year = :year
  -- (or INSERT if year row doesn't exist yet)
COMMIT
```
Format: `sprintf('ADR-%d-%06d', $year, $seq)`.

### Notifications
- New types: `adr.feedback`, `adr.report_closed`.
- Rendered using existing `Notification` model with `data` JSON column carrying `tracking_id` and message preview.
- Push delivery only if `DeviceToken` exists for the member.

### Module gating middleware
Reuse existing `CheckModuleEnabled` middleware:
```
Route::prefix('adr')->middleware(['module:adr_reporting'])->group(...)
```
- API routes: middleware returns 403 with `MODULE_DISABLED`.
- Admin routes: middleware returns 404 (per existing project pattern).

### API tester sync (mandatory)
All 7 endpoints must be appended to `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit per the project's non-negotiable rule. Local sync command:
```bash
php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

### Bilingual deviation
ADR is the only tenant-facing feature in English-only mode. Future reviewers should be aware this is intentional (locked Q10) and not an oversight. If reverted, every form label, enum label, and seeded permission name needs `_en`/`_ne` pairs.

## Testing strategy

### Backend (PHPUnit)
| Test | What |
|---|---|
| `tests/Unit/Support/Adr/TrackingIdTest` | Year-reset, race-safety (concurrent inserts → no collisions), format compliance |
| `tests/Unit/Services/Adr/AdrReportServiceTest` | Status transitions, snapshot capture at submit, attachment cap |
| `tests/Unit/Services/Adr/PharmacyEligibilityServiceTest` | Each `reason_code` path |
| `tests/Feature/Api/V1/Adr/SubmitReportTest` | Multipart submit, validation matrix, eligibility 403s, module-disabled 403, attachment mime/size rejection, envelope shape |
| `tests/Feature/Api/V1/Adr/ListReportsTest` | Cursor pagination, status filter, scope (only own), `has_unread_feedback` accuracy |
| `tests/Feature/Api/V1/Adr/ShowReportTest` | 404 on cross-pharmacy access, full resource shape |
| `tests/Feature/Api/V1/Adr/MetaTest` | Public access, all enums present |
| `tests/Feature/Admin/Adr/ReportListPageTest` | Filters, permission gating, bulk export |
| `tests/Feature/Admin/Adr/ReportDetailPageTest` | Send feedback → notification + status auto-transition; mark-reviewed flow |
| `tests/Feature/Adr/ModuleGatingTest` | Module disabled → all routes blocked |

### Mobile (Flutter `flutter test`)
| Layer | Coverage |
|---|---|
| Repository tests | Mock + real repos honor the same contract via shared test suite |
| BLoC tests | Wizard state machine, draft persistence, submit success/failure |
| Widget tests | Each step rendering, attachment picker 3-file cap |
| Integration test (mock mode) | Full happy path: dashboard → wizard → submit → success → list → detail |

## Parallel work strategy

Backend and mobile tracks proceed in parallel after this spec is approved:

- **Backend track:** migrations → models → services → REST controllers → admin Livewire pages → tests → API tester sync.
- **Mobile track:** Flutter feature module against `AdrRepositoryMock` using fixtures derived from this spec → real API wire-up only after backend track lands.

The two tracks share **only the API contract** in this spec as their integration seam. Either side can land first; integration testing happens once both are merged.

## Risks & open questions

- **Tracking ID race-safety** — addressed via `adr_report_counters` table with row-level lock.
- **PHI handling** — reports contain Patient Health Information (initials, age, weight). Tenant DB isolation already provides separation. Private storage for attachments. No new compliance burden beyond existing tenant guarantees.
- **Bilingual deviation** — explicit user decision; flagged here so future reviewers don't treat it as an omission.
- **No DDA API** — admin-mediated CSV export is the entire compliance handoff in v1. If DDA stands up an API later, integration is additive (new service, no schema change).
- **Soft delete** — explicitly absent. If a report needs retraction, admin marks `reviewed` with explanatory feedback. Discuss before adding `deleted_at` later.

## Migration ordering

1. `sector_pharma_dda_info` (depends on `members`)
2. `adr_report_counters`
3. `adr_reports` (depends on `members`)
4. `adr_report_attachments` (depends on `adr_reports`)
5. `adr_report_feedback` (depends on `adr_reports`, `admin_users`)

All migrations include reversible `down()` methods per project convention.

## Acceptance criteria (v1 done)

- [ ] Module `adr_reporting` registered, superadmin can install on NCDA tenant.
- [ ] All 5 migrations run cleanly forward and backward.
- [ ] All 7 REST endpoints respond with documented envelope shape.
- [ ] All 7 endpoints registered in `ApiEndpointDescriptionsSeeder`.
- [ ] Pharmacy member can submit a complete ADR report from Flutter mobile and see it in My Reports.
- [ ] Admin sees report in `/admin/adr/reports`, opens detail, sends feedback, marks reviewed.
- [ ] Pharmacy receives in-app + FCM push notification when feedback is sent.
- [ ] Admin can export filtered reports to CSV.
- [ ] All tests pass.
- [ ] Module disabled for tenant → all admin routes 404, all API routes 403 with `MODULE_DISABLED`.
- [ ] Pharmacy without active membership → submit returns 403 with `MEMBERSHIP_INACTIVE`.
- [ ] Pharmacy without DDA license → submit returns 403 with `NO_DDA_LICENSE`.
- [ ] Reports immutable after submission (no edit/delete endpoints exist).
