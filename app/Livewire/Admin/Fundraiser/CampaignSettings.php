<?php

namespace App\Livewire\Admin\Fundraiser;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CampaignSettings extends Component
{
    use InteractsWithToasts;

    public int $defaultMinDonation = 100;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'fundraiser.settings.manage'), 403);

        $this->defaultMinDonation = (int) Settings::get('fundraiser.default_min_donation_npr', 100);
    }

    public function save(): void
    {
        $this->validate([
            'defaultMinDonation' => ['required', 'integer', 'min:1'],
        ]);

        AppSetting::updateValue('fundraiser.default_min_donation_npr', [
            'value_int' => $this->defaultMinDonation,
        ]);

        Settings::flushCache();

        $this->toastSuccess(__('Settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.admin.fundraiser.campaign-settings');
    }
}
