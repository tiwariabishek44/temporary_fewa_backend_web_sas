# Findings — 2026-06-10 — Applicant invoice + payment (Part A/C)

Summary
- Add applicant-scoped (auth:sanctum, NOT ensure.member) endpoints so a not-yet-member applicant at
  awaiting_payment can fetch + pay THEIR current open request's issued invoice (manual slip + eSewa), reusing
  the existing payment + onboarding pipeline; enrich the membership status-change notification listener to carry
  the reviewer's actual message and a precise deep-link; guarantee an awaiting_payment invoice issuance notifies
  the applicant exactly once.

## Probed shapes (reuse verbatim — mobile must parse applicant + member invoices identically)

### Invoice JSON serializer — InvoiceController@show / @index
transformInvoice($invoice, $locale) returns:
  id int; reference string (reference_no); status (draft|issued|paid|void); invoice_type string;
  amount_npr float; issued_at iso8601|null; due_at iso8601|null; paid_at iso8601|null;
  membership_type string|null (locale-aware via membershipRequest.membershipType);
  payment_method {code,name_en,name_ne,instructions_en,instructions_ne}|null;
  payment_accounts [ {id,label,account_name,account_number,bank_name,branch,instructions,qr_code_file_id,qr_code_url} ]
@show additionally merges: payments [ {id,status,submitted_at,reviewed_at,review_notes} ]; download signed-url|null.
Envelope: ApiResponse::success(['invoice' => {...}]).
DECISION: applicant GET .../application/invoice returns the SAME @show shape under data.invoice, or null when no
payable invoice. Implemented by delegating to InvoiceController::show so bytes are byte-identical.

### Manual-slip creation — PaymentController@store
StorePaymentRequest keys: invoice_id (req, exists:invoices), payment_method_code (nullable),
payment_method_account_id (nullable), slip_file_id (req, exists:files,id).
ManualSlipService::submitSlip($invoice, File, $userId, ?PaymentMethodAccount): Payment. Guards: invoice must be
STATUS_ISSUED; rejects if a pending_review payment already exists. Sets status=pending_review, source=manual_slip,
dispatches PaymentReceived. Success (201): { payment: { id, status, submitted_at } }.
DECISION: applicant POST .../application/payment reuses submitSlip and returns the SAME 201 shape.

### eSewa initiate — EsewaController@initiate
Request: invoice_id. Ownership via membershipRequest.user_id ?? member.user_id. Invoice must be STATUS_ISSUED;
needs active eSewa PaymentMethod (driver=esewa). Builds success/failure URLs at /api/v1/payments/esewa/verify.
EsewaGatewayService::initiatePayment($invoice,$method,$ok,$fail): array{form_url, form_params}. Creates pending
Payment (source=gateway, txn_ref=form_params.transaction_uuid). Response (200): { form_url, form_params, payment_id }.
DECISION: applicant endpoint reuses the SAME EsewaGatewayService. Public verify is UNCHANGED — resolves by txn_ref
and runs MembershipOnboardingService::handle, flipping is_member for a membership-request-owned invoice.

### Resolver — MembershipApplicationService
currentApplication(User): ?MembershipRequest = user's LATEST request (eager membershipType, documents).
canUserApply already blocks duplicates while status in draft|pending_review|needs_more_info|awaiting_payment|approved.

### Invoice model
STATUS_DRAFT/ISSUED/PAID/VOID; real amount col = amount_npr. NB SendInvoiceIssuedNotification reads
total_amount_npr (not a column/accessor) -> renders NPR 0.00 (pre-existing bug, fixed under C2).

### InvoiceService
Method is issueForRequest(...) NOT createForRequest. Dispatches InvoiceIssued.

## Notification rail (Part C)
- MembershipRequestStatusChanged dispatched ONLY from RequestDetail::save when status changes. Listener
  SendMembershipStatusNotification (queued) emits in_app|push|email (+sms on approved); generic copy; only
  approved/rejected branches; drops review_notes/needs_more_info_reason.
- InvoiceIssued dispatched from InvoiceService::issueForRequest. Listener SendInvoiceIssuedNotification emits
  type=invoice_issued link /invoices/{id} channels in_app|push|sms|email.
