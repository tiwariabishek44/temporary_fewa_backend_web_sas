# Rolpali: Form submissions → Membership requests (review gate) + registration as canonical intake

- **Date:** 2026-06-27
- **Tenant:** `rolpali-sewa` (rolpalisewasamaj.org.np, DB `tenantrolpali-sewa`)
- **Status:** Design — awaiting spec review
- **Author:** orchestrated session

## 1. Problem

Rolpali Sewa Samaj collected its membership applications through the **custom Form Builder**
(Form #1 "General Membership Application Form", published, 14 submissions) instead of the
built-in membership pipeline. As a result:

- **0 members, 1 membership request, 1 placeholder membership type** ("Default", `_DF_`, free).
- 10 real applications + 4 test/junk rows sit in `form_submissions` as dead-end leads
  (the Form Builder is view/search/export only — there is **no convert-to-request action**).
- The membership-request flow only captures name/phone/email/address; `registration_fields`
  is **empty**, so it cannot represent what the form already collected (father's name, gender,
  DOB, citizenship number, profession, payment slip, etc.).

Goal: move the 10 real leads into the membership-request **review gate**, make the membership
fields mirror the form, attach each form's payment slip as the request's slip, and make the
membership **registration flow the canonical intake going forward** (retire the custom form).

## 2. Current state (verified on prod, read-only)

- **Form #1** published, 14 submissions (`form_submissions.form_id = 1`).
  - **Real (10):** submission ids `3, 6, 7, 8, 9, 10, 11, 12, 13, 14` — real Devanagari names,
    valid phones/emails.
  - **Junk (4, skip):** ids `1, 2, 4, 5` (`dsad`, `dasda`, `asfdasf`/phone "fasf",
    `dasdad`/phone "dasda").
  - **Payment slips** present on ids `3, 7, 8, 10`. **Photos** present on most real rows.
- **Form #1 fields (18):** `membership_type` (select), `full_name` (req text), `fathers_name`,
  `grandfathers_name`, `gender` (select req), `date_of_birth` (date req), `citizenship_number`
  (textarea req), `permanent_address`, `current_address` (textarea req), `contact_number`,
  `email`, `educational_qualification`, `profession`, `reason_for_joining_the_organization`,
  `social_service_experience`, `applicant_photo_2` (file), `payment_status` (select),
  `payment_slip` (file).
- **All uploaded files** are `files` rows with `scope = private`, `collection = form-uploads`.
- **Membership types:** only "Default" (`_DF_`, free). **`registration_fields`: empty.**
- **`membership_requests`:** 1 row, `pending_review`. **`members`:** 0.

## 3. Decisions (approved)

| # | Decision | Choice |
|---|----------|--------|
| 1 | Feature shape | **One-time bulk import** of the real leads (no ongoing convert-UI). |
| 2 | Field alignment | **Mirror the form as `registration_fields`** (structured, reviewable). |
| 3 | Which rows | **Import 10 real; skip junk ids 1, 2, 4, 5.** |
| 4 | Payment slip | Form `payment_slip` file → request **`payment_slip_file_id`** (the "invoice screenshot" in review). |
| 5 | Membership types | **Create two types: "Lifetime" (Rs 10,000, is_lifetime, paid) and "General" (Rs 500/yr, paid).** Map `lifetime`→Lifetime; `new-general` & `renewal-general`→General. Honorary skipped (unused). |
| 6 | Accounts | **Create a User per applicant**, password `12345678`, `email_verified_at=now`, phone set only when clean+unique (else null). Request links to that user. |
| 7 | Payment status | `payment_status` answer **"already" → paid, Rs 0 due**; **"new"/blank → pending, owes type fee** (Lifetime 10k / General 500). |
| 8 | Review gate | All 10 import as **`status = pending_review`** (the existing gate); admin drives approval/payment from there. |
| 9 | Going forward | **Registration is the canonical intake**: close Form #1; `/register` collects the mirrored fields + offers Lifetime/General. |

### Per-applicant mapping (the 10)

| sub id | name | type | payment_status | amount due | slip |
|--------|------|------|----------------|-----------|------|
| 3 | (lifetime) | Lifetime | pending | 10,000 | ✓ |
| 6 | (lifetime) | Lifetime | paid | 0 | — |
| 9 | Paban kumar Pun magar | Lifetime | paid | 0 | — |
| 14 | (lifetime) | Lifetime | pending | 10,000 | — |
| 7 | (new-general) | General | pending | 500 | ✓ |
| 8 | (renewal-general) | General | pending | 500 | ✓ |
| 10 | (renewal-general) | General | paid | 0 | ✓ |
| 11 | Hukum magar | General | pending | 500 | — |
| 12 | Rudra Mani Gharti Magar | General | pending | 500 | — |
| 13 | (renewal-general) | General | pending | 500 | — |

Renewal applicants (8, 10, 11, 12, 13) are noted as renewals in `review_notes` but assigned the
General type with a fresh term (no prior membership exists in-system).

## 4. Design

### 4.1 Membership types
Create two types (idempotent by `code_numeric`):
- **Lifetime** — `is_lifetime = true`, `payment_mode = paid`, `default_renewal_charge = 10000`,
  `period_months = null`, `name_ne = आजीवन सदस्य`.
- **General** — `is_lifetime = false`, `payment_mode = paid`, `default_renewal_charge = 500`,
  `period_months = 12`, `name_ne = साधारण सदस्य`.

Deactivate the placeholder "Default" (`is_active = false`) so registration offers only the two
real types. Fee logic at import: `payment_status = "already"` → request `payment_status = paid`,
amount due 0; otherwise → `pending`, owes the type fee.

### 4.2 Registration fields (mirror)
The import command creates these `registration_fields` for the tenant, **idempotent by `code`**,
attached to the Lifetime type (`for_membership_type_ids`). Built-in columns are NOT duplicated here.

| code | field_type | label_en | from form field |
|------|-----------|----------|-----------------|
| `fathers_name` | text | Father's Name | `fathers_name` |
| `grandfathers_name` | text | Grandfather's Name | `grandfathers_name` |
| `gender` | select (male/female/other) | Gender | `gender` |
| `date_of_birth` | date | Date of Birth | `date_of_birth` |
| `citizenship_number` | text | Citizenship Number | `citizenship_number` |
| `permanent_address` | text | Permanent Address | `permanent_address` |
| `educational_qualification` | text | Educational Qualification | `educational_qualification` |
| `profession` | text | Profession | `profession` |
| `reason_for_joining` | textarea | Reason for Joining | `reason_for_joining_the_organization` |
| `social_service_experience` | textarea | Social Service Experience | `social_service_experience` |
| `applicant_photo` | file | Applicant Photo | `applicant_photo_2` |

(Exact valid `registration_fields.field_type` values to be confirmed against the model in the
implementation plan; the intent above governs.)

### 4.3 Built-in field mapping (form answer → request column)

| Form answer | `membership_requests` column |
|-------------|------------------------------|
| `full_name` | `name` |
| `contact_number` | `phone` |
| `email` | `email` |
| `current_address` | `user_address` |
| `payment_slip` (file) | `payment_slip_file_id` (re-filed into `payment_slip` collection) |
| `payment_status` ("new") | `payment_status` (`pending`; `not_required` if no slip) |
| all fields in 4.2 | `membership_request_field_values` **and** `custom_field_values` JSON |

**Account creation (per applicant):** create a `User` (`name` = full_name, `email` = form email,
`password = bcrypt("12345678")`, `email_verified_at = now`, `phone` set only when clean+unique
else null, `phone_verified_at = now` when phone set). The request's `user_id` links to it — this
matches the self-service path so `MembershipOnboardingService` reuses the user on approval.

`status = pending_review`, `submitted_via = admin_import`,
`membership_type_id` = Lifetime or General per §3 mapping,
`payment_status` per §3 (paid for "already", pending otherwise),
`submitted_at` = form submission's `submitted_at`,
`source_form_submission_id` = the form submission id (idempotency/provenance).

### 4.4 File handling
- **Payment slip:** the slip file is `private/form-uploads`; the request review screen and
  private-file authorization dispatch by **collection**, so the file must be made available
  under the **`payment_slip`** collection. Approach: use the app's file service to copy/duplicate
  the underlying file into the `payment_slip` collection and point `payment_slip_file_id` at the
  new row (do **not** mutate the form submission's original file). *(Mechanics confirmed in plan.)*
- **Applicant photo:** stored as the value of the `applicant_photo` registration file field so it
  renders in `RequestDetail`. Collection handling mirrors the slip approach as needed.

### 4.5 The review gate (no new code)
Imported rows land in the **existing** `pending_review` workflow. The Rolpali admin reviews each at
`/admin/membership` → **Requests** tab → `RequestDetail`, sees all mirrored fields + the payment
slip, then `approve` → `MembershipOnboardingService` creates the `Member` + `Membership`.
Verify `RequestDetail` renders `custom_field_values`, the registration file fields, and
`payment_slip_file_id`.

### 4.6 Registration as canonical intake (going forward)
- **Close Form #1** (`status = closed`) so it stops accepting submissions; optionally point its
  closed message at `/register`. (Forms #2–#6 are empty drafts — out of scope.)
- `/register` (RegistrationWizard) already renders `registration_fields` dynamically, so creating
  4.2 makes the wizard collect the same field set automatically. With Lifetime as the active type,
  the wizard offers it. **No wizard code change expected** — verify only.

## 5. Safety / idempotency
- Add nullable **`source_form_submission_id`** to `membership_requests` (additive tenant
  migration) → re-runs skip already-imported submissions; each member traces to its source.
- Command supports **`--dry-run`** (prints the full mapping table, writes nothing).
- All writes wrapped per-submission; a single bad row does not abort the batch (logged + skipped).
- Tenant-scoped: command runs in the `rolpali-sewa` tenant context only.

## 6. Implementation shape
Idempotent, tenant-scoped **artisan command** (e.g. `forms:import-submissions-to-membership`
or a Rolpali-specific command), args: `--form=1 --type=Lifetime --skip=1,2,4,5 --dry-run`.
Steps: ensure Lifetime type → ensure registration fields → for each non-junk submission, map +
re-file slip/photo + create request (idempotent on `source_form_submission_id`) → close Form #1.

## 7. Testing
- Build + run in an **isolated worktree against a throwaway test tenant** (replicate Form #1
  fields + a couple of sample submissions incl. one with a slip, one with a photo).
- Assert: 10 requests created, correct columns + field values, slip viewable as `payment_slip`,
  photo rendered, re-run is a no-op, junk skipped, `--dry-run` writes nothing.
- **Adversarial review** of the diff before any prod run.

## 8. Rollout (control gates)
1. Worktree + branch; implement; tests green.
2. Adversarial review gate passes.
3. **Confirm the exact junk list against the live 10 once more**, then run `--dry-run` on prod and
   share output.
4. **Prod run only with explicit per-run approval** (writes production data).
5. Verify in `/admin/membership` Requests tab (10 rows, slips/photos visible); confirm Form #1
   closed and `/register` collects the mirrored fields.

## 9. Follow-on phases (after the import)

These were requested alongside the import; they are **separate workstreams** and Phase 2 needs its
own short design (it adds new UI/config), so it is NOT bundled into the Phase-1 import command.

- **Phase 2 — Payment QR + details.** Add an admin-configurable **payment QR code image +
  payment details** (bank/eSewa account text) surfaced in the membership payment step, so
  applicants (esp. the 7 "new" payers) can scan, pay, and upload a slip — replicating how the
  current form handled payment. Likely per-tenant `AppSetting`/settings + a payment-step partial.
  *Design separately before building.*
- **Phase 3 — Mobile (APK) parity.** Surface the same payment QR + details in the membership
  payment screen of the mobile apps. **Scope of "all apps" to be confirmed** (which white-label
  apps) before touching multiple Flutter repos.
- **Phase 4 — Web tests.** Feature/unit tests for the import command (mapping, idempotency,
  dry-run, file re-collection, account creation) and for the Phase-2 payment-QR surface.

## 10. Resolved defaults
- Lifetime `payment_mode` = **paid**, fee **10,000**; General **paid**, fee **500**;
  "already paid" → 0 due.
- Deactivate "Default" type = **yes**.
- Form #1 after import = **close**.
- `registration_fields.field_type` exact enum values — confirm against model during planning.

## 11. Key references
- Membership: `app/Models/{MembershipRequest,Member,Membership,MembershipType}.php`;
  `app/Livewire/Admin/Membership/{MembershipPage,RequestDetail,RequestTable}.php`;
  `app/Services/Membership/MembershipOnboardingService.php`;
  migration `database/migrations/tenant/2025_10_08_005502_create_membership_requests_table.php`.
- Forms: `app/Models/{Form,FormField,FormSubmission}.php`;
  `app/Services/Forms/FormSubmissionService.php`; `app/Support/Forms/AnswerRenderer.php`.
- Registration fields: `registration_fields` table; `membership_request_field_values`;
  `app/Livewire/Public/RegistrationWizard.php`.
- Private files: `/files/private/{path}` collection-dispatch authorization (PR#50).
