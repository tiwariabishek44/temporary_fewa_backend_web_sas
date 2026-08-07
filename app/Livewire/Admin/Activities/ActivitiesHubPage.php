<?php

namespace App\Livewire\Admin\Activities;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Two-tab host for the Activities feature (mirrors AssociatesPage):
 *   - activities : list of activities with search + category/status filters (default)
 *   - categories : manage the activity-category taxonomy (reorder + inline CRUD)
 *
 * Each tab is a self-contained child Livewire component rendering inside this
 * host's dashboard layout. Tab visibility is permission-gated via allowedTabs():
 *   - activities  → `activities.view`
 *   - categories  → `activities.categories.manage`
 */
class ActivitiesHubPage extends Component
{
    #[Url(except: 'activities')]
    public string $tab = 'activities';

    public function mount(?string $tab = null): void
    {
        $allowed = $this->allowedTabs();

        abort_if($allowed === [], 403);

        if ($tab !== null && in_array($tab, $allowed, true)) {
            $this->tab = $tab;
        }

        // Land the user on the first tab they can actually see.
        if (! in_array($this->tab, $allowed, true)) {
            $this->tab = $allowed[0];
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, $this->allowedTabs(), true)) {
            $this->tab = $tab;
        }
    }

    /**
     * The tabs the current admin is permitted to see, in display order.
     *
     * @return array<int, string>
     */
    public function allowedTabs(): array
    {
        $user = auth('admin')->user();
        $tabs = [];

        if (PermissionHelper::adminCan($user, 'activities.view')) {
            $tabs[] = 'activities';
        }

        if (PermissionHelper::adminCan($user, 'activities.categories.manage')) {
            $tabs[] = 'categories';
        }

        return $tabs;
    }

    public function render(): View
    {
        return view('livewire.admin.activities.activities-hub-page', [
            'allowedTabs' => $this->allowedTabs(),
        ])->layout('layouts.dashboard', [
            'title' => __('activities.activities'),
        ]);
    }
}
