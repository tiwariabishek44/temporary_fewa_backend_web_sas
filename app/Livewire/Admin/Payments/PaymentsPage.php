<?php

namespace App\Livewire\Admin\Payments;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class PaymentsPage extends Component
{
    #[Url(except: 'invoices')]
    public string $tab = 'invoices';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'invoices.view')
            || PermissionHelper::adminCan($admin, 'payments.review')
            || PermissionHelper::adminCan($admin, 'payments.methods.manage'),
            403
        );

        if ($tab && in_array($tab, ['invoices', 'review', 'methods'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['invoices', 'review', 'methods'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.payments.payments-page')
            ->layout('layouts.dashboard', [
                'title' => __('nav.admin.payments'),
            ]);
    }
}
