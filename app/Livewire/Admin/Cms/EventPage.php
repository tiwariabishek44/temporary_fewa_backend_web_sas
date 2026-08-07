<?php

namespace App\Livewire\Admin\Cms;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class EventPage extends Component
{
    #[Url(except: 'events')]
    public string $tab = 'events';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'cms.events.manage'),
            403
        );

        if ($tab && in_array($tab, ['events', 'categories', 'calendar'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['events', 'categories', 'calendar'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.cms.event-page')
            ->layout('layouts.dashboard', [
                'title' => __('nav.admin.events'),
            ]);
    }
}
