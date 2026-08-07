<?php

namespace App\Services\Loans;

use App\Models\Loan;
use App\Models\LoanInstallment;
use Carbon\Carbon;

class LoanStatusReconciler
{
    /**
     * Reconcile a single loan's installment statuses and loan status against
     * the given date (defaults to now). Idempotent.
     *
     * Used both at backdated-loan creation (so a freshly migrated loan shows
     * the correct status immediately) and by the nightly overdue command, so
     * the rules live in exactly one place.
     */
    public function reconcile(Loan $loan, ?Carbon $asOf = null): void
    {
        $asOf = $asOf ?? now();
        $today = $asOf->toDateString();

        // Never resurrect a terminal-state loan.
        if (in_array($loan->status, [Loan::STATUS_COMPLETED, Loan::STATUS_CANCELLED], true)) {
            return;
        }

        foreach ($loan->installments()->orderBy('due_date')->get() as $installment) {
            if ($installment->status === LoanInstallment::STATUS_PAID) {
                continue;
            }

            $remaining = (float) $installment->remaining_amount;
            $dueDate = $installment->due_date->toDateString();

            if ($dueDate < $today && $remaining > 0) {
                // Past due with money owed -> overdue (covers partially_paid too).
                if ($installment->status !== LoanInstallment::STATUS_OVERDUE) {
                    $installment->update(['status' => LoanInstallment::STATUS_OVERDUE]);
                }
            } elseif ($dueDate === $today && $remaining > 0 && (float) $installment->paid_amount <= 0) {
                // Due today and untouched -> due.
                if ($installment->status !== LoanInstallment::STATUS_DUE) {
                    $installment->update(['status' => LoanInstallment::STATUS_DUE]);
                }
            }
            // Future-dated untouched installments stay upcoming; partially_paid
            // installments not yet past due are left as-is.
        }

        $loan->refresh();
        $loan->recalculateTotals();

        if ($loan->isFullyPaid()) {
            $loan->markCompletedIfPaid();

            return;
        }

        $hasOverdue = $loan->installments()
            ->where('status', LoanInstallment::STATUS_OVERDUE)
            ->exists();

        $loan->update(['status' => $hasOverdue ? Loan::STATUS_OVERDUE : Loan::STATUS_ACTIVE]);
    }
}
