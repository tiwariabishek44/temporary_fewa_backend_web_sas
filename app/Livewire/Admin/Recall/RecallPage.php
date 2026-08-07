<?php

namespace App\Livewire\Admin\Recall;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tabbed host that merges Recall Notices and Recall Reports into one page.
 * The existing Index and ReportsInbox components are reused unchanged as the
 * per-tab children.
 */
class RecallPage extends Component
{
    #[Url(except: 'notices')]
    public string $tab = 'notices';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'recall.notices.view')
            || PermissionHelper::adminCan($admin, 'recall.reports.view'),
            403
        );

        $allowed = $this->allowedTabs();

        // Land on the first tab this admin is actually allowed to see.
        $this->tab = $allowed[0];

        if ($tab && in_array($tab, $allowed, true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, $this->allowedTabs(), true)) {
            $this->tab = $tab;
        }
    }

    /** @return list<string> */
    private function allowedTabs(): array
    {
        $admin = auth('admin')->user();
        $tabs = [];

        if (PermissionHelper::adminCan($admin, 'recall.notices.view')) {
            $tabs[] = 'notices';
        }

        if (PermissionHelper::adminCan($admin, 'recall.reports.view')) {
            $tabs[] = 'reports';
        }

        return $tabs ?: ['notices'];
    }

    public function render(): View
    {
        return view('livewire.admin.recall.recall-page')
            ->layout('layouts.dashboard', [
                'title' => __('recall.title'),
            ]);
    }
}
