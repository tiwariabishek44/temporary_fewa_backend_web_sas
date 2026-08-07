<?php

namespace App\Livewire\Admin\Professionals;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class ProfessionalsPage extends Component
{
    #[Url(except: 'professionals')]
    public string $tab = 'professionals';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'professionals.view')
            || PermissionHelper::adminCan($admin, 'professionals.manage'),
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

        if (PermissionHelper::adminCan($admin, 'professionals.view')) {
            $tabs[] = 'professionals';
        }

        if (PermissionHelper::adminCan($admin, 'professionals.manage')) {
            $tabs[] = 'categories';
        }

        return $tabs ?: ['professionals'];
    }

    public function render(): View
    {
        return view('livewire.admin.professionals.professionals-page')
            ->layout('layouts.dashboard', [
                'title' => __('professionals.professionals'),
            ]);
    }
}
