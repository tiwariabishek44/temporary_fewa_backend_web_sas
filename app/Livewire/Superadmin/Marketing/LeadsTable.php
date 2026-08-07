<?php

namespace App\Livewire\Superadmin\Marketing;

use App\Models\MarketingLead;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class LeadsTable extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    protected $paginationTheme = 'tailwind';

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function setStatus(int $leadId, string $status): void
    {
        $valid = array_keys(MarketingLead::STATUSES);
        if (! in_array($status, $valid, true)) {
            return;
        }

        MarketingLead::findOrFail($leadId)->update(['status' => $status]);

        session()->flash('message', "Lead marked {$status}.");
    }

    public function delete(int $leadId): void
    {
        MarketingLead::findOrFail($leadId)->delete();
        session()->flash('message', 'Lead deleted.');
    }

    public function render(): View
    {
        $leads = MarketingLead::query()
            ->when($this->search !== '', function ($q): void {
                $q->where(function ($sub): void {
                    $sub->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('email', 'like', '%' . $this->search . '%')
                        ->orWhere('organization', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->orderByDesc('created_at')
            ->paginate(25);

        return view('livewire.superadmin.marketing.leads-table', [
            'leads' => $leads,
            'statuses' => MarketingLead::STATUSES,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Marketing Leads',
        ]);
    }
}
