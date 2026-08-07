# Design — Multi-step, dynamic, mobile-first `/register` wizard

- **Date:** 2026-06-19
- **Branch:** `feature/registration-wizard`
- **Status:** Approved design — pending spec review → implementation plan
- **Author:** orchestrator + reconnaissance subagents

## 1. Goal

Replace the current minimal public registration (name + email + password → dashboard)
with a **single, polished, multi-step membership-registration wizard** at `/register`
that is:

- **Multi-step** with a clear progress stepper.
- **Mobile-first responsive** (looks good at 390px and at desktop widths).
- **Dynamic, not fixed** — the per-membership-type fields and document requirements
  that admins already control drive what the form asks. Add a field/document in admin →
  it appears in the wizard. Nothing about the intake fields is hardcoded in markup.
- **Properly tested** — Livewire component tests + a full-page HTTP smoke test +
  real-browser verification.
- Ends with an **in-wizard payment step** when the chosen membership type requires payment.

This is **not a greenfield build.** The service layer that does the heavy lifting
(validation, persistence, document handling, invoice issuance, payment) already exists
and is tested. The work is a thin, dynamic, mobile-first **UI shell** plus wiring.

## 2. Current state (verified)

### What already exists and is reused as-is

- **Dynamic field engine** — `config/registration_schema.php` seeds `registration_fields`
  (9 field types incl. `location` cascade) + `document_types`. `RegistrationField.for_membership_type_ids`
  (JSON) scopes which fields apply to which membership type.
  - `App\Services\Registration\RegistrationFieldService::activeFieldsForMembershipType(int)` →
    ordered field definitions for a type.
  - `RegistrationFieldService::validateFieldValues(array $values, int $membershipTypeId)` →
    validates + returns values keyed by code (handles `location` province/district/local_level).
- **Document requirements** — `App\Services\Documents\RequirementService::activeRequirementsForMembershipType(int)`
  → required/optional/hidden documents per type (with `allowed_mime`, `max_size_kb`).
- **Submission** — `App\Services\Membership\RegistrationService`:
  - `createAccount(string $name, string $email, string $password): User` — minimal account.
  - `completeProfile(User $user, int $membershipTypeId, array $fieldValues, array $documentData, bool $acceptTerms, ?string $phone): MembershipRequest`
    — validates dynamic fields + documents, creates `MembershipRequest` (`pending_review`),
    writes normalized `MembershipRequestFieldValue` rows + denormalized `custom_field_values` JSON,
    moves uploaded docs from temp → `membership_requests/{id}/`, sets
    `payment_status = requiresPayment() ? 'pending' : 'not_required'`.
- **Closest analog (template to adapt)** — `App\Livewire\User\ProfileCompletion` is a working
  **5-step Livewire wizard** (type → details → phone → documents → review) that renders the dynamic
  fields, does `WithFileUploads` temp storage, and calls `completeProfile()`. Its Blade view
  (`resources/views/livewire/user/profile-completion.blade.php`) is the markup baseline.
- **Location cascade component** — `resources/views/components/registration/location-field.blade.php`
  (province `wire:model.live` → district `wire:model.live` → local_level `wire:model.defer`,
  dynamic `md:grid-cols-{1,2,3}`).
