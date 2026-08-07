<?php

namespace App\Livewire\Admin\Billing;

use App\Models\TenantInvoice;
use App\Models\TenantSubscription;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tenant-side billing page (read-only). Shows the current org's active plan
 * and the history of invoices. All data lives in central; the models target
 * the central connection so this works inside tenant request context.
 */
class BillingPage extends Component
{
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public function render(): View
    {
        $tenant = tenant();

        if ($tenant === null) {
            abort(404);
        }

        $activeSubscription = TenantSubscription::with('plan')
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('status', ['active', 'trial'])
            ->orderByDesc('id')
            ->first();

        $invoices = TenantInvoice::where('tenant_id', $tenant->getKey())
            ->orderByDesc('id')
            ->paginate(15);

        return view('livewire.admin.billing.billing-page', [
            'activeSubscription' => $activeSubscription,
            'invoices' => $invoices,
            'tenant' => $tenant,
        ])->layout('layouts.dashboard', [
            'title' => 'Billing & Subscription',
        ]);
    }
}
