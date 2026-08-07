<?php

namespace App\Support\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use ReflectionClass;

/**
 * The SINGLE source of truth for what a MEMBER sees on one of their invoices.
 *
 * WHY THIS EXISTS
 * ---------------
 * Before this class, both the member invoice list and the invoice detail page
 * decided "show the Submit payment button" from `invoice.status === 'issued'`
 * alone. That is wrong: an invoice stays `issued` for the whole time an admin is
 * reviewing the slip the member already uploaded, so a member who had ALREADY
 * paid was still invited to "Submit payment" — and if they did, they hit a raw
 * ValidationException from ManualSlipService ("A slip is already pending review
 * for this invoice."). The real state lives across TWO tables and neither one
 * expresses it alone.
 *
 * THE COLUMNS THAT ACTUALLY DRIVE THE STATE
 * -----------------------------------------
 *   invoices.status   enum('draft','issued','paid','void')            (Invoice::STATUS_*)
 *   payments.status   enum('pending_review','succeeded','failed','reversed')  (Payment::STATUS_*)
 *   payments.submitted_at / review_notes / slip_file_id / slip_path
 *
 * The member-facing state is the pair (invoice.status, latest payment.status):
 *
 *   invoice=draft                             → SCHEDULED      (not issued yet — no CTA)
 *   invoice=void                              → VOIDED         (no CTA)
 *   invoice=paid                              → SETTLED        (no CTA)
 *   invoice=issued + no payment rows          → NOT_SUBMITTED  (CTA: submit)
 *   invoice=issued + payment=pending_review   → UNDER_REVIEW   (NO CTA — this is the bug fix)
 *   invoice=issued + payment=failed|reversed  → REJECTED       (CTA: re-submit + reason)
 *
 * The invoice status is checked BEFORE the payment status on purpose: once an
 * admin approves a slip, InvoiceService::markAsPaid() flips the invoice to
 * `paid` while the payment row becomes `succeeded`, so `paid` is authoritative.
 * A `reversed` payment sitting under a still-`issued` invoice is an admin having
 * undone a settlement — the member must be able to pay again, so it maps to
 * REJECTED (with the reviewer's note), not to a dead end.
 *
 * Both App\Livewire\User\Invoices\Index (list rows) and ...\Invoices\Show
 * (detail page) resolve through here, which is what stops the two surfaces from
 * ever contradicting each other.
 */
final class MemberInvoiceState
{
    /** Issued, nothing uploaded yet. The only state that means "please pay". */
    public const NOT_SUBMITTED = 'not_submitted';

    /** Slip uploaded, waiting on an admin. Non-actionable. */
    public const UNDER_REVIEW = 'under_review';

    /** Slip was rejected (or a settlement was reversed). Actionable again. */
    public const REJECTED = 'rejected';

    /** Settled. */
    public const SETTLED = 'settled';

    /** Cancelled by the organization. */
    public const VOIDED = 'voided';

    /** A draft/renewal invoice the org has not issued yet. */
    public const SCHEDULED = 'scheduled';

    /** No payment call-to-action at all. */
    public const CTA_NONE = 'none';

    /** Primary CTA: "Submit payment". */
    public const CTA_SUBMIT = 'submit';

    /** Primary CTA: "Re-submit payment". */
    public const CTA_RESUBMIT = 'resubmit';

    /**
     * Invoice statuses a member is allowed to see, DERIVED from the real
     * Invoice::STATUS_* constants (never a hand-typed list — add a constant to
     * the model and it shows up here, and therefore as a tab, automatically).
     *
     * STATUS_DRAFT is subtracted: a draft invoice is an internal scheduling
     * artifact (RenewalService pre-creates the next term's invoice and only
     * flips it to `issued` at the configured D-30 window). Listing it would ask
     * a member to settle an invoice the organization has not issued.
     *
     * @return list<string>
     */
    public static function memberFacingInvoiceStatuses(): array
    {
        $statuses = [];

        foreach ((new ReflectionClass(Invoice::class))->getConstants() as $name => $value) {
            if (str_starts_with($name, 'STATUS_') && $value !== Invoice::STATUS_DRAFT) {
                $statuses[] = $value;
            }
        }

        return $statuses;
    }

    /**
     * The payment attempt that decides the state: the newest submission.
     *
     * Ordered by submitted_at then id so a re-submitted slip always wins over
     * the rejected one it replaced, even when both share a timestamp (the same
     * second is entirely possible in tests and in fast re-submits).
     */
    public static function latestPayment(Invoice $invoice): ?Payment
    {
        return $invoice->payments
            ->sortByDesc(fn (Payment $payment) => [$payment->submitted_at?->getTimestamp() ?? 0, $payment->id])
            ->first();
    }

    /**
     * Resolve the state from a hydrated invoice (its `payments` relation must be
     * loaded — every caller eager-loads it).
     */
    public static function for(Invoice $invoice): string
    {
        return self::resolve($invoice->status, self::latestPayment($invoice)?->status);
    }

    /**
     * The state machine itself, in terms of the two real enum columns.
     */
    public static function resolve(?string $invoiceStatus, ?string $paymentStatus): string
    {
        return match ($invoiceStatus) {
            Invoice::STATUS_PAID => self::SETTLED,
            Invoice::STATUS_VOID => self::VOIDED,
            Invoice::STATUS_DRAFT => self::SCHEDULED,
            Invoice::STATUS_ISSUED => match ($paymentStatus) {
                Payment::STATUS_PENDING_REVIEW => self::UNDER_REVIEW,
                Payment::STATUS_FAILED, Payment::STATUS_REVERSED => self::REJECTED,
                // A `succeeded` payment under a still-`issued` invoice can only
                // be a half-applied settlement; treat it as under review rather
                // than inviting a second payment.
                Payment::STATUS_SUCCEEDED => self::UNDER_REVIEW,
                default => self::NOT_SUBMITTED,
            },
            default => self::SCHEDULED,
        };
    }

    /**
     * Which payment call-to-action (if any) this state earns.
     *
     * UNDER_REVIEW / SETTLED / VOIDED / SCHEDULED deliberately return CTA_NONE —
     * that is the whole point of the class.
     */
    public static function cta(string $state): string
    {
        return match ($state) {
            self::NOT_SUBMITTED => self::CTA_SUBMIT,
            self::REJECTED => self::CTA_RESUBMIT,
            default => self::CTA_NONE,
        };
    }

    /**
     * True when the member may upload (or re-upload) a slip. Used by BOTH the
     * view (to decide whether to render the upload form) and Show::submitSlip()
     * (to refuse a POST that raced the UI), so a stale tab cannot double-submit.
     */
    public static function acceptsSlip(string $state): bool
    {
        return self::cta($state) !== self::CTA_NONE;
    }

    /**
     * The single colour vocabulary, shared by the list and the detail page.
     * One tone per state, never re-used for a different meaning.
     *
     *   brand   → in progress, we have your money in hand (under review)
     *   warning → your move (unpaid)
     *   danger  → something went wrong (rejected)
     *   success → settled
     *   neutral → nothing to do (voided / scheduled)
     */
    public static function tone(string $state): string
    {
        return match ($state) {
            self::NOT_SUBMITTED => 'warning',
            self::UNDER_REVIEW => 'brand',
            self::REJECTED => 'danger',
            self::SETTLED => 'success',
            default => 'neutral',
        };
    }
}
