<?php

namespace App\Livewire\Admin\Loans;

use App\Support\Loans\LoanRosterQuery;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class LoanTable extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public string $status = '';

    public string $from = '';

    public string $to = '';

    /** @var array<string> */
    protected $queryString = ['search', 'status', 'from', 'to'];

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status', 'from', 'to']);
        $this->resetPage();
    }

    public function render(): View
    {
        $loans = LoanRosterQuery::build([
            'search' => $this->search,
            'status' => $this->status ?: null,
            'from' => $this->from ?: null,
            'to' => $this->to ?: null,
        ])->paginate(15);

        return view('livewire.admin.loans.loan-table', [
            'loans' => $loans,
        ])->layout('layouts.dashboard');
    }
}
