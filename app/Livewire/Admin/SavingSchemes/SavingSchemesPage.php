<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class SavingSchemesPage extends Component
{
    #[Url]
    public string $tab = 'schemes';

    private const TABS = ['schemes', 'categories'];

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.view'), 403);

        if ($tab !== null && in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'schemes';
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.saving-schemes.saving-schemes-page')
            ->layout('layouts.dashboard', ['title' => __('saving_schemes.title')]);
    }
}
