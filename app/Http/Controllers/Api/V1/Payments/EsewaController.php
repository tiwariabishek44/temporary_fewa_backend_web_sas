<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Payments\EsewaGatewayService;
use App\Services\Payments\InvoiceService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EsewaController extends Controller
{
    public function __construct(
        private readonly EsewaGatewayService $esewaService,
        private readonly InvoiceService $invoiceService,
        private readonly MembershipOnboardingService $onboardingService,
    ) {}

    /**
     * POST /api/v1/payments/esewa/initiate
     *
     * Creates a pending payment and returns form data for eSewa WebView.
     */
    public function initiate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
        ]);

        $invoice = Invoice::findOrFail($validated['invoice_id']);

        // Ensure invoice belongs to the authenticated user
        $user = $request->user();
        $invoiceUserId = $invoice->membershipRequest?->user_id
            ?? $invoice->member?->user_id;

        if ($invoiceUserId !== $user->id) {
            return ApiResponse::error('UNAUTHORIZED', 'This invoice does not belong to you.', [], 403);
        }

        if ($invoice->status !== Invoice::STATUS_ISSUED) {
            return ApiResponse::error('INVOICE_NOT_PAYABLE', 'This invoice is not currently accepting payments.', [], 422);
        }

        // Reject payment when the linked membership request is no longer in a
        // payable state (rejected, needs_more_info, pending_review, draft) —
        // mirrors ApplicantInvoicePaymentService::PAYABLE_REQUEST_STATUSES so a
        // rejected request's (un-voided) invoice can't be paid, and eSewa verify
        // can't force-approve it. Renewal invoices have no request → allowed.
        if (! $this->membershipRequestIsPayable($invoice->membershipRequest)) {
            return ApiResponse::error('INVOICE_NOT_PAYABLE', 'This invoice is not currently accepting payments.', [], 422);
        }

        // Find the eSewa payment method
        $esewaMethod = PaymentMethod::where('driver', PaymentMethod::DRIVER_ESEWA)
            ->where('is_active', true)
            ->first();

        if (! $esewaMethod) {
            return ApiResponse::error('ESEWA_NOT_CONFIGURED', 'eSewa payment is not available.', [], 422);
        }

        $baseUrl = rtrim(config('app.url'), '/');
        $successUrl = "{$baseUrl}/api/v1/payments/esewa/verify?type=success";
        $failureUrl = "{$baseUrl}/api/v1/payments/esewa/verify?type=failure";

        $formData = $this->esewaService->initiatePayment($invoice, $esewaMethod, $successUrl, $failureUrl);

        // Create a pending payment record
        $payment = DB::transaction(function () use ($invoice, $esewaMethod, $user, $formData) {
            return $invoice->payments()->create([
                'payment_method_id' => $esewaMethod->id,
                'method' => Payment::METHOD_GATEWAY_CARD,
                'source' => Payment::SOURCE_GATEWAY,
                'amount_npr' => $invoice->amount_npr,
                'status' => Payment::STATUS_PENDING_REVIEW,
                'review_channel' => 'esewa',
                'txn_ref' => $formData['form_params']['transaction_uuid'],
                'submitted_by' => $user->id,
                'submitted_at' => now(),
            ]);
        });

        return ApiResponse::success([
            'form_url' => $formData['form_url'],
            'form_params' => $formData['form_params'],
            'payment_id' => $payment->id,
        ]);
    }

    /**
     * GET /api/v1/payments/esewa/verify
     *
     * eSewa redirects here after payment. Verifies and processes the result.
     */
    public function verify(Request $request)
    {
        $base64Data = $request->query('data');
        $type = $request->query('type', 'success');
        // `return=web` marks a browser-initiated flow (e.g. the public
        // registration wizard) so the result lands on a normal web page rather
        // than the Flutter-WebView HTML used by the mobile app.
        $isWeb = $request->query('return') === 'web';

        if (! $base64Data) {
            return $this->renderResult('failed', null, 'No payment data received.', $isWeb);
        }

        $esewaMethod = PaymentMethod::where('driver', PaymentMethod::DRIVER_ESEWA)
            ->where('is_active', true)
            ->first();

        if (! $esewaMethod) {
            return $this->renderResult('failed', null, 'eSewa configuration not found.', $isWeb);
        }

        // Verify the callback signature
        $callbackResult = $this->esewaService->verifyCallback($base64Data, $esewaMethod);

        if (! $callbackResult['verified']) {
            // Log only the transaction identifier + status for forensics — never
            // the raw base64 `data` blob (carries HMAC signatures / PII).
            Log::warning('eSewa callback signature verification failed', [
                'transaction_uuid' => $callbackResult['transaction_uuid'],
                'status' => $callbackResult['status'],
            ]);

            return $this->renderResult('failed', null, 'Payment verification failed.', $isWeb);
        }

        $transactionUuid = $callbackResult['transaction_uuid'];
        $status = $callbackResult['status'];

        // Find the payment by transaction reference
        $payment = Payment::where('txn_ref', $transactionUuid)->first();

        if (! $payment) {
            Log::warning('eSewa payment not found for transaction', ['txn_ref' => $transactionUuid]);

            return $this->renderResult('failed', null, 'Payment record not found.', $isWeb);
        }

        // Idempotency: a replayed / double-fired callback for an already-credited
        // payment is a clean no-op success — no second credit, no second
        // onboarding, and never a downgrade of a SUCCEEDED payment to FAILED even
        // if a late failure callback arrives.
        if ($payment->status === Payment::STATUS_SUCCEEDED) {
            return $this->renderResult('success', $payment->id, null, $isWeb);
        }

        // Double-verify via server-to-server API
        $serverVerification = $this->esewaService->verifyTransaction(
            $transactionUuid,
            (float) $payment->amount_npr,
            $esewaMethod,
        );

        $verifiedComplete = $status === 'COMPLETE'
            && $serverVerification['verified']
            && $serverVerification['status'] === 'COMPLETE';

        if ($verifiedComplete) {
            // Serialize concurrent callbacks on the payment row and make EVERY
            // money-state decision (idempotency, invoice still payable, request
            // still payable) on freshly re-read + locked rows, so a concurrent
            // void / reject / credit cannot be raced.
            $outcome = DB::transaction(function () use ($payment, $serverVerification): string {
                $locked = Payment::whereKey($payment->getKey())->lockForUpdate()->first();

                // Idempotent: a racing callback already credited this payment.
                if (! $locked || $locked->status === Payment::STATUS_SUCCEEDED) {
                    return 'success';
                }

                // Lock + re-read the invoice. Only a still-ISSUED invoice may be
                // credited: a VOID invoice (admin voided it) or an already-PAID
                // one must NOT be resurrected/re-credited, and the member must
                // NOT be onboarded against it. The linked request must also
                // still be payable (re-checked here, under the lock).
                $invoice = $locked->invoice()->lockForUpdate()->first();
                $membershipRequest = $invoice?->membershipRequest;

                $payable = $invoice
                    && $invoice->status === Invoice::STATUS_ISSUED
                    && (! $membershipRequest || $this->membershipRequestIsPayable($membershipRequest));

                if (! $payable) {
                    // Safe to write directly: we hold the payment row lock and
                    // have confirmed it is not already SUCCEEDED.
                    $locked->forceFill([
                        'status' => Payment::STATUS_FAILED,
                        'reviewed_at' => now(),
                        'review_notes' => 'eSewa payment not applied: '
                            .$this->unpayableReason($invoice, $membershipRequest),
                    ])->save();

                    return 'not_applied';
                }

                $locked->forceFill([
                    'status' => Payment::STATUS_SUCCEEDED,
                    'reviewed_at' => now(),
                    'review_notes' => 'Auto-verified via eSewa ePay V2. Ref: '.($serverVerification['ref_id'] ?? '-'),
                ])->save();

                $this->invoiceService->markAsPaid($invoice, null, 'eSewa payment verified');

                if ($membershipRequest) {
                    $this->applyMembershipPayment($membershipRequest);
                }

                return 'success';
            });

            if ($outcome === 'success') {
                return $this->renderResult('success', $payment->id, null, $isWeb);
            }

            return $this->renderResult('failed', $payment->id, 'This payment could not be applied.', $isWeb, $payment->invoice_id);
        }

        // Not verified / not COMPLETE. Mark the payment failed, but NEVER
        // downgrade one a concurrent callback already credited — the conditional
        // update on status leaves a SUCCEEDED row untouched.
        Payment::whereKey($payment->getKey())
            ->where('status', '!=', Payment::STATUS_SUCCEEDED)
            ->update([
                'status' => Payment::STATUS_FAILED,
                'reviewed_at' => now(),
                'review_notes' => "eSewa status: {$status}. Server verified: ".($serverVerification['verified'] ? 'yes' : 'no'),
            ]);

        return $this->renderResult('failed', $payment->id, 'Payment was not completed.', $isWeb, $payment->invoice_id);
    }

    /**
     * Whether a payment may be applied given its linked membership request.
     *
     * A null request (e.g. a renewal invoice tied to a member/term rather than
     * an application) is always payable — invoice status is the only gate there.
     * Otherwise the request must be in a payable state; mirrors
     * ApplicantInvoicePaymentService::PAYABLE_REQUEST_STATUSES so rejected /
     * needs_more_info / pending_review / draft requests are rejected.
     */
    protected function membershipRequestIsPayable(?MembershipRequest $membershipRequest): bool
    {
        if (! $membershipRequest) {
            return true;
        }

        return in_array($membershipRequest->status, ['awaiting_payment', 'approved'], true);
    }

    /**
     * Human-readable forensic reason a verified callback was NOT applied — for
     * the payment's review_notes when the invoice/request is no longer payable.
     */
    private function unpayableReason(?Invoice $invoice, ?MembershipRequest $membershipRequest): string
    {
        if (! $invoice) {
            return 'invoice not found.';
        }

        if ($invoice->status !== Invoice::STATUS_ISSUED) {
            return 'invoice not payable (status: '.$invoice->status.').';
        }

        return 'membership request no longer payable (status: '.($membershipRequest?->status ?? 'unknown').').';
    }

    /**
     * Record a verified eSewa payment against a membership request and, when
     * appropriate, onboard the member.
     *
     * Decision by current request status:
     *   - approved        → already reviewed (e.g. auto-approve types approve at
     *                        submission). Mark paid and onboard.
     *   - awaiting_payment → admin reviewed and issued the invoice; payment
     *                        completes the flow. Approve, mark paid, and onboard.
     *   - anything else (e.g. pending_review) → unreviewed self-service
     *                        application. Record the payment but DO NOT approve;
     *                        it must still pass admin review before onboarding.
     */
    protected function applyMembershipPayment(MembershipRequest $membershipRequest): void
    {
        if ($membershipRequest->status === 'approved') {
            $membershipRequest->forceFill([
                'payment_status' => 'paid',
            ])->save();
            $this->onboardingService->handle($membershipRequest);
        } elseif ($membershipRequest->status === 'awaiting_payment') {
            // Admin already reviewed and issued the invoice — payment completes onboarding.
            $membershipRequest->forceFill([
                'payment_status' => 'paid',
                'status' => 'approved',
                'status_changed_at' => now(),
                'reviewed_at' => now(),
            ])->save();
            $this->onboardingService->handle($membershipRequest->fresh());
        } else {
            // Unreviewed application (e.g. pending_review): record payment but DO NOT
            // auto-approve — it must still pass admin review before onboarding.
            $membershipRequest->forceFill([
                'payment_status' => 'paid',
            ])->save();
        }
    }

    /**
     * Render a result the caller can detect.
     *
     * Web flows (`?return=web`, e.g. the public registration wizard) get a real
     * redirect to a normal web page so the browser ends somewhere sane. Mobile
     * flows (default) get the Flutter-WebView-detectable HTML result page.
     */
    private function renderResult(string $status, ?int $paymentId, ?string $message = null, bool $isWeb = false, ?int $invoiceId = null)
    {
        if ($isWeb) {
            if ($status === 'success') {
                // Payment recorded; the request stays pending_review until an
                // admin approves. The confirmation page explains "pending review".
                return redirect()->route('register.submitted');
            }

            // The user is authenticated by this point (account was created during
            // the wizard). route('register.show') is guest-gated and the wizard
            // bounces authenticated users to the dashboard, so the failure flash
            // would be lost there. When we know the invoice, send them to the
            // dashboard invoice page where they can retry payment; otherwise fall
            // back to the dashboard.
            $errorMessage = $message ?? __('registration.payment.failed');

            if ($invoiceId) {
                return redirect()->route('dashboard.payments.show', $invoiceId)
                    ->with('error', $errorMessage);
            }

            return redirect()->route('dashboard')->with('error', $errorMessage);
        }

        $title = $status === 'success' ? 'Payment Successful' : 'Payment Failed';
        $icon = $status === 'success' ? '✓' : '✗';
        $color = $status === 'success' ? '#16a34a' : '#dc2626';
        $msg = $message ?? ($status === 'success' ? 'Your payment has been confirmed.' : 'Payment could not be processed.');

        // The WebView will intercept URLs containing /esewa/result
        $resultUrl = url("/api/v1/payments/esewa/result?status={$status}&payment_id={$paymentId}");

        return response(<<<HTML
        <!DOCTYPE html>
        <html>
        <head>
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$title}</title>
            <style>
                body { font-family: -apple-system, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; background: #f9fafb; }
                .card { text-align: center; padding: 40px; }
                .icon { font-size: 64px; color: {$color}; }
                .title { font-size: 20px; font-weight: 700; margin: 16px 0 8px; color: #111; }
                .msg { font-size: 14px; color: #6b7280; }
            </style>
        </head>
        <body>
            <div class="card">
                <div class="icon">{$icon}</div>
                <div class="title">{$title}</div>
                <div class="msg">{$msg}</div>
            </div>
            <script>
                // Auto-redirect to result URL for WebView interception
                setTimeout(function() { window.location.href = '{$resultUrl}'; }, 1500);
            </script>
        </body>
        </html>
        HTML);
    }
}
