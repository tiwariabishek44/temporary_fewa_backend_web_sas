<?php

namespace App\Services\Accounting;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Creates / voids accounting mirror rows for membership Payments.
 *
 * Idempotent via the unique index on (source, source_payment_id). Callers
 * (typically the listener) should be safe to invoke any number of times for
 * the same Payment.
 */
class MirrorMembershipPaymentService
{
    /**
     * Create the mirror income transaction for a succeeded Payment.
     * Returns the existing mirror if one already exists (idempotent).
     * Returns null if the system "Membership Income" category is missing
     * (logged warning; the seeder is responsible for creating it).
     */
    public function mirror(Payment $payment): ?AccountingTransaction
    {
        $existing = AccountingTransaction::query()
            ->where('source', AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT)
            ->where('source_payment_id', $payment->id)
            ->first();

        if ($existing) {
            // Re-activate if it was voided due to an earlier reversal that's
            // now being re-confirmed.
            if ($existing->isVoided()) {
                $existing->forceFill([
                    'voided_at' => null,
                    'void_reason' => null,
                ])->save();
            }

            return $existing->fresh();
        }

        $category = AccountingCategory::query()
            ->where('slug', AccountingCategory::SLUG_MEMBERSHIP_INCOME)
            ->first();

        if (! $category) {
            Log::warning('accounting.mirror.missing_category', [
                'payment_id' => $payment->id,
                'slug' => AccountingCategory::SLUG_MEMBERSHIP_INCOME,
            ]);

            return null;
        }

        $occurredOn = ($payment->reviewed_at ?? $payment->submitted_at ?? $payment->created_at);
        $occurredOn = $occurredOn instanceof Carbon
            ? $occurredOn->toDateString()
            : Carbon::parse($occurredOn)->toDateString();

        try {
            return AccountingTransaction::query()->create([
                'type' => AccountingTransaction::TYPE_INCOME,
                'category_id' => $category->id,
                'amount_npr' => $payment->amount_npr,
                'occurred_on' => $occurredOn,
                'reference_no' => $payment->txn_ref,
                'payee_or_payer' => null,
                'payment_method_id' => $payment->payment_method_id,
                'description' => "Membership payment #{$payment->id}",
                'description_ne' => null,
                'receipt_file_id' => null,
                'source' => AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT,
                'source_payment_id' => $payment->id,
                'recorded_by_admin_user_id' => $payment->reviewed_by,
            ]);
        } catch (QueryException $e) {
            // Unique-index race: another worker beat us to it. Re-fetch the
            // canonical row and return it.
            if ($this->isUniqueViolation($e)) {
                return AccountingTransaction::query()
                    ->where('source', AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT)
                    ->where('source_payment_id', $payment->id)
                    ->first();
            }

            throw $e;
        }
    }

    /**
     * Void the mirror created for this Payment. No-op if no mirror exists or
     * it is already voided.
     */
    public function voidMirror(Payment $payment): ?AccountingTransaction
    {
        $mirror = AccountingTransaction::query()
            ->where('source', AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT)
            ->where('source_payment_id', $payment->id)
            ->first();

        if (! $mirror || $mirror->isVoided()) {
            return $mirror;
        }

        $mirror->forceFill([
            'voided_at' => now(),
            'void_reason' => 'Source payment reversed',
        ])->save();

        return $mirror->fresh();
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // MySQL error code 1062 = ER_DUP_ENTRY
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
