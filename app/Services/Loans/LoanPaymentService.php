<?php

namespace App\Services\Loans;

use App\Models\AdminUser;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LoanPaymentService
{
    /**
     * Record a loan repayment and distribute it against earliest unpaid installments.
     */
    public function record(Loan $loan, array $data, AdminUser $admin): LoanPayment
    {
        $amount = (float) $data['amount'];

        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be positive.');
        }

        if (in_array($loan->status, [Loan::STATUS_COMPLETED, Loan::STATUS_CANCELLED])) {
            throw new InvalidArgumentException('Cannot record payment on a completed or cancelled loan.');
        }

        return DB::transaction(function () use ($loan, $data, $admin, $amount): LoanPayment {
            $payment = LoanPayment::create([
                'loan_id' => $loan->id,
                'loan_installment_id' => null,
                'member_id' => $loan->member_id,
                'amount' => $amount,
                'payment_date' => $data['payment_date'],
                'payment_method' => $data['payment_method'],
                'receipt_number' => $data['receipt_number'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by_admin_id' => $admin->id,
            ]);

            $this->distributePayment($loan, $payment, $amount);

            $loan->refresh();
            $loan->recalculateTotals();
            $loan->markCompletedIfPaid();

            // Update loan status to active if it was overdue and now has no overdue installments
            $loan->refresh();
            if ($loan->status === Loan::STATUS_OVERDUE && $loan->overdueInstallments()->doesntExist()) {
                $loan->update(['status' => Loan::STATUS_ACTIVE]);
            }

            return $payment;
        });
    }

    private function distributePayment(Loan $loan, LoanPayment $payment, float $remaining): void
    {
        $unpaidInstallments = $loan->installments()
            ->whereNotIn('status', [LoanInstallment::STATUS_PAID])
            ->orderBy('due_date')
            ->get();

        $firstInstallmentId = null;

        foreach ($unpaidInstallments as $installment) {
            if ($remaining <= 0) {
                break;
            }

            $due = (float) $installment->remaining_amount;

            if ($due <= 0) {
                continue;
            }

            $apply = min($remaining, $due);
            $newPaid = round((float) $installment->paid_amount + $apply, 2);
            $newRemaining = round($due - $apply, 2);

            $status = $newRemaining <= 0
                ? LoanInstallment::STATUS_PAID
                : LoanInstallment::STATUS_PARTIALLY_PAID;

            $installment->update([
                'paid_amount' => $newPaid,
                'remaining_amount' => $newRemaining,
                'status' => $status,
                'paid_at' => $status === LoanInstallment::STATUS_PAID ? now() : $installment->paid_at,
            ]);

            if ($firstInstallmentId === null) {
                $firstInstallmentId = $installment->id;
            }

            $remaining = round($remaining - $apply, 2);
        }

        // Link payment to the first installment it touched
        if ($firstInstallmentId !== null) {
            $payment->update(['loan_installment_id' => $firstInstallmentId]);
        }
    }
}
