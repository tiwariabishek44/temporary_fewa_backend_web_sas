<?php

namespace App\Livewire\Admin\Cms;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class CmsPage extends Component
{
    #[Url(except: 'home')]
    public string $tab = 'home';

    private array $allowedTabs = ['home', 'about', 'contact'];

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'cms.home.manage')
            || PermissionHelper::adminCan($admin, 'cms.about.manage')
            || PermissionHelper::adminCan($admin, 'cms.contact.manage'),
            403
        );

        // Coerce to a valid tab. An unknown tab (e.g. the removed 'terms')
        // falls back to the default 'home' rather than rendering a dead tab.
        $this->tab = ($tab && in_array($tab, $this->allowedTabs, true))
            ? $tab
            : 'home';
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, $this->allowedTabs, true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.cms.cms-page')
            ->layout('layouts.dashboard', [
                'title' => __('nav.admin.cms'),
            ]);
    }
}
