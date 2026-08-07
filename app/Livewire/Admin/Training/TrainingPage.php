<?php

namespace App\Livewire\Admin\Training;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tabbed host that merges Training Programs and Training Categories into one
 * page. The existing TrainingTable and CategoryTable components are reused
 * unchanged as the per-tab children. Both tabs share the training.manage gate.
 */
class TrainingPage extends Component
{
    #[Url(except: 'programs')]
    public string $tab = 'programs';

    /** @var list<string> */
    private const TABS = ['programs', 'categories'];

    public function mount(?string $tab = null): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'training.manage'),
            403
        );

        if ($tab && in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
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
        return view('livewire.admin.training.training-page')
            ->layout('layouts.dashboard', [
                'title' => __('training.title'),
            ]);
    }
}
