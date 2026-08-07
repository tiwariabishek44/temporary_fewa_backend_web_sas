<?php

namespace App\Livewire\Admin\NcdaBusinessDirectory;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tabbed shell for the NCDA business-directory fork.
 *
 * Deliberate deviation from the original module (see plan "Deliberate
 * deviations" #2): the fork does NOT integrate settings/fields into the
 * shared global SettingsPage. Instead this page hosts all four tabs
 * itself — `listings|categories|fields|settings` — mounting the forked
 * FieldsConfig and Settings components as the `fields`/`settings` tab
 * panels, keeping the fork fully self-contained.
 */
class NcdaBusinessDirectoryPage extends Component
{
    #[Url(except: 'listings')]
    public string $tab = 'listings';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'ncda_business_directory.view')
            || PermissionHelper::adminCan($admin, 'ncda_business_directory.categories.view')
            || PermissionHelper::adminCan($admin, 'ncda_business_directory.fields.manage')
            || PermissionHelper::adminCan($admin, 'ncda_business_directory.settings.manage'),
            403
        );

        if ($tab && in_array($tab, $this->allowedTabs(), true)) {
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

        if (PermissionHelper::adminCan($admin, 'ncda_business_directory.view')) {
            $tabs[] = 'listings';
        }

        if (PermissionHelper::adminCan($admin, 'ncda_business_directory.categories.view')) {
            $tabs[] = 'categories';
        }

        if (PermissionHelper::adminCan($admin, 'ncda_business_directory.fields.manage')) {
            $tabs[] = 'fields';
        }

        if (PermissionHelper::adminCan($admin, 'ncda_business_directory.settings.manage')) {
            $tabs[] = 'settings';
        }

        return $tabs ?: ['listings'];
    }

    public function render(): View
    {
        return view('livewire.admin.ncda-business-directory.ncda-business-directory-page')
            ->layout('layouts.dashboard', [
                'title' => __('Business Directory'),
            ]);
    }
}