- RequestPayments::createInvoice issues invoice (-> ONE invoice_issued notification) AND sets status
  awaiting_payment WITHOUT dispatching MembershipRequestStatusChanged. So that admin flow emits exactly ONE today.

### C2 single-delivery decision
Two admin paths to awaiting_payment: (1) RequestDetail::save manual status set -> ONE membership_status; (2)
RequestPayments::createInvoice -> ONE invoice_issued; no MembershipRequestStatusChanged. DECISION: keep
invoice_issued as the SINGLE source of truth for the "invoice issued, pay now" message in the createInvoice path;
do NOT additionally dispatch MembershipRequestStatusChanged there. Make it pay-bound + applicant-aware (link ->
applicant pay route) and keep single delivery. Regression test asserts EXACTLY ONE notification on issuance. Also
fix total_amount_npr -> amount_npr in that listener.

## API changes
GET  /api/v1/membership/application/invoice                 auth:sanctum -> { invoice: <show-shape>|null }
POST /api/v1/membership/application/payment                 auth:sanctum -> 201 { payment:{id,status,submitted_at} }
POST /api/v1/membership/application/payment/esewa/initiate  auth:sanctum -> { form_url, form_params, payment_id }
Errors: 404 NOT_FOUND (no current app / no payable invoice / not-owned); 422 (paid/void/not payable / payments
module disabled); validation 422.

## Ownership/guard service (new)
ApplicantInvoicePaymentService: currentPayableInvoice(User): ?Invoice = currentApplication's latest STATUS_ISSUED
invoice (latest issued_at); assertOwnedPayable(User, int): Invoice throws ModelNotFoundException (404) if not the
user's current payable invoice. Respects Settings::isModuleEnabled('payments') at the controller boundary.

## Risks / local-verification gaps
- Tenant-API feature tests 404 locally (no tenant context) — confirmed for existing /api/v1/* HTTP tests. Per
  feedback_tenant_api_tests_404_locally, applicant endpoints verified at SERVICE level + route-name resolution;
  must be live-curl verified on ncda.fewaoms.com after deploy.
- eSewa verify -> onboarding for a membership-request-owned invoice: relies on unchanged verify path; needs live
  eSewa probe to confirm activation end-to-end.

## Tokens needed
- API_AUTH: Sanctum (self-generate dev token via tinker — yes).
- Live curl: staging Bearer for an awaiting_payment applicant on ncda.fewaoms.com.

## Security: applicant payment-slip file ownership (IDOR — residual gap)

Hardening applied (A3 controller):
- slip lookup now requires scope='private' AND collection='payment_slip' (was scope-only,
  copied from the member PaymentController@store:94-96 which checks scope only). Generic 422
  "Selected slip file is invalid." on miss. Regression test:
  test_rejects_private_file_that_is_not_a_payment_slip (a private 'citizenship' file -> 422).

RESIDUAL gap (NOT fully closed here — flagged for a platform-wide decision):
- The `files` table has NO per-app-user ownership column. `files.created_by` FKs `admin_users`,
  not `users`, so the API upload path cannot/does not stamp the uploading user. Therefore the
  applicant payment endpoint (and the existing member PaymentController@store, and document
  resolvers) CANNOT scope a slip/file to its uploader. File ids are sequential/guessable, so a
  user could reference another user's 'payment_slip' file id.
- Why accepted for now: (a) it matches the existing member manual-slip behavior exactly (parity,
  not a new regression); (b) admin manual-slip review before approval is the human backstop —
  a mismatched/reused slip is caught at review; (c) the collection constraint blocks the worse
  case of reusing a citizenship/membership doc as a slip.
- Permanent fix (platform-wide, NOT in this task's scope): add `files.user_id` (or repurpose
  `uploaded_by` -> users) populated by the API file-upload controller, then enforce
  `where('user_id', $request->user()->id)` across ALL slip/document resolvers
  (ApplicantPaymentController, PaymentController@store, ProfileController, DocumentController,
  ProfessionalRegistrationService). Cross-references memory reference_file_id_ownership_gap.
  Flagged to the user for a decision.
