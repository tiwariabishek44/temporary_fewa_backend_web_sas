<?php

namespace App\Livewire\Admin\Cms;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class PressReleasePage extends Component
{
    #[Url(except: 'press-releases')]
    public string $tab = 'press-releases';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'cms.press_releases.manage'),
            403
        );

        if ($tab && in_array($tab, ['press-releases', 'categories'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['press-releases', 'categories'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.cms.press-release-page')
            ->layout('layouts.dashboard', [
                'title' => __('press_releases.admin.title'),
            ]);
    }
}
