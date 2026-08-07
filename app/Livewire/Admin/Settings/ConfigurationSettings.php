<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ConfigurationSettings extends Component
{
    use InteractsWithToasts;

    public string $defaultLocaleWeb;

    public string $defaultLocaleApp;

    public bool $removalRequestsEnabled = true;

    public bool $removalAccountEnabled = true;

    public bool $removalDataEnabled = true;

    public ?string $removalNotifyEmail = null;

    public string $authLoginMode = 'phone_password';

    /**
     * Public-home guest CTA box. DEFAULT OFF fleet-wide — only tenants whose
     * admin flips this on (or Rolpali, seeded on) show the "join us" box to
     * anonymous visitors. Key lives on GuestCtaDefault so the view, the seed
     * migration and this toggle all agree on it.
     */
    public bool $homeGuestCtaEnabled = false;

    public function mount(): void
    {
        $this->defaultLocaleWeb = Settings::defaultLocaleWeb();
        $this->defaultLocaleApp = Settings::defaultLocaleApp();

        $this->removalRequestsEnabled = (bool) Settings::get('removal.requests_enabled', true);
        $this->removalAccountEnabled = (bool) Settings::get('removal.account_enabled', true);
        $this->removalDataEnabled = (bool) Settings::get('removal.data_enabled', true);
        $this->removalNotifyEmail = Settings::get('removal.notify_email');

        $this->authLoginMode = Settings::get('auth.login_mode', 'phone_password');

        $this->homeGuestCtaEnabled = (bool) Settings::get(\App\Support\Home\GuestCtaDefault::SETTING_KEY, false);
    }

    /**
     * Whether SMS-delivered OTP is actually configured. phone_otp login is only
     * usable when SMS is enabled AND the OTP channel is SMS AND a provider token
     * exists — otherwise the app would show a phone-OTP screen the backend can't
     * fulfil. Used to warn (not hard-block) the admin.
     */
    public function getPhoneOtpReadyProperty(): bool
    {
        return (bool) Settings::getBool('features.enable_sms', false)
            && Settings::otpChannel() === 'sms'
            && filled(config('sms.fewatech.token'));
    }

    public function save(): void
    {
        $supportedLocales = Settings::supportedLocales();

        $this->validate([
            'defaultLocaleWeb' => ['required', 'string', 'in:'.implode(',', $supportedLocales)],
            'defaultLocaleApp' => ['required', 'string', 'in:'.implode(',', $supportedLocales)],
            'removalNotifyEmail' => ['nullable', 'string', 'email', 'max:160'],
            'authLoginMode' => ['required', 'string', 'in:email_password,phone_password,phone_otp'],
        ]);

        // Soft guard: phone_otp needs SMS OTP configured (features.enable_sms +
        // otp_channel=sms + Fewatech Teams SMS token). Block the save with a friendly, inline
        // validation error so the admin fixes Integrations first rather than
        // stranding the app on an undeliverable OTP screen.
        if ($this->authLoginMode === 'phone_otp' && ! $this->phoneOtpReady) {
            $this->addError('authLoginMode', __('settings.configuration.validation.phone_otp_requires_sms'));

            return;
        }

        $this->persist('i18n.default_locale_web', ['value_string' => $this->defaultLocaleWeb]);
        $this->persist('i18n.default_locale_app', ['value_string' => $this->defaultLocaleApp]);
        $this->persist('i18n.default_locale', ['value_string' => $this->defaultLocaleWeb]);
        $this->persist('auth.login_mode', ['value_string' => $this->authLoginMode]);

        $this->persist('removal.requests_enabled', ['value_bool' => $this->removalRequestsEnabled]);
        $this->persist('removal.account_enabled', ['value_bool' => $this->removalAccountEnabled]);
        $this->persist('removal.data_enabled', ['value_bool' => $this->removalDataEnabled]);
        $this->persist('removal.notify_email', [
            'value_string' => filled($this->removalNotifyEmail) ? $this->removalNotifyEmail : null,
        ]);

        $this->persist(\App\Support\Home\GuestCtaDefault::SETTING_KEY, ['value_bool' => $this->homeGuestCtaEnabled]);

        Settings::flushCache();

        $this->toastSuccess(__('settings.configuration.saved'));
    }

    private function persist(string $key, array $values): void
    {
        AppSetting::updateValue($key, $values, auth('admin')->id());
    }

    public function render(): View
    {
        return view('livewire.admin.settings.configuration-settings');
    }
}
