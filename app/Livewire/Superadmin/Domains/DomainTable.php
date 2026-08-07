<?php

namespace App\Livewire\Superadmin\Domains;

use App\Models\Domain;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class DomainTable extends Component
{
    use WithPagination;

    public string $search = '';

    protected $paginationTheme = 'tailwind';

    public function updating(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function deleteDomain(int $domainId): void
    {
        $domain = Domain::findOrFail($domainId);

        if ($domain->is_primary) {
            session()->flash('error', 'Cannot delete the primary domain.');
            return;
        }

        $domain->delete();
        session()->flash('message', "Domain '{$domain->domain}' deleted.");
    }

    public function render(): View
    {
        $domains = Domain::query()
            ->with('tenant')
            ->when($this->search !== '', function ($query): void {
                $query->where('domain', 'like', '%' . $this->search . '%');
            })
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('livewire.superadmin.domains.domain-table', [
            'domains' => $domains,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Domains',
        ]);
    }
}
