<?php

namespace App\Livewire\Superadmin\Billing;

use App\Models\TenantInvoice;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class InvoiceTable extends Component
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

    public function render(): View
    {
        $invoices = TenantInvoice::query()
            ->with(['tenant', 'subscription.plan'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('invoice_number', 'like', '%' . $this->search . '%')
                        ->orWhereHas('tenant', function ($t): void {
                            $t->where('name', 'like', '%' . $this->search . '%')
                                ->orWhere('slug', 'like', '%' . $this->search . '%');
                        });
                });
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.superadmin.billing.invoice-table', [
            'invoices' => $invoices,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Billing & Invoicing',
        ]);
    }
}
