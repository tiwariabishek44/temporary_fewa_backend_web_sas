# Membership Re-Apply Guard, Applicant Payment & Status Notifications — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Stop re-application once a request exists (show real pending/filled state everywhere), let a not-yet-member applicant pay their admin-issued invoice (manual slip + eSewa, reusing the onboarding pipeline), surface issued invoices on Home, and deliver the reviewer's actual message via status-change notifications.

**Architecture:** Two repos. **web/** (Laravel) adds applicant-scoped invoice/payment endpoints under `…/membership/application/*` (auth:sanctum, NOT ensure.member) that reuse `InvoiceService`/`PaymentService`/`EsewaService`/`MembershipOnboardingService`, and enriches the existing `SendMembershipStatusNotification` listener. **ncda/** (Flutter, BLoC) wires pending-state parity (Home reuses the You-tab `ApplicationStatusCard`), a Pay-now action, and a Home issued-invoice card, all reading one hoisted `ApplicationStatusCubit`.

**Tech Stack:** Laravel 12 + Sanctum + PHPUnit (MySQL `lak_100`); Flutter + flutter_bloc + bloc_test + golden_toolkit; `/api/v1` envelope (`App\Support\Api\ApiResponse`) + cursor pagination; en/ne bilingual.

**Worktrees (already created off main):**
- web: `web/.worktrees/feature-membership-reapply-payment` (branch `feature/membership-reapply-payment`, base 6268aad)
- ncda: `fewaoms_clients_apps/ncda/.worktrees/feature-membership-reapply-payment` (branch `feature/membership-reapply-payment`, base 9ff3dc5)

**Spec:** `docs/superpowers/specs/2026-06-10-membership-reapply-guard-applicant-payment-design.md`

**Per-worktree setup note (web):** copy a working `.env` + dedicated test DB pair + shared-vendor strategy per `feedback_parallel_worktree_testing`; PHP 8.3 `platform_check` patch if needed. Run `composer test` green as baseline before Task A1.

**Mandatory for every commit (both repos):** chain the branch guard in the same invocation and stage explicit paths only:
```bash
[ "$(git branch --show-current)" = "feature/membership-reapply-payment" ] || { echo ABORT; exit 1; }
git add <explicit paths>
git commit -m "..."
```

---

## PART A — Backend: applicant invoice + payment (web/)

**File structure (Part A):**
- Create `app/Services/Membership/ApplicantInvoicePaymentService.php` — resolves the caller's current open request → its latest issued unpaid invoice; one place for ownership/guard rules.
- Create `app/Http/Controllers/Api/V1/Membership/ApplicantInvoiceController.php` — `GET …/application/invoice`.
- Create `app/Http/Controllers/Api/V1/Membership/ApplicantPaymentController.php` — `POST …/application/payment` (manual slip) + `POST …/application/payment/esewa/initiate`.
- Create `app/Http/Requests/Api/V1/Membership/StoreApplicantPaymentRequest.php`.
- Modify `routes/tenant-api.php` — register 3 routes in the `auth:sanctum` group, OUTSIDE `ensure.member`.
- Modify `database/seeders/ApiEndpointDescriptionsSeeder.php` — document the 3 endpoints.
- Reuse (do NOT duplicate): `App\Services\Payments\InvoiceService`, the manual-slip path used by `App\Http\Controllers\Api\V1\Payments\PaymentController@store` (`PaymentService`/`ManualSlipService`), `App\Http\Controllers\Api\V1\Payments\EsewaController` logic (`EsewaService`), `App\Services\Membership\MembershipApplicationService::currentApplication`, `App\Support\Api\ApiResponse`, the existing `InvoiceResource`/`InvoiceController@show` serializer.

> **Pre-flight for the implementer (per AGENTS.md PROBE step):** before writing code, read `PaymentController@store`, `EsewaController@initiate`, `InvoiceController@show`/`index`, `StorePaymentRequest`, and `PaymentArtifactService` to capture the EXACT request keys, the invoice JSON serializer, and the payment-creation call. Reuse those serializers/services verbatim so the applicant responses are byte-identical to the member ones (the mobile `InvoiceDetail`/`InvoiceSummary` models must parse them unchanged). Capture the real shapes in a findings file `docs/findings/findings-20260610-applicant-payment.md`.

### Task A1: `ApplicantInvoicePaymentService` — resolve the payable invoice

**Files:**
- Create: `app/Services/Membership/ApplicantInvoicePaymentService.php`
- Test: `tests/Unit/Membership/ApplicantInvoicePaymentServiceTest.php`

- [ ] **Step 1: Write failing tests** covering:
  - returns `null` when the user has no current application.
  - returns `null` when the current application has no `STATUS_ISSUED` invoice.
  - returns the latest issued unpaid invoice for the user's current `awaiting_payment` request.
  - `assertOwnedPayable($user, $invoiceId)` throws (404-mapped) when the invoice belongs to another user's request or is already `paid`/`void`.

```php
public function test_returns_null_without_current_application(): void
{
    $user = User::factory()->create(['is_member' => false]);
    $svc = app(\App\Services\Membership\ApplicantInvoicePaymentService::class);
    $this->assertNull($svc->currentPayableInvoice($user));
}

public function test_returns_issued_invoice_for_awaiting_payment_request(): void
{
    // Arrange: user + membership_request(status=awaiting_payment) + Invoice(status=issued)
    // tied to that request via membership_request_id. (Use existing factories;
    // create InvoiceService::createForRequest or a factory to match real columns.)
    // Assert: currentPayableInvoice($user)->id === $invoice->id
}

public function test_rejects_other_users_invoice(): void
{
    // Arrange: invoice on another user's request.
    // Assert: assertOwnedPayable($user, $otherInvoice->id) throws ModelNotFoundException.
}
```

- [ ] **Step 2: Run, verify fail** — `php artisan test tests/Unit/Membership/ApplicantInvoicePaymentServiceTest.php`
- [ ] **Step 3: Implement the service:**

```php
<?php

namespace App\Services\Membership;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ApplicantInvoicePaymentService
{
    public function __construct(
        private readonly MembershipApplicationService $applications,
    ) {}

    /** The current open application's latest issued (unpaid) invoice, or null. */
    public function currentPayableInvoice(User $user): ?Invoice
    {
        $request = $this->applications->currentApplication($user);
        if (! $request) {
            return null;
        }

        return $request->invoices()
            ->where('status', Invoice::STATUS_ISSUED)
            ->latest('issued_at')
            ->first();
    }

    /** Resolve + authorize an invoice the applicant may pay; throws if not theirs/payable. */
    public function assertOwnedPayable(User $user, int $invoiceId): Invoice
    {
        $invoice = $this->currentPayableInvoice($user);

        if (! $invoice || $invoice->id !== $invoiceId) {
            throw new ModelNotFoundException('Invoice not found or not payable.');
        }

        return $invoice;
    }
}
```

- [ ] **Step 4: Run, verify pass.**
- [ ] **Step 5: Commit** — `git add app/Services/Membership/ApplicantInvoicePaymentService.php tests/Unit/Membership/ApplicantInvoicePaymentServiceTest.php && git commit -m "feat(membership): applicant invoice resolver service"`

### Task A2: `GET /api/v1/membership/application/invoice`

**Files:**
- Create: `app/Http/Controllers/Api/V1/Membership/ApplicantInvoiceController.php`
- Modify: `routes/tenant-api.php` (auth:sanctum group, outside ensure.member — near the existing `membership/application/*` routes ~line 343)
- Test: `tests/Feature/Api/V1/Membership/ApplicantInvoiceTest.php`

- [ ] **Step 1: Write failing feature test:** an `awaiting_payment` applicant (is_member=false, sanctum token) GETs the endpoint and receives the same invoice JSON shape as `/invoices/{id}` (assert keys: `id, reference, status, invoice_type, amount_npr, issued_at, due_at, paid_at, membership_type, payment_method`); when no invoice → `data.invoice === null`. (Tenant API tests may need `withoutMiddleware` for central-domain guards per `reference_api_envelope`; verify via service-level + live curl if route 404s locally per `feedback_tenant_api_tests_404_locally`.)
- [ ] **Step 2: Run, verify fail.**
- [ ] **Step 3: Implement controller** — resolve `ApplicantInvoicePaymentService::currentPayableInvoice($request->user())`; serialize with the SAME resource the member `InvoiceController@show` uses (read it first; reuse `InvoiceResource` or the array shape verbatim). Return `ApiResponse::success(['invoice' => $invoicePayloadOrNull])`.
- [ ] **Step 4:** Register route:
```php
// inside Route::middleware(['auth:sanctum', ...])->group, NOT inside ensure.member:
Route::get('membership/application/invoice', [ApplicantInvoiceController::class, 'show'])
    ->name('api.v1.membership.application.invoice');
```
- [ ] **Step 5: Run, verify pass. Commit.**

### Task A3: `POST /api/v1/membership/application/payment` (manual slip)

**Files:**
- Create: `app/Http/Controllers/Api/V1/Membership/ApplicantPaymentController.php` (method `store`)
- Create: `app/Http/Requests/Api/V1/Membership/StoreApplicantPaymentRequest.php`
- Modify: `routes/tenant-api.php`
- Test: `tests/Feature/Api/V1/Membership/ApplicantPaymentTest.php`

- [ ] **Step 1: Write failing tests:**
  - applicant submits `{ invoice_id, slip_file_id }` for their issued invoice → 201, a `Payment` row created with `status = pending_review`, `source = manual_slip`, linked to the invoice.
  - submitting for an invoice that isn't theirs → 404.
  - submitting for a `paid`/`void` invoice → 422/404.
  - respects `payments` module flag (skip/deny when disabled).
- [ ] **Step 2: Run, verify fail.**
- [ ] **Step 3: Implement.** Request validates `invoice_id:int|exists`, `slip_file_id:int|exists:files,id`. Controller: `$invoice = $service->assertOwnedPayable($user, $invoiceId);` then call the SAME manual-slip creation path `PaymentController@store` uses (read it; likely `PaymentService::recordManualSlip($invoice, $slipFileId, ...)`). Return `ApiResponse::success(['payment' => ['id'=>.., 'status'=>'pending_review', 'submitted_at'=>..]], status: 201)`. **Do not invent a new payment-creation routine — delegate to the existing service so admin review + onboarding still fire.**
- [ ] **Step 4:** Register route `POST membership/application/payment`.
- [ ] **Step 5: Run, verify pass. Commit.**

### Task A4: `POST /api/v1/membership/application/payment/esewa/initiate`

**Files:**
- Modify: `app/Http/Controllers/Api/V1/Membership/ApplicantPaymentController.php` (method `initiateEsewa`)
- Modify: `routes/tenant-api.php`
- Test: extend `ApplicantPaymentTest.php`

- [ ] **Step 1: Write failing test:** applicant POSTs `{ invoice_id }` for their issued invoice → 200 with `{ form_url, form_params, payment_id }` (mock the eSewa form build as `EsewaController@initiate` test does); non-owned invoice → 404.
- [ ] **Step 2: Run, verify fail.**
- [ ] **Step 3: Implement** — `assertOwnedPayable`, then delegate to the SAME `EsewaService` call `EsewaController@initiate` uses (read it; it builds the form + creates a pending Payment with the success/failure URLs pointing at the existing public `payments/esewa/verify`). The verify path already runs `MembershipOnboardingService::handle` → no change needed for activation.
- [ ] **Step 4:** Register route `POST membership/application/payment/esewa/initiate`.
- [ ] **Step 5: Run, verify pass. Commit.**

### Task A5: API-tester seeder entries (non-negotiable)

**Files:** Modify `database/seeders/ApiEndpointDescriptionsSeeder.php`

- [ ] **Step 1:** Append three `['method'=>..,'uri'=>..,'description'=>..]` entries (markdown with request/response examples + error codes) for the 3 new URIs, mirroring the existing membership/payment entries (~lines 663–884).
- [ ] **Step 2:** Run `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder` — verify no error, the 3 endpoints appear.
- [ ] **Step 3: Commit.**

### Task A6: `needs_more_info` resubmit (update-in-place) — *trimmable*

**Files:**
- Modify: `app/Services/Membership/MembershipApplicationService.php` (`createApplication` / `canUserApply`)
- Test: `tests/Unit/Membership/MembershipApplicationServiceTest.php`

- [ ] **Step 1: Write failing test:** a user with an existing `needs_more_info` request who submits again → the SAME request is updated (fields/docs) and transitioned to `pending_review` (no duplicate row created).
- [ ] **Step 2: Run, verify fail.**
- [ ] **Step 3: Implement:** in `createApplication`, if the user has a `needs_more_info` request, update it in place + set `status = pending_review`, clear `needs_more_info_reason`; otherwise keep current create behavior. Ensure `canUserApply` still blocks true duplicates.
- [ ] **Step 4: Run, verify pass. Commit.**

---

## PART C — Backend: status-change notifications (web/)

**File structure (Part C):**
- Modify `app/Listeners/SendMembershipStatusNotification.php` — include reviewer message + per-status copy + precise deep-link.
- Investigate/modify the `awaiting_payment` issuance path (`app/Livewire/Admin/Membership/RequestPayments.php` + `InvoiceService::createForRequest`'s `InvoiceIssued` event / `SendInvoiceIssuedNotification`) so the applicant is notified exactly once with a pay-bound deep-link.

### Task C1: Enrich `SendMembershipStatusNotification`

**Files:**
- Modify: `app/Listeners/SendMembershipStatusNotification.php`
- Test: `tests/Feature/Notifications/MembershipStatusNotificationTest.php`

- [ ] **Step 1: Write failing tests** (dispatch the listener via `MembershipRequestStatusChanged` and assert the created `Notification`):
  - `rejected` with `review_notes = "Missing PAN"` → `body_en` contains "Missing PAN"; `data['review_notes'] === 'Missing PAN'`.
  - `needs_more_info` with `needs_more_info_reason = "Re-upload photo"` → body + `data['needs_more_info_reason']` contain it; title reflects "More information needed".
  - `awaiting_payment` → body invites payment; `data['status'] === 'awaiting_payment'`; `link` is the pay-bound route.
  - `approved` (paid) keeps neutral copy (regression).
- [ ] **Step 2: Run, verify fail.**
- [ ] **Step 3: Implement** — replace the static rejected/approved copy with per-status bilingual copy that interpolates `$request->review_notes` / `$request->needs_more_info_reason` (null-safe; fall back to current generic text when empty), add a `needs_more_info` and `awaiting_payment` branch, and extend the `data` array with `review_notes` and `needs_more_info_reason` (string|null). Set `link` per status: pay-bound statuses → an invoice/pay route the mobile router maps to the applicant pay flow; others → `/membership`. Keep channel mask (in_app|push|email; sms on approved).
- [ ] **Step 4: Run, verify pass. Commit.**

### Task C2: `awaiting_payment` notifies exactly once

**Files:**
- Modify: `app/Livewire/Admin/Membership/RequestPayments.php` (and/or rely on `InvoiceIssued` → `SendInvoiceIssuedNotification`)
- Test: `tests/Feature/Notifications/AwaitingPaymentNotificationTest.php`

- [ ] **Step 1: Write failing test:** admin issues an invoice to an applicant via the `RequestPayments::createInvoice` path → exactly ONE notification is created for the applicant inviting payment (assert count == 1, no double-notify between `MembershipRequestStatusChanged` and `InvoiceIssued`).
- [ ] **Step 2: Run, verify fail** (observe whether 0 or 2 fire today).
- [ ] **Step 3: Implement** — pick one source of truth: either ensure `RequestPayments::createInvoice` dispatches `MembershipRequestStatusChanged` (and `SendInvoiceIssuedNotification` is suppressed/deduped for applicant initial invoices), OR rely solely on `SendInvoiceIssuedNotification` and make its `link` applicant-aware. Document the choice in the impl notes. Guarantee single delivery.
- [ ] **Step 4: Run, verify pass. Commit.**

---

## PART B — Mobile (ncda/) — dispatch after A1/A2 land

**File structure (Part B):**
- Modify `lib/features/invoices/data/billing_repository.dart` — add applicant invoice/payment methods.
- Modify `lib/features/membership_application/data/membership_application_repository.dart` — (only if applicant invoice is fetched here instead of billing repo; prefer billing repo).
- Create `lib/features/home/bloc/home_invoice_cubit.dart` + `home_invoice_state.dart`.
- Create `lib/features/home/widgets/home_invoice_card.dart`.
- Modify `lib/features/home/view/home_page.dart` — mount the invoice card + drive the applicant card off `ApplicationStatus`.
- Modify `lib/features/you/widgets/application_status_card.dart` — add a `Pay now` action for `awaiting_payment` + optional `onPay` callback.
- Modify `lib/app/view/app.dart` (or the home shell) — provide one shared `ApplicationStatusCubit`.
- Modify `lib/features/membership_application/view/membership_application_page.dart` — re-apply guard.
- Modify `lib/core/notifications/notification_router.dart` — applicant pay-bound routing.
- Tests under `test/features/...` (unit + bloc_test + golden sm/md/lg) and `integration_test/`.

> **Pre-flight (per AGENTS.md PROBE step, mandatory):** obtain a staging Bearer token (test creds in `reference_test_credentials`, OTP `123456`) and probe live: `GET /api/v1/membership/application/status`, the new `GET /api/v1/membership/application/invoice`, and a manual-slip + eSewa initiate POST. Record raw JSON in `app/docs/findings/findings-20260610-applicant-payment.md`. Do NOT build models from this plan's assumed shapes alone.

### Task B1: BillingRepository applicant methods + models
- [ ] Add to `BillingRepository` (abstract + Http impl): `Future<InvoiceSummary?> fetchApplicantInvoice()` (GET `…/application/invoice`, parse `data.invoice`, null-safe), `Future<void> submitApplicantManualSlip({required String invoiceId, required String fileId})` (POST `…/application/payment`), `Future<EsewaInitiateResult> initiateApplicantEsewa({required String invoiceId})` (POST `…/application/payment/esewa/initiate`). Reuse existing `InvoiceSummary`/`InvoiceDetail`/`EsewaInitiateResult` models — confirm parsing against probed JSON.
- [ ] Unit tests: success + failure parsing with a mocked `ApiClient` (envelope success `{data,meta,error:null}` and failure `{error:{code,message}}`).
- [ ] Commit.

### Task B2: Hoist `ApplicationStatusCubit` to a shared scope
- [ ] Provide one `ApplicationStatusCubit` above Home + You (home shell / app), started once; both tabs and the apply-guard read it. Keep 15s poll. Update You-tab wiring to consume the shared instance (remove its private duplicate provider).
- [ ] bloc_test: emits `success` with `hasApplication`/`canApply` from a mocked repo.
- [ ] Commit.

### Task B3: Re-apply guard on `MembershipApplicationPage`
- [ ] On entry, read shared `ApplicationStatus`; if `can_apply == false` (an application exists), render a status view (reuse `ApplicationStatusCard`) instead of the wizard. Wizard only when `can_apply`.
- [ ] Widget test: with a pending application, the wizard's first step is NOT shown; the status card IS.
- [ ] Commit.

### Task B4: Home pending parity (reuse `ApplicationStatusCard`)
- [ ] In `home_page.dart`, replace the generic `applicant` branch: when authenticated + not member, build off `ApplicationStatus` — application present (`pending_review|under_review|awaiting_payment|needs_more_info`) → `ApplicationStatusCard` (no Apply button); `rejected`/no-app+`can_apply` → keep `HomeRegisteredUserCard` Apply CTA.
- [ ] Golden tests sm/md/lg: home with pending card; home with rejected (apply allowed).
- [ ] Commit.

### Task B5: `Pay now` on `awaiting_payment`
- [ ] Add an `onPay` callback + a primary "Pay now" button to `ApplicationStatusCard`, shown only when `status == awaiting_payment` (respect a `paymentsEnabled` flag from status payload). Tapping → fetch `fetchApplicantInvoice()` → open the existing invoice/payment UI parameterized to post to the applicant endpoints (B6 repo methods).
- [ ] Widget test: button visible only for `awaiting_payment`; hidden otherwise.
- [ ] Commit.

### Task B6: Home issued-invoice card + `HomeInvoiceCubit`
- [ ] `HomeInvoiceCubit`: resolves the current unpaid invoice — member → `listInvoices(status:'issued', pageSize:1).first`; applicant → `fetchApplicantInvoice()` (branch on the shared viewer/userType). States: initial/loading/success(invoice?|null)/failure.
- [ ] `HomeInvoiceCard`: amount / due date / reference / membership type → tap → pay screen; renders nothing when invoice is null. Mount near top of home content.
- [ ] bloc_test + golden (card present / absent).
- [ ] Commit.

### Task B7: Edge states + `needs_more_info` resubmit entry
- [ ] `rejected` → status card shows rejected + re-apply allowed. `needs_more_info` → reason callout + "Update application" → opens the wizard pre-filled (consumes A6 update-in-place). 
- [ ] Widget tests for both states.
- [ ] Commit.

### Task B8: `NotificationRouter` applicant pay-bound routing
- [ ] For `membership_status` with `data.status` in pay-bound set (`awaiting_payment`) and for `invoice_issued` when the user is an applicant, route to the applicant pay flow (Home invoice / status card Pay-now) rather than member `/invoices`. Keep `/membership` for other statuses (already mapped).
- [ ] Unit test on `resolvePath`/the tap handler branching.
- [ ] Commit.

### Mobile DoD (per ncda CLAUDE.md)
- BLoC everywhere; `/api/v1` envelope + cursor; en/ne keys added; goldens sm/md/lg; unit+widget+integration green (`flutter analyze && flutter test`); findings + plan + impl docs updated under `app/docs/`.

---

## Cross-cutting acceptance criteria (maps to spec §1)

1. Applied → no Apply button on Home, You, or the apply page; real status shown. (B2–B4)
2. `awaiting_payment` applicant can pay via manual slip + eSewa; confirmed payment → `is_member=true`. (A1–A4, B5)
3. Home shows any issued/unpaid invoice (member renewal + applicant initial) → pay. (A2, B6)
4. Status changes deliver the reviewer's actual message in-app + push; tap lands on the right screen. (C1–C2, B8)
5. `rejected` → re-apply allowed; `needs_more_info` → reason + resubmit. (A6, B7)

## Self-review result
- **Spec coverage:** every spec section (A1–A4, A2-resubmit→A6, B1–B8, C1–C3) has a task; C3 (mobile deep-link) = Task B8.
- **Type consistency:** `currentPayableInvoice`/`assertOwnedPayable` used consistently A1→A2→A3→A4; mobile `fetchApplicantInvoice`/`submitApplicantManualSlip`/`initiateApplicantEsewa` consistent B1→B5→B6.
- **Known deliberate non-literal areas:** mobile test bodies + exact JSON are to be finalized against the live API probe (mandated by the NCDA playbook), not invented here — backend Part A/C carry concrete code since they dispatch first.

## Per-task completion flow
worktree branch → tests green → adversarial review agent on the diff → PR → **confirm at merge/deploy gate** → merge to main → ff-sync `production→main` (web) / build APK + emulator-verify (mobile) → cleanup branch+worktree → sync local.
