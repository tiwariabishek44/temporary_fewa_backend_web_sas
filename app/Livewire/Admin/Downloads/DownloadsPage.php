<?php

namespace App\Livewire\Admin\Downloads;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DownloadsPage extends Component
{
    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'downloads.manage'),
            403
        );
    }

    public function render(): View
    {
        return view('livewire.admin.downloads.downloads-page')
            ->layout('layouts.dashboard', [
                'title' => __('downloads.admin.page_title'),
            ]);
    }
}
