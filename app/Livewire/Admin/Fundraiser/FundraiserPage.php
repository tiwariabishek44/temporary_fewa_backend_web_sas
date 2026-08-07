<?php

namespace App\Livewire\Admin\Fundraiser;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class FundraiserPage extends Component
{
    #[Url(except: 'campaigns')]
    public string $tab = 'campaigns';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'fundraiser.campaigns.manage')
            || PermissionHelper::adminCan($admin, 'fundraiser.donations.view')
            || PermissionHelper::adminCan($admin, 'fundraiser.payments.review'),
            403
        );

        if ($tab && in_array($tab, ['campaigns', 'donations', 'review', 'settings'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['campaigns', 'donations', 'review', 'settings'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.fundraiser.fundraiser-page')
            ->layout('layouts.dashboard', [
                'title' => __('Fundraising'),
            ]);
    }
}
