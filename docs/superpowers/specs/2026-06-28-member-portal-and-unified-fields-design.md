# Member portal redesign + unified custom-fields + registration enhancements

- **Date:** 2026-06-28
- **Status:** Design — for approval, then parallel execution
- **Driver:** Rolpali Sewa Samaj rollout; applies platform-wide (all tenants)

## Goal
One **synced, scalable custom-fields system** (SSOT = `registration_fields`) rendered + validated + stored identically across **web registration, mobile app, admin manual-add, and admin import**; plus a **Facebook-style mobile-first member portal** (you-page), a **verified-only ID-card page**, **registration enhancements** (applicant photo, optional payment slip, payment QR + screenshot), and **browser web-push notifications** (incl. a registration-complete notification).

## Architecture: custom fields = "tables → fields", one source of truth

- **SSOT:** `registration_fields` (code, field_type, label_en/ne, options, validation_rules, `for_membership_type_ids`, is_active, order_index). The field SET for a membership type is defined ONCE here and consumed everywhere.
- **Add `file` field type** to `registration_fields` (currently: text/number/email/phone/date/select/radio/checkbox/location). This makes **applicant photo** and any document/screenshot a first-class synced field. File answers store a `files.id`; rendered as upload control (web/mobile) and as a signed preview (admin/you-page) via the existing private-file controller.
- **Value storage (uniform across surfaces):**
  - Request stage: `membership_request_field_values` rows (request_id, registration_field_id, value) **+** `membership_requests.custom_field_values` JSON mirror (already the pattern).
  - Member stage (post-approval): values carried onto the member (reuse onboarding; copy file answers like applicant photo → `members.profile_photo_file_id` where mapped).
- **Surfaces that MUST render the identical schema for a given type:**
  1. **Web register** — `RegistrationWizard` (already reads `registration_fields`). Add `file` rendering.
  2. **Mobile app** — registration field schema must be exposed via API (extend/confirm the unified-registration schema endpoint) and rendered by the Flutter apps incl. `file`.
  3. **Admin manual add** — `MemberCreate` (already reads `registration_fields`). Add `file` rendering.
  4. **Admin import** — the importer maps form answers → `registration_fields` (done for Rolpali); keep generic.
- **One renderer/validator/value-resolver shared** server-side: a single `RegistrationFieldRenderer`/validator (the dashboard work already added a `RegistrationFieldRenderer`) used by you-page, admin RequestDetail, and exports so labels/values render identically everywhere. Validation rules built once from `validation_rules` and applied on web + API.
- **API-tester sync** for any new/changed `/api/v1/*` (the field-schema + file-upload endpoints).

## Workstreams (parallelizable; WS1 is the backbone others depend on)

### WS1 — Unified custom-fields backbone (do first; others build on it)
- Add `file` to `registration_fields.field_type` (+ `FieldType`/validation/UI everywhere it's enumerated).
- Ensure the **field schema API** for mobile returns the active fields (with type incl. `file`, options, validation, required) for a membership type; add file-upload handling for mobile (upload → file id → answer). API-tester sync.
- Shared server-side render/validate/value-resolve used by web wizard, admin manual-add, admin RequestDetail, you-page, exports.
- Tests: schema identical across web/API/admin for a type; file field validates + stores a file id; value resolves to a signed preview.

### WS2 — Registration enhancements (web + mobile), depends on WS1
- **Applicant photo**: a `file` registration field (or built-in) collected at register on web + mobile; copied to member profile on approval.
- **Optional payment slip**: payment step allows submit WITHOUT a slip ("pay later / in person") → request lands pending/awaiting_payment; slip optional on web + mobile.
- **Payment QR + details**: show the org QR (Phase-2 `AppSetting`) on the payment step (web already; mobile via meta/config) + the optional screenshot upload. Ensure Rolpali has an active **manual-slip `PaymentMethod`** so the step appears.
- Single password + eye (already shipped) retained.
- Tests: full Rolpali field parity at register (all 18 ex-form fields present), optional-slip path, QR renders, photo stored.

### WS3 — Facebook-style mobile-first you-page, depends on WS1 (field display)
- Hero: cover banner (`users.profile_banner_file_id`/`profileBannerUrl()`) + avatar (member/user photo) + name + member_code + membership type + verified badge.
- Below: member info sections (the data we store — profile + submitted custom fields via the shared renderer + submission status, reusing the just-shipped `SubmissionSummary`).
- Mobile-first, app-like; member **bottom nav** (`app-bottom-nav`) extended: You / ID Card / Notifications / (existing). Responsive.
- Tests: hero renders cover+avatar+info; nav items present; mobile + desktop.

### WS4 — Verified-only ID-card page, depends on WS3 (nav)
- New member route `/dashboard/id-card` + Livewire page rendering the member's digital ID card (reuse admin card template/config).
- Gated: visible/accessible ONLY when verified (`User.is_member && Member.is_active`); otherwise hidden from nav + route returns a friendly "not verified yet" state.
- Tests: verified member sees card; non-verified blocked/hidden.

### WS5 — Web-push notifications + registration-complete notification
- **Browser web-push**: service worker + VAPID keys + permission prompt + web FCM token registration + send path (reuse `NotificationDispatcher` PUSH channel for web tokens). Settings/opt-in on the you-page.
- **In-app feed** surfaced on you-page (bell + unread badge, reuse `User/Notifications/Feed`).
- **Registration-complete notification**: dispatch a `membership_request_submitted` notification (IN_APP + PUSH) on submit (web + mobile) → "Application received".
- API-tester sync for the web-token registration endpoint.
- Tests: registration dispatches the notification; web token registers; feed shows it.

## Cross-cutting
- Bilingual (en/ne) everywhere; tenant design tokens; NPR only.
- Each WS: own worktree + own test-DB pair (avoid contention); TDD; adversarial review; branch-verify commits (explicit paths); API-tester sync where APIs change.
- Mobile (Flutter) parts of WS1/WS2/WS5 = PRs across the 6 apps (releases = user), built once + replicated (reuse the gothpada-reference pattern).

## Rollout / gates
- Build WS1 first (backbone), then WS2–WS5 in parallel on top.
- Deploy gate: confirm before each prod merge+deploy (no auto-deploy assumed for this batch unless authorized).
- Post-deploy: configure Rolpali (manual-slip PaymentMethod + admin uploads QR) + verify end-to-end (register → QR + optional slip → request → you-page shows fields + status → approve → ID card + notification).

## Open decisions (sensible defaults; correct at review)
- Applicant photo as a **`file` registration field** (scalable) vs a built-in profile-photo step — default: `file` registration field (fits the SSOT ask), mapped to member photo on approval.
- Web-push delivery via **FCM-web** (reuse existing FCM infra) vs standalone VAPID/web-push — default: FCM-web (one push stack).
