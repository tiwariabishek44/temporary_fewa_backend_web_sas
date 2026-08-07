<?php

namespace App\Livewire\Admin\Loans;

use App\Support\Loans\LoanRosterQuery;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class LoanHistoryTable extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public string $status = '';

    /** @var array<string> */
    protected $queryString = ['search', 'status'];

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status']);
        $this->resetPage();
    }

    public function render(): View
    {
        $loans = LoanRosterQuery::build([
            'search' => $this->search,
            'status' => $this->status ?: null,
        ])
            ->whereIn('status', ['completed', 'cancelled'])
            ->paginate(15);

        return view('livewire.admin.loans.loan-history-table', [
            'loans' => $loans,
        ])->layout('layouts.dashboard');
    }
}
