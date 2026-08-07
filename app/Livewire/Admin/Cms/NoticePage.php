<?php

namespace App\Livewire\Admin\Cms;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class NoticePage extends Component
{
    #[Url(except: 'notices')]
    public string $tab = 'notices';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'cms.notices.manage'),
            403
        );

        if ($tab && in_array($tab, ['notices', 'delivery-reports'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['notices', 'delivery-reports'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.cms.notice-page')
            ->layout('layouts.dashboard', [
                'title' => __('nav.admin.notices'),
            ]);
    }
}
