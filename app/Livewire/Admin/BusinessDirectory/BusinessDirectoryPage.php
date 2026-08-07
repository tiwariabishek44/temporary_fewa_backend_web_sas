<?php

namespace App\Livewire\Admin\BusinessDirectory;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class BusinessDirectoryPage extends Component
{
    #[Url(except: 'listings')]
    public string $tab = 'listings';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'business_directory.view')
            || PermissionHelper::adminCan($admin, 'business_directory.categories.view'),
            403
        );

        if ($tab && in_array($tab, $this->allowedTabs(), true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, $this->allowedTabs(), true)) {
            $this->tab = $tab;
        }
    }

    /** @return list<string> */
    private function allowedTabs(): array
    {
        $admin = auth('admin')->user();
        $tabs = [];

        if (PermissionHelper::adminCan($admin, 'business_directory.view')) {
            $tabs[] = 'listings';
        }

        if (PermissionHelper::adminCan($admin, 'business_directory.categories.view')) {
            $tabs[] = 'categories';
        }

        return $tabs ?: ['listings'];
    }

    public function render(): View
    {
        return view('livewire.admin.business-directory.business-directory-page')
            ->layout('layouts.dashboard', [
                'title' => __('Business Directory'),
            ]);
    }
}
