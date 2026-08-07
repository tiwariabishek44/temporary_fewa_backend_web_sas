<?php

namespace App\Livewire\Admin\Loans;

use App\Models\LoanInstallment;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class OverdueLoanTable extends Component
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
        $query = LoanInstallment::query()
            ->with(['loan.member.user'])
            ->where('status', LoanInstallment::STATUS_OVERDUE)
            ->where('remaining_amount', '>', 0)
            ->orderBy('due_date');

        if ($this->search) {
            $search = $this->search;
            $query->whereHas('loan', function ($q) use ($search): void {
                $q->where('loan_number', 'like', '%'.$search.'%')
                    ->orWhereHas('member.user', function ($uq) use ($search): void {
                        $uq->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        return view('livewire.admin.loans.overdue-loan-table', [
            'installments' => $query->paginate(15),
        ])->layout('layouts.dashboard');
    }
}
