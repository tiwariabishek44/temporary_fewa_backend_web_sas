<?php

namespace App\Livewire\Admin\NcdaBusinessDirectory;

use App\Models\AppSetting;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings as SettingsCache;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Tenant-scoped admin settings page for the NCDA business directory fork.
 *
 * Surfaces the five operational toggles consumed by the rest of the
 * subsystem:
 *  - `gps_enabled`             — whether the apply form prompts the
 *                                member for GPS coordinates.
 *  - `auto_approve`            — when true, member submissions skip the
 *                                pending state and publish immediately.
 *  - `public_enabled`          — exposes the public /directory page.
 *  - `location_required_depth` — how deep the location picker must go
 *                                (province | district | local_level).
 *  - `registration_eligibility`  — who may CREATE a listing (members |
 *                                  registered | both).
 *
 * Settings are persisted to the central `app_settings.ncda_business_directory`
 * row's `value_json` column. The `AppSetting::updateValue` helper takes
 * care of clearing the other typed columns.
 */
class Settings extends Component
{
    public bool $gpsEnabled = false;

    public bool $autoApprove = false;

    public bool $publicEnabled = true;

    public string $locationDepth = 'district';

    public string $registrationEligibility = 'both';

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.settings.manage')) {
            abort(403);
        }

        $settings = (array) (AppSetting::query()->where('key', 'ncda_business_directory')->first()?->value_json ?? []);

        $this->gpsEnabled = (bool) ($settings['gps_enabled'] ?? false);
        $this->autoApprove = (bool) ($settings['auto_approve'] ?? false);
        $this->publicEnabled = (bool) ($settings['public_enabled'] ?? true);
        $this->locationDepth = (string) ($settings['location_required_depth'] ?? 'district');
        $this->registrationEligibility = (string) ($settings['registration_eligibility'] ?? 'both');
    }

    /**
     * Persist all five toggles atomically. The location-depth radio is the
     * only one with a constrained value space — the booleans are validated
     * by Livewire's property type-coercion.
     */
    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.settings.manage')) {
            abort(403);
        }

        $this->validate([
            'locationDepth' => ['required', 'in:province,district,local_level'],
            'registrationEligibility' => ['required', 'in:members,registered,both'],
        ]);

        $admin = auth('admin')->user();

        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => [
                'gps_enabled' => $this->gpsEnabled,
                'auto_approve' => $this->autoApprove,
                'public_enabled' => $this->publicEnabled,
                'location_required_depth' => $this->locationDepth,
                'registration_eligibility' => $this->registrationEligibility,
            ],
        ], $admin?->id);

        // Invalidate the tenant-scoped settings cache so the public /directory page
        // reflects these toggles immediately instead of up to the 300s cache TTL
        // later. (AppSetting::updateValue() now self-flushes too; this explicit call
        // keeps the write-then-flush contract local and obvious.)
        SettingsCache::flushCache();

        session()->flash('ok', __('ncda_business_directory.admin.settings_saved_ok'));
    }

    public function render(): View
    {
        return view('livewire.admin.ncda-business-directory.settings');
    }
}
