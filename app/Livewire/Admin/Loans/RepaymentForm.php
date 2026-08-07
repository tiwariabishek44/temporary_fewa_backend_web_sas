<?php

namespace App\Livewire\Admin\Loans;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Loan;
use App\Services\Loans\LoanPaymentService;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class RepaymentForm extends Component
{
    use InteractsWithToasts;

    public Loan $loan;

    public string $amount = '';

    public string $paymentDate = '';

    public string $paymentMethod = 'cash';

    public string $receiptNumber = '';

    public string $referenceNumber = '';

    public string $notes = '';

    public function mount(Loan $loan): void
    {
        $this->loan = $loan->load(['member.user', 'installments']);
        $this->paymentDate = now()->toDateString();

        // Pre-fill with next installment amount
        $next = $loan->nextInstallment();
        if ($next) {
            $this->amount = (string) $next->remaining_amount;
        }
    }

    public function save(LoanPaymentService $service): void
    {
        $this->validate([
            'amount' => 'required|numeric|min:0.01',
            'paymentDate' => 'required|date',
            'paymentMethod' => 'required|in:cash,bank_deposit,cheque,digital_wallet,other',
            'receiptNumber' => 'nullable|string|max:100',
            'referenceNumber' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:2000',
        ]);

        $admin = auth('admin')->user();

        $service->record($this->loan, [
            'amount' => $this->amount,
            'payment_date' => $this->paymentDate,
            'payment_method' => $this->paymentMethod,
            'receipt_number' => $this->receiptNumber ?: null,
            'reference_number' => $this->referenceNumber ?: null,
            'notes' => $this->notes ?: null,
        ], $admin);

        // Notify member of payment received
        if ($this->loan->member?->user_id) {
            app(NotificationDispatcher::class)->dispatch([
                'user_id' => $this->loan->member->user_id,
                'type' => 'loan_payment_received',
                'title_en' => 'Loan Payment Received',
                'title_ne' => 'ऋण भुक्तानी प्राप्त भयो',
                'body_en' => "Your payment of NPR {$this->amount} for loan {$this->loan->loan_number} has been recorded.",
                'body_ne' => "तपाईंको ऋण {$this->loan->loan_number} को NPR {$this->amount} भुक्तानी दर्ता भयो।",
                'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
                'sent_at' => now(),
            ]);
        }

        // Check if completed and send notification
        $this->loan->refresh();
        if ($this->loan->status === Loan::STATUS_COMPLETED && $this->loan->member?->user_id) {
            app(NotificationDispatcher::class)->dispatch([
                'user_id' => $this->loan->member->user_id,
                'type' => 'loan_completed',
                'title_en' => 'Loan Fully Paid',
                'title_ne' => 'ऋण पूर्ण भुक्तानी',
                'body_en' => "Congratulations! Your loan {$this->loan->loan_number} has been fully repaid.",
                'body_ne' => "बधाई छ! तपाईंको ऋण {$this->loan->loan_number} पूर्ण रूपमा भुक्तानी भयो।",
                'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
                'sent_at' => now(),
            ]);
        }

        $this->toastSuccess('Payment recorded successfully.');

        $this->redirect(route('admin.loans.show', $this->loan));
    }

    public function render(): View
    {
        return view('livewire.admin.loans.repayment-form', [
            'loan' => $this->loan,
            'nextInstallment' => $this->loan->nextInstallment(),
        ])->layout('layouts.dashboard');
    }
}
