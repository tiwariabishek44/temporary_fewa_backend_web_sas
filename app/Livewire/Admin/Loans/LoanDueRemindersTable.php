<?php

namespace App\Livewire\Admin\Loans;

use App\Models\LoanInstallment;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class LoanDueRemindersTable extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public function updating(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $today = now()->startOfDay();
        $horizon = $today->copy()->addDays(5);

        $query = LoanInstallment::query()
            ->with(['loan.member.user'])
            ->where('remaining_amount', '>', 0)
            ->where(function ($q) use ($today, $horizon): void {
                // Upcoming installments due within the next 5 days.
                $q->where(function ($upcoming) use ($today, $horizon): void {
                    $upcoming->whereIn('status', [
                        LoanInstallment::STATUS_UPCOMING,
                        LoanInstallment::STATUS_DUE,
                        LoanInstallment::STATUS_PARTIALLY_PAID,
                    ])
                        ->whereDate('due_date', '>=', $today->toDateString())
                        ->whereDate('due_date', '<=', $horizon->toDateString());
                })
                    // Or already overdue installments.
                    ->orWhere('status', LoanInstallment::STATUS_OVERDUE);
            })
            ->orderBy('due_date');

        if ($this->search !== '') {
            $search = $this->search;
            $query->whereHas('loan', function ($q) use ($search): void {
                $q->where('loan_number', 'like', '%'.$search.'%')
                    ->orWhereHas('member.user', function ($uq) use ($search): void {
                        $uq->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        return view('livewire.admin.loans.loan-due-reminders-table', [
            'installments' => $query->paginate(15),
        ])->layout('layouts.dashboard');
    }
}
