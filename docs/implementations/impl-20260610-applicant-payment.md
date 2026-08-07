# Implementation — 2026-06-10 — Applicant invoice payment + status notifications (Part A + C, web/)

Branch: `feature/membership-reapply-payment` (worktree `web/.worktrees/feature-membership-reapply-payment`)
Spec: `docs/superpowers/specs/2026-06-10-membership-reapply-guard-applicant-payment-design.md`
Plan: `docs/superpowers/plans/2026-06-10-membership-reapply-payment.md`
Findings: `docs/findings/findings-20260610-applicant-payment.md`

## What shipped

### Part A — applicant invoice + payment endpoints (committed earlier in this branch)
- **A1** `app/Services/Membership/ApplicantInvoicePaymentService.php` — `currentPayableInvoice(User)` / `assertOwnedPayable(User,int)`; resolves the caller's current open request's latest `STATUS_ISSUED` invoice; throws `ModelNotFoundException` (404-mapped) when not the user's payable invoice.
- **A2** `GET /api/v1/membership/application/invoice` — `ApplicantInvoiceController`; returns the SAME `InvoiceController@show` JSON under `data.invoice`, or `null`.
- **A3** `POST /api/v1/membership/application/payment` — manual slip; delegates to `ManualSlipService::submitSlip`. IDOR-hardened: slip lookup requires `scope='private'` AND `collection='payment_slip'`.
- **A4** `POST /api/v1/membership/application/payment/esewa/initiate` — delegates to `EsewaGatewayService`; ownership enforced before method lookup.
- **A5** `database/seeders/ApiEndpointDescriptionsSeeder.php` — 3 endpoints documented.

### A6 — needs_more_info resubmit (update-in-place) — THIS SESSION (commit `46880ae`)
- **File:** `app/Services/Membership/MembershipApplicationService.php` (+ test `tests/Unit/Membership/MembershipApplicationServiceTest.php`).
- **Behavior:** when a user whose request sits at `needs_more_info` submits the apply flow again, the SAME `membership_requests` row is updated and transitioned back to `pending_review` — `needs_more_info_reason`, `reviewed_at`, `reviewer_id`, and `review_notes` are cleared so it re-enters the queue clean. No duplicate row is created (one request per user).
- **How:** `createApplication` resolves the existing `needs_more_info` request FIRST. `canUserApply()` is left unchanged (it still returns `false` for `needs_more_info`, which keeps blocking the Apply CTA on the public/API surfaces) — the no-duplicate guard inside `createApplication` only throws when there is NO `needs_more_info` request to reuse. Every other live status (`draft`/`pending_review`/`awaiting_payment`/`approved`) still blocks a duplicate.
- **Stale-data hygiene:** before writing the resubmission's normalized field values + documents, the existing row's `fieldValues()` and `documents()` are deleted, so prior submission data does not accumulate. The attribute set is shared between the create and update-in-place branches (built once as `$attributes`), so the two paths cannot drift.
- **Column note:** the reviewer FK column is `reviewer_id` (NOT `reviewed_by`); confirmed against the model `$fillable`.
- **Tests:** resubmit updates the same row id + count stays 1 + status `pending_review` + reason null; `pending_review` duplicate still blocked (ValidationException); fresh applicant creates a new row. The existing HTTP feature test `MembershipApplicationStoreTest` (own-phone re-apply) still passes — the apply flow is not regressed.

### Part C — status-change notifications
- **C1** (committed `38c8ed1`) `app/Listeners/SendMembershipStatusNotification.php` — per-status bilingual copy interpolating `review_notes` (rejected) / `needs_more_info_reason`, `awaiting_payment` branch, pay-bound deep-link `/membership/application/invoice` for unpaid statuses, `review_notes` + `needs_more_info_reason` surfaced in `data`.

