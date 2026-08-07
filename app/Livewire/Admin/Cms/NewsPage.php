<?php

namespace App\Livewire\Admin\Cms;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class NewsPage extends Component
{
    #[Url(except: 'news')]
    public string $tab = 'news';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'cms.news.manage'),
            403
        );

        if ($tab && in_array($tab, ['news', 'categories'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['news', 'categories'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.cms.news-page')
            ->layout('layouts.dashboard', [
                'title' => __('nav.admin.news'),
            ]);
    }
}
