<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\MembershipRequest;
use App\Models\Payment;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * Registration confirmation page — the terminal step of the self-service wizard.
 *
 * The freshly-authenticated applicant is redirected here by
 * RegistrationWizard::submit() / payWithSlip() (and the "pay later" link). It is
 * an informative "Application received" state that reflects the applicant's
 * actual review/payment status — NOT a bounce into the /dashboard portal — so a
 * new registrant sees a clear, reassuring confirmation instead of a bare stub or
 * the generic dashboard.
 *
 * Status is derived from the applicant's most recent membership request:
 *   - free / pay-later request awaiting nothing payable → "Application received".
 *   - paid request with a slip/online payment pending review → "Payment received
 *     — under review".
 *   - paid request still awaiting payment (no payment submitted) → "Awaiting
 *     payment".
 * Membership always activates only after admin approval, which the copy states.
 */
class RegisterSubmittedController extends Controller
{
    /** Derived display states for the confirmation page. */
    private const STATE_RECEIVED = 'received';

    private const STATE_PAYMENT_REVIEW = 'payment_review';

    private const STATE_AWAITING_PAYMENT = 'awaiting_payment';

    public function __invoke(): View
    {
        $request = $this->latestRequestForUser();

        return view('registration.submitted', [
            'submittedState' => $this->resolveState($request),
        ]);
    }

    private function latestRequestForUser(): ?MembershipRequest
    {
        $userId = Auth::id();

        if ($userId === null) {
            return null;
        }

        return MembershipRequest::query()
            ->where('user_id', $userId)
            ->latest('id')
            ->first();
    }

    /**
     * Map the request's payment_status (+ any pending payment) onto one of the
     * three display states. A null request (direct visit without a request)
     * degrades gracefully to the neutral "received" state.
     */
    private function resolveState(?MembershipRequest $request): string
    {
        if ($request === null || $request->payment_status !== 'pending') {
            // Free / not_required / already paid → neutral received confirmation.
            return self::STATE_RECEIVED;
        }

        // A paid request: distinguish "a slip/payment is in review" from "still
        // awaiting any payment" so the applicant knows whether action remains.
        $hasPendingPayment = Payment::query()
            ->whereHas('invoice', fn ($q) => $q->where('membership_request_id', $request->id))
            ->where('status', Payment::STATUS_PENDING_REVIEW)
            ->exists();

        return $hasPendingPayment
            ? self::STATE_PAYMENT_REVIEW
            : self::STATE_AWAITING_PAYMENT;
    }
}
