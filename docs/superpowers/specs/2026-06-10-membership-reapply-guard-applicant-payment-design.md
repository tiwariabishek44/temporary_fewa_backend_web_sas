# Membership Re-Apply Guard, Applicant Invoice Payment & Status Notifications — Design

**Date:** 2026-06-10
**Apps in scope:** NCDA mobile (`fewaoms_clients_apps/ncda/`) + web backend (`web/`)
**Out of scope:** NAMF / fewaoms-demo forks; full submitted-field-values display (status-summary only); Khalti (unless already wired).

---

## 1. Problem & Goal

Today a user who has already applied for membership can be nudged back into the apply
wizard, and an applicant whose membership request is sitting at `awaiting_payment` has
**no way to pay the admin-issued invoice** from the app. The home screen never surfaces
an issued invoice, and status-change notifications drop the reviewer's actual message.

**We will deliver:**

1. **No re-apply.** Once an application exists, every entry point (Home, You tab, the apply
   page itself) shows the application's real status + details instead of an Apply button.
2. **Pay the assigned invoice.** An applicant (not-yet-member) can pay their admin-issued
   initial-membership invoice via manual slip + eSewa, reusing the existing
   payment → onboarding pipeline so a confirmed payment auto-activates membership.
3. **Home invoice review.** Home surfaces any issued (unpaid) invoice — a member's renewal
   invoice *or* an applicant's initial invoice — for review → pay.
4. **Status notifications, end-to-end.** On every review transition (rejected, needs-more-info,
   approved, awaiting-payment) the applicant receives an in-app + push notification carrying
   the **reviewer's actual message**, tappable to land on the right screen.
5. **Edge states.** `rejected` → allow re-apply. `needs_more_info` → show reason + allow resubmit.

---

## 2. Key Architectural Findings (current state)

- **The backend already enforces the no-duplicate rule.** `MembershipApplicationService::canUserApply()`
  returns `false` while a request is in `draft|pending_review|needs_more_info|awaiting_payment|approved`.
  `GET /api/v1/membership/application/status` returns `application` (status, payment_status,
  membership type, submitted/reviewed dates, review_notes, needs_more_info_reason) + a `can_apply` flag.
- **`is_member` flips to `true` only on confirmed payment** (`PaymentReviewTable::approve`,
  `EsewaController::verify`, `MembershipOnboardingService::handle`). An applicant at
  `awaiting_payment` is **not yet a member**.
- **`/api/v1/invoices` and `/api/v1/payments` (incl. `payments/esewa/initiate`) are behind
  `ensure.member`** (`routes/tenant-api.php:441`). → An applicant **cannot** fetch or pay their
  own invoice through the current API (`403 MEMBERSHIP_REQUIRED`). **This is the core gap.**
- **Invoices already support applicant ownership.** `InvoiceService::createForRequest`
  (`InvoiceService.php:44`) creates invoices against a `membership_request`; admins issue them via
  `RequestPayments::createInvoice` and set status `awaiting_payment`. `PaymentArtifactService`
  ownership helpers already accept membership-request-owned invoices.
- **Mobile already partly handles pending state.** The You tab (`RegisteredNonMemberView`)
  shows `ApplicationStatusCard` for a pending application and only shows the Apply CTA when
  `can_apply`. Home (`HomeRegisteredUserCard`) shows a *generic* "under review" message for the
  coarse `userType == 'applicant'`, not the real status/payment detail, and has no Pay action.
- **Notifications are fully plumbed.** `SendMembershipStatusNotification` (queued) fires on
  `MembershipRequestStatusChanged` and dispatches in-app + push + email; mobile FCM + in-app +
  `NotificationRouter` (`membership_status → /membership`) are wired. The listener just sends
  generic copy and omits the reviewer's message; `awaiting_payment` issued via `RequestPayments`
  may not fire the event.
- **Ops caveat (not in scope to fix here):** `MAIL_MAILER=log` on prod → the EMAIL channel is
  effectively inert in production; **in-app + push are the channels that matter.**

---

## 3. Part A — Backend (`web/`, Laravel)

### A1. Applicant-scoped invoice + payment endpoints (NEW)

New routes under the existing `…/membership/application` namespace, `auth:sanctum` **only**
(NOT `ensure.member`). They strictly scope to the caller's own open membership request, so the
member-only routes' security surface is unchanged.

| Method | URI | Purpose |
|---|---|---|
| `GET` | `/api/v1/membership/application/invoice` | Current open request's latest **issued (unpaid)** invoice, or `null`. **Same JSON shape** as `/invoices/{id}` so the mobile `InvoiceDetail` model parses it unchanged. |
| `POST` | `/api/v1/membership/application/payment` | Submit manual slip `{ slip_file_id }` for that invoice → `Payment` `pending_review`. |
| `POST` | `/api/v1/membership/application/payment/esewa/initiate` | Initiate eSewa for that invoice → `{ form_url, form_params, payment_id }`. |

