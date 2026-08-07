<?php

namespace App\Livewire\Admin\Cms;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class AppManagePage extends Component
{
    #[Url(except: 'app-slider')]
    public string $tab = 'app-slider';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'cms.app-slider.manage'),
            403
        );

        if ($tab && in_array($tab, ['app-slider'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['app-slider'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.cms.app-manage-page')
            ->layout('layouts.dashboard', [
                'title' => __('App Manage'),
            ]);
    }
}