### C2 — awaiting_payment notifies EXACTLY ONCE — THIS SESSION (commit `08544a0`)
- **File:** `app/Listeners/SendInvoiceIssuedNotification.php` (+ test `tests/Feature/Notifications/AwaitingPaymentNotificationTest.php`).

#### Investigation (what fires today)
Two admin paths reach `awaiting_payment`:
1. `RequestDetail::save` manual status set → dispatches `MembershipRequestStatusChanged` → `SendMembershipStatusNotification` → ONE `membership_status` notification (this is the C1 listener; already pay-bound + applicant-aware).
2. `RequestPayments::createInvoice` (the invoice-issuance path) → calls `InvoiceService::issueForRequest` (which dispatches `InvoiceIssued` → `SendInvoiceIssuedNotification` → ONE `invoice_issued` notification) AND directly `forceFill`s `status=awaiting_payment` **without** dispatching `MembershipRequestStatusChanged`.

So path (2) already emits **exactly one** notification today — there is no double-notify, and no zero. The risk was not a duplicate but a *wrong* single notification: its link was the member-gated `/invoices/{id}` (403s for a not-yet-member applicant) and its amount rendered `NPR 0.00`.

#### C2 single-delivery decision (option b — keep one listener, make it applicant-aware)
**Decision:** keep `SendInvoiceIssuedNotification` (`invoice_issued`) as the SINGLE source of truth for the "invoice issued, pay now" message on the `createInvoice` path. Do **NOT** additionally dispatch `MembershipRequestStatusChanged` from `RequestPayments::createInvoice` (that would create the double-notify the spec warns against). Instead fix the one notification:
- **Applicant-aware link:** if `invoice.membershipRequest.user.is_member === false` → link `/membership/application/invoice` (applicant pay flow); otherwise → `/invoices/{id}` (member invoice screen). This matches the C1 listener's `PAY_LINK` constant so both rails land an applicant on the same screen.
- **Amount fix:** read `invoice.amount_npr` (the real column). The prior `total_amount_npr` was neither a column nor an accessor and silently rendered `NPR 0.00` on every invoice notification (member and applicant) since launch.
- **Machine keys added to `data`:** `event=invoice_issued`, `invoice_id`, `request_id`, `is_applicant` so the mobile `NotificationRouter` can branch to the applicant pay flow vs the member invoice screen without parsing the localized link.

**Rationale:** option (b) keeps the blast radius minimal (one listener, no new event dispatch), avoids the documented double-notify failure mode, and fixes a real pre-existing bug (NPR 0.00) for *both* applicant and member invoices in the same change. The C1 `membership_status` rail and this `invoice_issued` rail now both deep-link applicants to `/membership/application/invoice`, so whichever path an admin uses, the tap lands correctly.

- **Tests:** issuing an applicant invoice creates exactly ONE notification (`count==1`) with the pay-bound applicant link; the amount renders the real `1,500.00` (regression guard against `0.00`); a member/renewal invoice keeps the `/invoices/{id}` link and still fires exactly one notification (no regression).

## Test summary (this session)
Ran the 4 Part A files + both C files + the controller store guard test:
```
tests/Unit/Membership/ApplicantInvoicePaymentServiceTest.php
tests/Unit/Membership/MembershipApplicationServiceTest.php          (A6, new)
tests/Feature/Api/V1/Membership/ApplicantInvoiceTest.php
tests/Feature/Api/V1/Membership/ApplicantPaymentTest.php
tests/Feature/Api/V1/Membership/MembershipApplicationStoreTest.php  (A6 regression guard)
tests/Feature/Notifications/AwaitingPaymentNotificationTest.php     (C2, new)
tests/Feature/Listeners/SendMembershipStatusNotificationTest.php    (C1)
=> 42 passed (128 assertions)
```
`phpunit.xml` (per-worktree test DB pointer) is intentionally NOT committed.