- **eSewa verify needs no change** — `/api/v1/payments/esewa/verify` is already public and calls
  `MembershipOnboardingService::handle`, resolving by *payment* (not member). A confirmed eSewa
  payment for a membership-request invoice will auto-activate membership.
- **Ownership & guards** (new thin `ApplicantInvoicePaymentService` wrapping existing services):
  1. Resolve `MembershipApplicationService::currentApplication($user)`; 404/empty if none.
  2. Require the request belongs to `$user` and is `awaiting_payment` (or has an issued unpaid invoice).
  3. Resolve that request's latest `Invoice::STATUS_ISSUED` invoice; 404 if none.
  4. All payment ops scoped to that invoice; reject if paid/void/not-owned.
  5. Respect the payments module flag (`Settings::isModuleEnabled('payments')`).
- **Reuse, don't duplicate:** delegate to `InvoiceService`, the manual-slip / `PaymentService`,
  `EsewaService`, `MembershipOnboardingService`, `PaymentArtifactService`. Controllers stay thin.
- **Why dedicated endpoints (not relaxing `ensure.member`):** keeps member-route blast radius
  unchanged, scopes strictly to the caller's own initial invoice, fits the existing
  `/membership/application/*` grouping. *(Alternative considered: move `/invoices`+`/payments`
  out of the member gate and check ownership inline — fewer files, broader security surface; rejected.)*

### A2. `needs_more_info` resubmit (smallest piece)

Let the apply submit **update** the user's existing `needs_more_info` request (fields/docs) and
transition it back to `pending_review`, instead of creating a duplicate — keeping one request per
user. Implementation: `MembershipApplicationService::createApplication` detects an existing
`needs_more_info` request for the user and updates-in-place (and `canUserApply` / the schema's
`previous_application` pre-fill path already exist to support the wizard). *(Trim candidate if deferred.)*

### A3. Status-change notification enrichment (Part C backend — see §5)

### A4. API-tester seeder + tests

- **Append the 3 new endpoints** to `database/seeders/ApiEndpointDescriptionsSeeder.php`
  (non-negotiable per conventions); run `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`.
- **Tests:** applicant fetches own `awaiting_payment` invoice; cross-user fetch → 403/404;
  manual slip + eSewa initiate succeed and create the right `Payment`; member-gate untouched;
  confirmed payment fires onboarding (`is_member` → true); paid/void invoice rejects further payment.

---

## 4. Part B — Mobile (NCDA Flutter, BLoC)

### B1. One source of truth for application status
Provide `ApplicationStatusCubit` higher in the tree (home/app shell) so Home, You, and the
apply-guard read the **same** status (one fetch, no drift). Keep the existing 15s poll.

### B2. Re-apply guard (hard guarantee)
`MembershipApplicationPage` renders the **status view, not the wizard**, whenever `can_apply == false`
(defends against deep-links / stale UI). Wizard only when `can_apply == true`.

### B3. Home parity — rich pending state
Drive the home card off `ApplicationStatus`:
- Application present (`pending_review|under_review|awaiting_payment|needs_more_info`) → render the
  **reused `ApplicationStatusCard`** (real type/dates/payment/callouts); no Apply button.
- `rejected` / no application + `can_apply` → keep the dark-gradient **Apply CTA** (`HomeRegisteredUserCard`).

> **Design decision:** reuse the You-tab `ApplicationStatusCard` on Home (DRY) rather than enriching
> the gradient card. Keeps one status surface.

### B4. "Pay now" on `awaiting_payment`
`ApplicationStatusCard` gains a primary **Pay now** button when `status == awaiting_payment` →
opens the applicant invoice (A1) → existing payment UI (manual slip + eSewa) pointed at the A1 endpoints.

### B5. Home issued-invoice card
New `HomeInvoiceCubit` + `HomeInvoiceCard` resolving the current unpaid invoice:
- member → `BillingRepository.listInvoices(status: 'issued', pageSize: 1).first`
- applicant (`awaiting_payment`) → A1 `GET …/application/invoice`

Card shows amount / due date / reference / type → tap → pay screen. Hidden when none. Placed near
the top of the home content area.

### B6. Payment screen reuse
Extend `BillingRepository` with applicant variants (`fetchApplicantInvoice`,
`submitApplicantManualSlip`, `initiateApplicantEsewa`) or a `source` strategy, so the one
`InvoiceDetailPage` + slip/eSewa widgets serve both member and applicant invoices.

### B7. Edge states
- `rejected` → show rejected + allow re-apply.
- `needs_more_info` → reason callout + "Update application" → wizard pre-filled (uses A2).

