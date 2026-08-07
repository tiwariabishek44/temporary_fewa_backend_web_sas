<?php

namespace App\Livewire\Admin\Alerts;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Services\Alerts\AlertSettings;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Master/admin-facing settings page for the alerts module. Until per-sub-org
 * settings tables exist, these are platform-wide defaults; the admin scope
 * gating is enforced by the route middleware.
 */
class AlertSettingsPage extends Component
{
    use InteractsWithToasts;

    public bool $enabled = true;

    public bool $allowNationwide = true;

    public int $archiveAfterDays = 30;

    public int $maxPhotosPerAlert = 4;

    public int $titleMaxLength = 120;

    public int $bodyMaxLength = 1000;

    public string $moderationMode = AlertSettings::MODE_PRE_MODERATED;

    public int $vibrationMs = 2400;

    public function mount(): void
    {
        $this->enabled = AlertSettings::enabled();
        $this->allowNationwide = AlertSettings::allowNationwide();
        $this->archiveAfterDays = AlertSettings::archiveAfterDays();
        $this->maxPhotosPerAlert = AlertSettings::maxPhotos();
        $this->titleMaxLength = AlertSettings::titleMaxLength();
        $this->bodyMaxLength = AlertSettings::bodyMaxLength();
        $this->moderationMode = AlertSettings::moderationMode();
        $this->vibrationMs = AlertSettings::vibrationMs();
    }

    public function save(): void
    {
        $this->validate([
            'enabled' => ['boolean'],
            'allowNationwide' => ['boolean'],
            'archiveAfterDays' => ['integer', 'min:1', 'max:365'],
            'maxPhotosPerAlert' => ['integer', 'min:1', 'max:10'],
            'titleMaxLength' => ['integer', 'min:30', 'max:300'],
            'bodyMaxLength' => ['integer', 'min:100', 'max:5000'],
            'moderationMode' => ['required', 'in:'.AlertSettings::MODE_PRE_MODERATED.','.AlertSettings::MODE_POST_MODERATED],
            'vibrationMs' => ['integer', 'min:1000', 'max:5000'],
        ]);

        $this->persist('alerts.enabled', ['value_bool' => $this->enabled]);
        $this->persist('alerts.allow_nationwide_reach', ['value_bool' => $this->allowNationwide]);
        $this->persist('alerts.archive_after_days', ['value_int' => $this->archiveAfterDays]);
        $this->persist('alerts.max_photos_per_alert', ['value_int' => $this->maxPhotosPerAlert]);
        $this->persist('alerts.title_max_length', ['value_int' => $this->titleMaxLength]);
        $this->persist('alerts.body_max_length', ['value_int' => $this->bodyMaxLength]);
        $this->persist('alerts.default_moderation_mode', ['value_string' => $this->moderationMode]);
        $this->persist('alerts.default_vibration_ms', ['value_int' => $this->vibrationMs]);

        Settings::flushCache();
        $this->toastSuccess('Alerts settings saved.');
    }

    private function persist(string $key, array $values): void
    {
        AppSetting::query()->updateOrCreate(['key' => $key], $values + [
            'value_string' => null,
            'value_int' => null,
            'value_bool' => null,
            'value_json' => null,
        ] + $values);
    }

    public function render(): View
    {
        return view('livewire.admin.alerts.alert-settings-page')->layout('layouts.dashboard');
    }
}