- **Payment stack (PR #158 "applicant-payment")** — reused without gateway rework:
  - `App\Services\Membership\PaymentRequirementResolver::isRequired(MembershipType): bool`
    (respects payments-module toggle + `MembershipType::requiresPayment()`).
  - `App\Services\Membership\ApplicantInvoicePaymentService::currentPayableInvoice(User)` /
    `assertOwnedPayable(User, int)`.
  - `App\Services\Payments\InvoiceService::issueForRequest(...)` / `markAsPaid(...)`.
  - `App\Services\Payments\ManualSlipService::submitSlip($invoice, $file, $userId, ?$account)`.
  - `App\Services\Payments\EsewaGatewayService::initiatePayment($invoice, $method, $successUrl, $failureUrl)`
    → `{ form_url, form_params }` (auto-submit hidden form to eSewa).
  - Public eSewa verify route (`GET /api/v1/payments/esewa/verify`) already validates the
    signature, marks the invoice paid, and (when the request is `awaiting_payment`/`approved`) onboards.
  - `App\Services\Membership\MembershipApplicationService::createApplication(...)` already
    auto-issues the invoice (amount = `MembershipType::default_renewal_charge`, no proration).
- **i18n** — `lang/{en,ne}/registration.php` and `lang/{en,ne}/profile_completion.php` already
  carry step labels, field labels, actions, document strings, terms text, `no_fields`/`no_documents`.
- **Design tokens** — `text-text`, `text-text-muted`, `bg-brand-primary`, `bg-surface`,
  `bg-surface-alt`, `border-border`, `text-danger`, `text-success`. Sharp edges, no `dark:` variants.

### What's missing / the actual problem

- `GET|POST /register` is the minimal flow only (`App\Http\Controllers\Web\RegistrationController`).
- There are **unwired, hardcoded, session-based prep views** (`resources/views/registration/{layout,step-account,step-store,step-documents,step-review}.blade.php`)
  plus matching `App\Http\Requests\Registration\{Account,Store,Document,Submit}StepRequest`
  and a `@deprecated RegistrationService::register()`. They reference routes that don't exist
  and are **dead code** to be removed (see §9).
- The public layout (`resources/views/layouts/public.blade.php`) intentionally loads **only**
  `@vite(['resources/css/app.css','resources/js/app.js'])` — **no `@livewireScripts`/`@livewireStyles`**,
  and **no Alpine is started** on public pages (`resources/js/bootstrap.js` only *registers* an
  `alpine:init` listener; nothing calls `Alpine.start()`).

## 3. Decisions (locked with user)

1. **Unified at `/register`** — one wizard creates the `User` account AND submits the full
   `MembershipRequest`. Account row is created **at submit** (end of review), in one transaction —
   no orphan accounts from abandoned early steps.
2. **Livewire full-page component** for reactivity (type → fields/docs reload, location cascade,
   Livewire temp uploads, per-step server validation).
3. **Payment step included** in the wizard (when the type requires payment).
4. Step order: **type → account → details → documents → review → payment** (type first so the
   dynamic content is known before rendering details/documents).
5. **No phone-OTP step** in v1 (collect phone in the account step; SMS-verify is a later follow-up).
6. **Focused minimal layout** for the wizard (logo + locale switch + wizard card; not the full
   public nav/footer/ticker chrome).

## 4. The flow

Steps (1-indexed). Steps 3 and 4 **auto-skip** when the chosen type has no fields / no documents.

| # | Step | Content | Required-ness source |
|---|------|---------|----------------------|
| 1 | Membership type | Selectable cards: name (`_en`/`_ne`), fee, period. Selection drives steps 3, 4, 6. | `MembershipType::where('is_active', true)` |
| 2 | Account | name, email (unique), phone, password + confirmation. Fixed (auth essentials). | static rules |
| 3 | Details | Dynamic fields for the type. text/number/email/phone/date/select/radio/checkbox/**location**. | `RegistrationFieldService` |
| 4 | Documents | Dynamic required/optional uploads for the type. | `RequirementService` |
| 5 | Review | Read-back of all entered data + accept-terms checkbox → **Submit**. | — |
| 6 | Payment | Only if `PaymentRequirementResolver::isRequired($type)`. Fee + methods (eSewa / bank slip) or "pay later". | payment stack |

**Submit (transition out of step 5)** — one DB transaction:
1. `RegistrationService::createAccount(name, email, password)` → `User` (`is_member=false`).
2. `Auth::login($user)` (web guard).
3. `RegistrationService::completeProfile($user, $typeId, $fieldValues, $documentData, true, $phone)`
   → `MembershipRequest` (`pending_review`), normalized field values, moved documents,
   invoice issued when payment required.
4. If payment **required** → advance to step 6. Else → confirmation screen.

**Why submit precedes payment:** the eSewa step POSTs the browser to an external gateway and
returns to a separate public verify route — Livewire component state is destroyed in transit.
The invoice (hence User + request) must already be persisted before the hand-off. This also makes
"pay later" free: an abandoned payment step leaves a logged-in user with a pending unpaid invoice
they can settle later from the dashboard / applicant-payment flow.

**Lifecycle unchanged:** membership activates only on **admin approval AND confirmed payment**
(via the existing `MembershipOnboardingService`). The wizard does not auto-activate membership.

## 5. Architecture

### New / changed code

| Path | Action | Purpose |
|------|--------|---------|
| `app/Livewire/Public/RegistrationWizard.php` | **new** | Full-page wizard. Adapt from `ProfileCompletion`. `WithFileUploads`. Properties: `currentStep`, `membershipTypeId`, account fields, `fieldValues[]`, `documentFiles[]`, `documentData[]`, `acceptTerms`, payment state. Methods: `goToStep`, `nextStep`/`prevStep` (per-step validation), `selectType`, `submit`, payment actions (`payWithSlip`, `payWithEsewa`). Reuses `RegistrationFieldService`, `RequirementService`, `RegistrationService`, `PaymentRequirementResolver`, `ApplicantInvoicePaymentService`, `ManualSlipService`, `EsewaGatewayService`. |
| `resources/views/livewire/public/registration-wizard.blade.php` | **new** | Mobile-first stepper + per-step panels + dynamic field renderer (mirrors `member-create`/`profile-completion` field switch) + `<x-registration.location-field>` + document upload UI + review + payment UI. |
| `resources/views/layouts/public-wizard.blade.php` | **new** | Minimal focused layout. Includes `@livewireStyles` (head) + `@livewireScripts` (end of body) + `@vite` + logo + locale switcher. No full nav/footer/ticker. |
| `routes/tenant-web.php` | **edit** | `GET /register` → `RegistrationWizard::class` (full-page Livewire), `->middleware('guest')`, name `register.show`. Remove/repoint the old `POST /register`. Add a public confirmation route (`/register/submitted`) if needed for post-eSewa landing. |
| `app/Http/Controllers/Web/RegistrationController.php` | **edit/trim** | Keep only what's still referenced (e.g. Google OAuth entry if present); remove the simple show/store now superseded. |

### Reused unchanged

`location-field.blade.php`, all listed services, `MembershipRequest*` models, i18n files,
design tokens, `app.js`/`bootstrap.js` (the `livewire:init` toast hooks + 419-CSRF recovery
activate automatically once `@livewireScripts` is present).

### Livewire on a public page — safety

`@livewireScripts` bundles + starts Alpine exactly once. `bootstrap.js` only adds an
`alpine:init` listener (focus plugin + `imageCropper` data) — it never calls `Alpine.start()`,
so there is **no double-start**. The dedicated `public-wizard` layout keeps Livewire off every
other public page (no regression to the rest of the public site).

### Property shapes (mirror `MemberCreate`/`ProfileCompletion`)

```php
$fieldValues[$code] = match ($field_type) {
    'checkbox' => [],                                                   // array of selected values
    'location' => ['province_id'=>null,'district_id'=>null,'local_level_id'=>null],
    default    => '',
};
$documentFiles[$documentTypeId] = TemporaryUploadedFile|null;           // Livewire upload
$documentData[$documentTypeId]  = ['path'=>..,'original_name'=>..,'mime_type'=>..,'size'=>..];
```

Document temp storage mirrors `ProfileCompletion`:
`registrations/tmp/{sessionId}/doc_{documentTypeId}` on the `private` disk; `completeProfile()`
moves them to `membership_requests/{id}/` and cleans temp dirs.

## 6. Payment step detail

```
isRequired($type) == false  → skip step 6 → confirmation ("submitted, pending review").
isRequired($type) == true   → step 6:
    invoice = ApplicantInvoicePaymentService::currentPayableInvoice($user)   // issued at submit
    methods = PaymentMethod::where('is_active',true)->with('paymentAccounts')->orderByDesc('is_default')->get()

    Bank slip  → ManualSlipService::submitSlip($invoice, $file, $user->id, $account)
                 → Payment 'pending_review' → "awaiting verification" (stays on page) → confirmation.
    eSewa      → EsewaGatewayService::initiatePayment($invoice, $esewaMethod, $successUrl, $failureUrl)
                 → render hidden auto-submit form → gateway → returns to public verify route
                 → signature verified, invoice paid → web-friendly confirmation page.
    Pay later  → confirmation; invoice remains payable from dashboard.
```

- Amount = `MembershipType::default_renewal_charge` (no proration — matches current behaviour).
- `successUrl`/`failureUrl` passed to eSewa point at **web-friendly** landing routes (not the
  mobile WebView result endpoint). Confirm/extend the verify route's redirect for web if needed.
- All these services are **applicant-safe** (no `ensure.member` assumption) — confirmed in recon.

## 7. Responsive / mobile-first

- Numbered stepper: circles always visible, labels `hidden md:inline` (existing pattern).
- Single column on mobile; `md:grid-cols-2` where it reads better on desktop.
- Sticky bottom Back/Continue action bar on mobile.
- Membership-type and document items as tap-friendly cards (≥44px targets).
- Tokens only; sharp edges; no `dark:`.
- Verified in a real browser at **390px** and **1280px** on a local tenant before merge.

## 8. Testing strategy

- **Livewire component tests** (`tests/Feature/...`): step navigation + per-step validation;
  dynamic fields render per type (incl. location); document upload; **submit creates** `User` +
  `MembershipRequest` + `MembershipRequestFieldValue` rows + moved documents + logs in;
  payment branch (free type skips step 6; paid type shows it + issues invoice);
  manual-slip submit records a `pending_review` payment.
- **Full-page HTTP smoke test**: `GET /register` returns 200, renders the wizard layout, and
  includes Livewire scripts. Guards the known **Livewire full-page testing gap** (`Livewire::test()`
  renders only the fragment and misses layout-500s / dead buttons / mount-param issues).
- **Service tests**: extend existing `RegistrationFieldService` / `completeProfile` coverage only
  where the wizard exercises new paths.
- **Worktree test-env caveat**: give this worktree its **own `vendor` + `composer dump-autoload`**
  (or apply-to-main-and-test) so `php artisan test` tests *this branch's* code, not the shared
  `main` autoloader baseDir. Copy `.env`, use an isolated test-DB pair per the parallel-worktree
  setup.
- **Real-browser verification** on a local tenant (e.g. NCDA via `*.local`/`nip.io`).
- **Adversarial diff review** must pass before merge (green tests alone are not the gate).

## 9. Cleanup (confirm before deleting)

The following become dead once the wizard ships. Propose removal in the same PR, but **do not
delete without explicit user OK**:

- `resources/views/registration/{layout,step-account,step-store,step-documents,step-review}.blade.php`
- `app/Http/Requests/Registration/{Account,Store,Document,Submit}StepRequest.php`
- `RegistrationService::register()` (`@deprecated`) and `handleDocumentUploads(DocumentStepRequest)`
  if no longer referenced after the wizard handles uploads in-component.
- `SimpleRegistrationRequest` if the simple POST route is removed.

Keep: `createAccount()`, `completeProfile()`, `validateDocuments()`, `prepareDocumentsFromPayload()`
(used by API), all payment services.

## 10. Out of scope / deferred

- Phone-OTP verification step (collect phone only; verify later).
- Proration / joining-fee pricing (uses `default_renewal_charge` as today).
- Resumable / save-draft wizard state across sessions.
- Changes to the Flutter API registration endpoints (separate surface; unaffected).
- Replacing `ProfileCompletion` (kept for users who have an account but no application,
  e.g. OAuth signups).

## 11. Compatibility & migration

- New users use the unified `/register` wizard. `ProfileCompletion` stays for accounts created
  without an application.
- Logged-in users hitting `/register` (guest middleware) redirect to dashboard, or to the
  applicant-payment flow if they have a pending unpaid request.
- No schema migration required — all tables/columns exist.

## 12. Delivery lifecycle

Worktree `feature/registration-wizard` → TDD implementation via subagents (implementer +
adversarial review + browser-preview + GitHub) → tests green + real-browser verified → PR →
**confirm at the merge/deploy gate** → ff-sync `production`→`main` → cleanup worktree/branch.

## 13. Definition of done

- `/register` renders the multi-step wizard, mobile-first, on a real tenant.
- Fields and documents shown are entirely driven by the selected membership type (admin-controlled);
  adding a field/document in admin surfaces it with no code change.
- A guest can complete account → details → documents → review → submit, creating a `User` +
  `pending_review` `MembershipRequest` with normalized field values + stored documents, and is
  logged in.
- Paid types present the payment step (eSewa + bank slip), issue an invoice, and record payment;
  free types skip straight to confirmation.
- Livewire component tests + full-page smoke test green; adversarial review passed; verified at
  390px and desktop in a real browser.
