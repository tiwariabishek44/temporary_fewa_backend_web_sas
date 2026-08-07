<?php

namespace App\Livewire\Admin\Loans\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Per-tenant settings page: at what hour (in which timezone) should the daily
 * loan reminder send fire?
 *
 * Stored as two AppSetting rows:
 *  - loans.notification_hour    (int, 0-23, default 11)
 *  - loans.notification_timezone (string, default Asia/Kathmandu)
 *
 * The cron runs hourly and short-circuits unless the current hour in the
 * configured timezone matches notification_hour — that lets each tenant pick
 * their own send time without a per-tenant scheduler entry.
 */
class NotificationTimingSettings extends Component
{
    use InteractsWithToasts;

    public const DEFAULT_HOUR = 11;

    public const DEFAULT_TIMEZONE = 'Asia/Kathmandu';

    public int $notificationHour = self::DEFAULT_HOUR;

    public string $notificationTimezone = self::DEFAULT_TIMEZONE;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'loans.settings.manage'), 403);

        $this->notificationHour = (int) Settings::get('loans.notification_hour', self::DEFAULT_HOUR);
        $this->notificationTimezone = (string) Settings::get('loans.notification_timezone', self::DEFAULT_TIMEZONE);
    }

    public function save(): void
    {
        $this->validate([
            'notificationHour' => ['required', 'integer', 'min:0', 'max:23'],
            'notificationTimezone' => ['required', 'string', 'max:64', 'timezone'],
        ]);

        AppSetting::updateValue('loans.notification_hour', ['value_int' => $this->notificationHour]);
        AppSetting::updateValue('loans.notification_timezone', ['value_string' => $this->notificationTimezone]);

        Settings::flushCache();
        $this->toastSuccess(__('loans.settings.timing.saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.loans.settings.notification-timing-settings', [
            'timezones' => $this->timezoneOptions(),
            'hours' => range(0, 23),
        ])->layout('layouts.dashboard', [
            'title' => __('loans.settings.timing.page_title'),
        ]);
    }

    /**
     * Common timezones first, then the rest. Keep the list pragmatic.
     */
    private function timezoneOptions(): array
    {
        $common = [
            'Asia/Kathmandu', 'Asia/Kolkata', 'Asia/Dhaka', 'Asia/Karachi',
            'Asia/Dubai', 'Asia/Singapore', 'Asia/Bangkok', 'UTC',
        ];

        $rest = array_diff(\DateTimeZone::listIdentifiers(), $common);

        return array_values(array_unique(array_merge($common, $rest)));
    }
}
