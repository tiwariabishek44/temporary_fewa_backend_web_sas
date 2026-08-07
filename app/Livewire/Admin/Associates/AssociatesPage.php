<?php

namespace App\Livewire\Admin\Associates;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Two-tab host for the Associates feature (mirrors NewsPage):
 *   - associates : manage associate logos grouped by type (default)
 *   - types      : manage the type taxonomy + per-type placement
 *
 * Each tab is a self-contained child component holding its own list + inline
 * add/edit form.
 */
class AssociatesPage extends Component
{
    #[Url(except: 'associates')]
    public string $tab = 'associates';

    public function mount(?string $tab = null): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'cms.associates.manage'),
            403
        );

        if ($tab !== null && in_array($tab, ['associates', 'types'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['associates', 'types'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.associates.associates-page')
            ->layout('layouts.dashboard', [
                'title' => __('associates.title'),
            ]);
    }
}
