<?php

namespace App\Services\Membership;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Thin ownership/guard layer that resolves the invoice an applicant (not-yet-member)
 * is allowed to pay: the latest issued (unpaid) invoice on their CURRENT open
 * membership request. Wraps existing services; never duplicates payment logic.
 */
class ApplicantInvoicePaymentService
{
    /**
     * Request statuses that legitimately still owe payment. A request outside
     * this set (rejected, needs_more_info, pending_review, draft) must NOT
     * expose its invoice to the pay endpoints. Admin reject now voids the
     * request's issued/draft invoices (RequestDetail), and EsewaController
     * mirrors this guard in initiate()/verify(); this status gate is the
     * belt-and-suspenders layer so a not-yet-voided invoice still can't be paid
     * and eSewa verify can't force-approve a non-payable request.
     *
     * @var list<string>
     */
    private const PAYABLE_REQUEST_STATUSES = ['awaiting_payment', 'approved'];

    public function __construct(
        private readonly MembershipApplicationService $applications,
    ) {}

    /**
     * The current open application's latest issued (unpaid) invoice, or null.
     */
    public function currentPayableInvoice(User $user): ?Invoice
    {
        $request = $this->applications->currentApplication($user);

        if (! $request || ! in_array($request->status, self::PAYABLE_REQUEST_STATUSES, true)) {
            return null;
        }

        return $request->invoices()
            ->where('status', Invoice::STATUS_ISSUED)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Resolve + authorize an invoice the applicant may pay.
     *
     * @throws ModelNotFoundException when the invoice is not the caller's
     *                                current payable invoice (not owned, paid,
     *                                void, or no current application).
     */
    public function assertOwnedPayable(User $user, int $invoiceId): Invoice
    {
        $invoice = $this->currentPayableInvoice($user);

        if (! $invoice || $invoice->id !== $invoiceId) {
            throw (new ModelNotFoundException)->setModel(Invoice::class, [$invoiceId]);
        }

        return $invoice;
    }
}
