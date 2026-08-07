<?php

namespace App\Livewire\Admin\Legal;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class LegalPage extends Component
{
    #[Url]
    public string $tab = 'documents';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'legal.view'), 403);

        if ($tab && in_array($tab, ['documents', 'categories'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['documents', 'categories'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.legal.legal-page')
            ->layout('layouts.dashboard', [
                'title' => __('legal.admin.page_title'),
            ]);
    }
}