### Known local-test caveat (not a regression)
`tests/Feature/Api/NotificationApiTest.php > member reads notifications` 404s locally — this is the documented tenant-API-routes-404-locally limitation (`feedback_tenant_api_tests_404_locally`), confirmed to fail identically WITHOUT this session's changes (stash-verified). Unrelated to C2/A6; the `invoice_issued` listener change touches no routing.

## Residual security note — applicant payment-slip file ownership (IDOR)
Carried forward from A3/findings: the `files` table has NO per-app-user owner column (`files.created_by` FKs `admin_users`, not `users`), so the applicant payment endpoint — like the existing member `PaymentController@store` and the document resolvers — cannot scope a slip/file to its uploader. File ids are sequential/guessable, so a user could reference another user's `payment_slip` file id.
- **Accepted as-is for this PR** because: (a) it matches the existing member manual-slip behavior exactly (parity, not a new regression); (b) admin manual-slip review before approval is the human backstop; (c) the `collection='payment_slip'` constraint blocks the worse case of reusing a citizenship/membership doc as a slip; (d) applicant images are public-by-design and gated by admin approval.
- **Permanent fix (platform-wide, tracked separately):** add `files.user_id` populated by the API file-upload controller, then enforce `where('user_id', $request->user()->id)` across ALL slip/document resolvers (`ApplicantPaymentController`, `PaymentController@store`, `ProfileController`, `DocumentController`, `ProfessionalRegistrationService`). Cross-references memory `reference_file_id_ownership_gap`.

## Reviewer-finding fixes (follow-up session)

- **FIX #1 (A6 duplicate invoice):** the resubmit branch reused the `needs_more_info` row but the unconditional "auto-generate invoice if payment required" block then issued a SECOND live `STATUS_ISSUED` invoice (the original was never voided). Resubmit now voids the request's existing live (`STATUS_ISSUED` + `STATUS_DRAFT`) invoices via `InvoiceService::void()` before re-issuing, so the invariant "≤ 1 live invoice per request" holds. Test: a `needs_more_info` request with an issued invoice ends, after a payment-enabled resubmit, with exactly ONE issued invoice (old one voided).
- **FIX #3 (stale user status on resubmit):** the resubmit transitioned the request to `pending_review` but left `users.membership_application_status` stale, so `User::userType()` could misreport (drives a mobile gate). Resubmit on the manual-approval path now resets it to `'pending'` (the canonical in-review value `userType()` maps to `applicant`), matching a fresh application. Test asserts the field is reset.
- **FIX #4 (non-payable request pay-guard):** `currentPayableInvoice`/`assertOwnedPayable` resolved the latest `STATUS_ISSUED` invoice with NO request-status guard, so a rejected (or otherwise non-payable) request whose invoice was never voided was payable via the NEW endpoints — and eSewa verify would force-approve it. `currentPayableInvoice` now requires the request status to be in the payable set `['awaiting_payment', 'approved']` (returns null otherwise → `assertOwnedPayable` 404s). Tests: rejected/needs_more_info with an issued invoice → null + 404; awaiting_payment/approved → returns the invoice (regression).

### Tracked follow-ups (PRE-EXISTING platform weaknesses — NOT closed here)
The FIX #4 status guard mitigates the NEW applicant pay endpoints only. The underlying shared weaknesses remain open and are a separate hardening effort:
- (i) `MembershipDeprovisioningService` reject does NOT void the request's issued invoice — a rejected request can keep a live `STATUS_ISSUED` invoice. The right fix is voiding-on-reject at the deprovision path so no live invoice survives a rejection.
- (ii) `EsewaController::verify` force-approves a non-approved request on payment — the shared verify path has no request-status guard of its own, so any caller that reaches it with a live invoice on a non-payable request would still force-approve. Hardening the shared eSewa verify path (mirror the payable-status guard there) is the durable fix; the applicant-endpoint guard is the interim mitigation.

## Commits (this session)
- `08544a0` fix(notifications): single applicant-aware invoice_issued notification (C2)
- `46880ae` feat(membership): needs_more_info resubmit updates in place (A6)