### B8. Tests (per NCDA playbook)
- **Unit:** applicant-invoice parsing, repo (mocked), `HomeInvoiceCubit` / status logic.
- **Widget goldens (sm/md/lg):** home pending card, home invoice card, awaiting_payment Pay button,
  rejected, needs_more_info.
- **Integration:** status → pending; applicant invoice → pay (manual + eSewa initiate), happy + failure.

---

## 5. Part C — Status-change notifications (end-to-end)

The rail exists; we enrich content + close two gaps.

### C1. Backend — enrich `SendMembershipStatusNotification`
- Read `$request->review_notes` and `$request->needs_more_info_reason` and include them in
  `body_en`/`body_ne` **and** the `data` payload (string keys, null-safe).
- **Per-status copy** (title + body), bilingual:
  - `approved` (awaiting payment) → "Approved — please pay your invoice." + Pay deep-link.
  - `approved` (paid / not_required) → "Approved." (existing).
  - `awaiting_payment` → "An invoice has been issued. Tap to pay." + Pay deep-link.
  - `needs_more_info` → "More information needed: {reason}".
  - `rejected` → "Your application was not approved: {review_notes or generic}".
- **Deep-link refinement:** include `request_id` (already present in `data`); set `link` per status —
  pay-bound statuses (`awaiting_payment`, approved-awaiting-payment) → an invoice/pay route; others → status.
- Keep in-app + push; SMS stays on `approved` only; email left as-is (inert on prod, harmless).

### C2. Backend — close the `awaiting_payment` event gap
`RequestPayments::createInvoice` sets status `awaiting_payment` but may not fire
`MembershipRequestStatusChanged`. Ensure a notification fires when an invoice is issued to an
applicant — either dispatch the status-changed event there, or rely on the existing
`SendInvoiceIssuedNotification` (`InvoiceIssued` event in `InvoiceService::createForRequest`) and make
its deep-link applicant-aware (see C3). Pick one path; avoid double-notifying.

### C3. Mobile — land the tap on the right screen
- `NotificationRouter` already maps `membership_status → /membership` (You tab → `ApplicationStatusCard`,
  which renders `review_notes`/`needs_more_info_reason` from the status API). Verify the tap surfaces
  the card prominently.
- For **applicant** pay-bound notifications (`awaiting_payment` / `invoice_issued`), route to the new
  applicant **pay flow** (B4/B5), NOT the member-gated `/invoices` (which would 403 for an applicant).
  Branch on user type / the notification `data.status`.
- Optionally surface the reviewer message in the in-app notification detail (the status card already
  shows it; avoid redundancy).

### C4. Tests
- Backend: listener includes `review_notes` / `needs_more_info_reason` per status; correct channel mask;
  awaiting_payment issuance notifies exactly once.
- Mobile: tap on `membership_status` lands on status card; applicant pay-bound notification routes to pay flow.

---

## 6. End-to-end data flow

```
apply → (admin review) → status change fires MembershipRequestStatusChanged
   → SendMembershipStatusNotification: in-app + FCM push w/ reviewer message + deep-link
   → app: Home/You show ApplicationStatusCard (real status + reviewer notes); no re-apply
awaiting_payment (admin issues invoice)
   → notification "invoice issued, pay" + Home invoice card + Pay now on status card
   → GET .../application/invoice → pay (manual slip → pending_review → admin approve → onboarding)
                                        or (eSewa → verify → onboarding)
   → is_member = true → cards flip to member overview
rejected → notification w/ reason; status card shows rejected; can_apply=true → re-apply allowed
needs_more_info → notification w/ reason; "Update application" → wizard pre-filled → resubmit (A2)
```

---

## 7. Risks / to verify during build (NCDA mandates live API probing)

- eSewa verify → onboarding for a membership-request-owned invoice (should resolve by payment).
- `payments_enabled` gating for Pay-button visibility (applicants too).
- Payment idempotency / double-submit — reuse existing `PaymentService` guards.
- `awaiting_payment` notification fires exactly once (C2) — avoid double-notify with `SendInvoiceIssuedNotification`.
- `needs_more_info` resubmit semantics (A2) — confirm admin expectation (update-in-place vs new request).
- Confirm whether an initial-application invoice can also be created at submit time vs only by admin
  (affects whether the Home invoice card ever shows pre-approval).

---

## 8. Build order (suggested)

1. **A1 + A4** backend applicant invoice/payment endpoints + seeder + tests (unblocks mobile).
2. **C1 + C2** notification enrichment (independent, shippable on its own).
3. **B1–B6** mobile pending parity + Pay now + Home invoice card, wired to A1.
4. **A2 + B7** needs_more_info resubmit (smallest; trimmable).
5. **C3 + C4** mobile deep-link refinement + tests.

Each task: own worktree/branch → tests green → adversarial review → PR → merge/deploy gate →
emulator-verify (mobile) → cleanup/sync.
