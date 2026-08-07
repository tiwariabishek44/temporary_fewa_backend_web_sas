<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Visibility extends Component
{
    use InteractsWithToasts;

    public string $recallScope = 'registered';

    public string $businessDirectoryScope = 'registered';

    public function mount(): void
    {
        $this->recallScope            = Settings::get('recall.audience_scope', 'registered');
        $this->businessDirectoryScope = Settings::get('business_directory.audience_scope', 'registered');
    }

    public function save(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'setting.visibility.edit'), 403);

        $this->validate([
            'recallScope'            => ['in:registered,members_only'],
            'businessDirectoryScope' => ['in:registered,members_only'],
        ]);

        AppSetting::updateValue('recall.audience_scope', ['value_string' => $this->recallScope], auth('admin')->id());
        AppSetting::updateValue('business_directory.audience_scope', ['value_string' => $this->businessDirectoryScope], auth('admin')->id());

        Settings::flushCache();

        $this->toastSuccess(__('settings.visibility.saved'));
    }

    public function recallModuleEnabled(): bool
    {
        return Settings::isModuleEnabled('recall_reporting');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.visibility', [
            'recallEnabled' => $this->recallModuleEnabled(),
        ]);
    }
}
