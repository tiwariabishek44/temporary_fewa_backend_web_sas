<?php

namespace App\Livewire\Admin\Loans;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Loan;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class LoanDetail extends Component
{
    use InteractsWithToasts;

    public Loan $loan;

    public bool $showCancelModal = false;

    public function mount(Loan $loan): void
    {
        $this->loan = $loan->load([
            'member.user',
            'installments' => fn ($q) => $q->orderBy('installment_number'),
            'payments' => fn ($q) => $q->with('recordedByAdmin')->orderByDesc('payment_date'),
            'createdByAdmin',
        ]);
    }

    public function confirmCancel(): void
    {
        $this->showCancelModal = true;
    }

    public function cancelLoan(): void
    {
        if (in_array($this->loan->status, [Loan::STATUS_COMPLETED, Loan::STATUS_CANCELLED])) {
            $this->toastError('This loan cannot be cancelled.');
            $this->showCancelModal = false;

            return;
        }

        $this->loan->update([
            'status' => Loan::STATUS_CANCELLED,
            'cancelled_at' => now(),
        ]);

        $this->showCancelModal = false;
        $this->toastSuccess('Loan cancelled.');
        $this->loan->refresh();
    }

    public function render(): View
    {
        return view('livewire.admin.loans.loan-detail', [
            'loan' => $this->loan,
        ])->layout('layouts.dashboard');
    }
}
