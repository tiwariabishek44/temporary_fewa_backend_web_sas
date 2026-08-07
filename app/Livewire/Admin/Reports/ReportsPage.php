<?php

namespace App\Livewire\Admin\Reports;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class ReportsPage extends Component
{
    #[Url(except: 'financial')]
    public string $tab = 'financial';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'reports.financial.view')
            || PermissionHelper::adminCan($admin, 'reports.membership.view'),
            403
        );

        if ($tab && in_array($tab, ['financial', 'membership'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['financial', 'membership'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.reports.reports-page')
            ->layout('layouts.dashboard', [
                'title' => __('nav.sections.reports'),
            ]);
    }
}
