<?php

namespace App\Services\Payments;

use App\Events\InvoiceIssued;
use App\Events\PaymentSucceeded;
use App\Models\AdminUser;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Support\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvoiceService
{
    public function issueForRequest(
        MembershipRequest $membershipRequest,
        PaymentMethod $paymentMethod,
        float $amountNpr,
        ?\DateTimeInterface $dueAt = null,
        ?string $notes = null,
        ?int $memberId = null,
        ?int $membershipTermId = null,
        string $invoiceType = 'initial',
        ?int $issuedBy = null,
        ?int $renewalForMembershipId = null,
        ?\DateTimeInterface $scheduledFor = null
    ): Invoice {
        $membershipRequest->loadMissing('user.member');

        $resolvedMemberId = $memberId
            ?? optional($membershipRequest->user?->member)->id;

        return DB::transaction(function () use ($membershipRequest, $paymentMethod, $amountNpr, $dueAt, $notes, $resolvedMemberId, $membershipTermId, $invoiceType, $issuedBy, $renewalForMembershipId, $scheduledFor): Invoice {
            $issuedAt = now();
            $resolvedDueAt = $dueAt instanceof \DateTimeInterface
                ? Carbon::instance($dueAt)
                : $issuedAt->copy()->addDays((int) Settings::get('billing.invoice_auto_due_days', 7));

            $invoice = $membershipRequest->invoices()->create([
                'member_id' => $resolvedMemberId,
                'membership_term_id' => $membershipTermId,
                'renewal_for_membership_id' => $renewalForMembershipId,
                'payment_method_id' => $paymentMethod->id,
                'amount_npr' => $amountNpr,
                'status' => Invoice::STATUS_ISSUED,
                'invoice_type' => $invoiceType,
                'issued_at' => $issuedAt,
                'scheduled_for' => $scheduledFor,
                'issued_by' => $issuedBy,
                'due_at' => $resolvedDueAt,
                'paid_at' => null,
                'reference_no' => $this->generateReferenceNumber($issuedAt->year),
                'notes' => $notes,
            ]);

            $invoice = $this->ensureMemberLink($invoice->fresh());

            InvoiceIssued::dispatch($invoice);

            return $invoice;
        });
    }

    public function markAsPaid(Invoice $invoice, ?AdminUser $actor = null, ?string $note = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor, $note) {
            // Never resurrect a VOID invoice. Marking it paid would clear
            // voided_at/voided_reason and silently re-activate an invoice an
            // admin deliberately cancelled (e.g. wrong amount / duplicate). A
            // void must be reversed explicitly before it can be paid.
            if ($invoice->status === Invoice::STATUS_VOID) {
                return $invoice;
            }

            $updates = [
                'status' => Invoice::STATUS_PAID,
                'paid_at' => $invoice->paid_at ?? now(),
                'voided_at' => null,
                'voided_reason' => null,
            ];

            if ($actor) {
                $updates['marked_paid_by'] = $actor->id;
                $updates['marked_paid_at'] = now();
            }

            if ($note !== null) {
                $updates['manual_payment_note'] = $note;
            }

            $invoice->forceFill($updates)->save();
            $invoice->refresh();

            $invoice = $this->ensureMemberLink($invoice);

            if (! $invoice->payments()->where('status', Payment::STATUS_SUCCEEDED)->exists()) {
                $this->createAdminOverridePayment($invoice, $actor, $note);
            }

            $invoice = $invoice->fresh();

            if ($invoice->membershipRequest && $invoice->membershipRequest->payment_status !== 'paid') {
                $invoice->membershipRequest->forceFill([
                    'payment_status' => 'paid',
                    'awaiting_payment_at' => null,
                ])->save();
            }

            return $invoice->fresh();
        });
    }

    public function void(Invoice $invoice, string $reason): Invoice
    {
        if ($invoice->status === Invoice::STATUS_PAID) {
            return $invoice;
        }

        $invoice->forceFill([
            'status' => Invoice::STATUS_VOID,
            'voided_at' => now(),
            'voided_reason' => $reason,
            'marked_paid_by' => null,
            'marked_paid_at' => null,
        ])->save();

        return $invoice->fresh();
    }

    private function generateReferenceNumber(int $year): string
    {
        $prefix = sprintf('INV-%d-', $year);

        $maxSequence = DB::table('invoices')
            ->where('reference_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->selectRaw('MAX(CAST(SUBSTRING(reference_no, 10, 5) AS UNSIGNED)) as max_seq')
            ->value('max_seq');

        $nextSequence = ((int) $maxSequence) + 1;

        return $prefix.Str::padLeft((string) $nextSequence, 5, '0');
    }

    public function linkInvoicesForRequest(MembershipRequest $request, Member $member): void
    {
        DB::table('invoices')
            ->where('membership_request_id', $request->id)
            ->whereNull('member_id')
            ->update([
                'member_id' => $member->id,
                'updated_at' => now(),
            ]);
    }

    private function ensureMemberLink(Invoice $invoice): Invoice
    {
        $invoice->loadMissing([
            'member',
            'membershipTerm',
            'renewalForMembership',
            'membershipRequest.user.member',
        ]);

        if ($invoice->member_id) {
            return $invoice;
        }

        $memberId = $invoice->membershipTerm?->member_id
            ?? $invoice->renewalForMembership?->member_id
            ?? optional($invoice->membershipRequest?->user?->member)->id;

        if ($memberId) {
            $invoice->forceFill(['member_id' => $memberId])->save();
            $invoice->refresh();
        }

        return $invoice;
    }

    private function createAdminOverridePayment(Invoice $invoice, ?AdminUser $actor, ?string $note): void
    {
        $paymentMethodId = $invoice->payment_method_id;
        $userId = $invoice->member?->user_id ?? $invoice->membershipRequest?->user_id;

        if (! $paymentMethodId || ! $userId) {
            return;
        }

        $payment = $invoice->payments()->create([
            'payment_method_id' => $paymentMethodId,
            'payment_method_account_id' => null,
            'method' => Payment::METHOD_ADMIN_OVERRIDE,
            'source' => Payment::SOURCE_ADMIN_OVERRIDE,
            'amount_npr' => $invoice->amount_npr,
            'status' => Payment::STATUS_SUCCEEDED,
            'review_channel' => 'admin_override',
            'txn_ref' => null,
            'slip_path' => null,
            'slip_original_name' => null,
            'slip_mime' => null,
            'slip_size' => null,
            'submitted_by' => $userId,
            'submitted_at' => now(),
            'reviewed_by' => $actor?->id,
            'reviewed_at' => now(),
            'review_notes' => $note,
        ]);

        // Public extension point — Accounting mirror listener subscribes to
        // this. Any other module-level reactions to successful payments
        // belong here too.
        event(new PaymentSucceeded($payment));

        // TODO: PaymentReversed has no inline trigger in this codebase yet
        // (Payment status flips to 'reversed' don't have a centralised path).
        // When a reversal pipeline is introduced, fire `PaymentReversed` from
        // there so the accounting mirror is voided.
    }
}
