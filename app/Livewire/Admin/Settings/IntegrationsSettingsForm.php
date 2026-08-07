<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Models\Tenant;
use App\Providers\SmsConfigOverrideProvider;
use App\Services\Messaging\SmsWalletService;
use App\Support\Phone\Exceptions\InvalidPhoneNumberException;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\Settings;
use App\Support\Sms\Contracts\SmsClient;
use App\Support\Sms\Data\SmsBalance;
use App\Support\Sms\Exceptions\SmsClientException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Admin-facing Integrations settings (OTP channel + Fewatech Teams SMS).
 *
 * The SMS base URL + low-balance threshold persist into AppSetting (per-tenant
 * rows) and the bearer token into the per-tenant secret store.
 * {@see SmsConfigOverrideProvider} reads both at tenancy
 * bootstrap to override the env-supplied `sms.fewatech.*` defaults, so saved
 * credentials survive `config:cache` in production.
 *
 * Email configuration is intentionally NOT handled here — it lives in the
 * dedicated {@see MailSettingsForm} (Mail tab).
 */
class IntegrationsSettingsForm extends Component
{
    use InteractsWithToasts;

    public string $otpChannel;

    public bool $allowPhoneLogin = true;

    public bool $smsFeatureEnabled;

    public string $smsBaseUrl;

    public string $smsLowBalanceThreshold = '';

    public string $smsTokenInput = '';

    public bool $smsTokenConfigured = false;

    public ?string $smsTokenDisplay = null;

    public ?array $smsBalanceSnapshot = null;

    public string $smsTestNumber = '';

    public string $smsTestMessage = '';

    public function mount(): void
    {
        $this->hydrateState(resetTestDefaults: true);
    }

    public function updateOtpChannel(): void
    {
        $validated = $this->validate([
            'otpChannel' => ['required', Rule::in(['email', 'sms'])],
        ]);

        if ($validated['otpChannel'] === 'sms' && ! $this->smsFeatureEnabled) {
            $this->addError('otpChannel', __('settings.integrations.errors.sms_disabled'));

            return;
        }

        AppSetting::updateValue(
            'auth.otp_channel',
            ['value_string' => $validated['otpChannel']]
        );

        Settings::flushCache();

        $this->hydrateState();

        $this->toastSuccess(__('settings.integrations.messages.otp_channel_saved'));
    }

    public function updatePhoneLogin(): void
    {
        AppSetting::updateValue(
            'auth.allow_phone_login',
            ['value_bool' => $this->allowPhoneLogin]
        );

        Settings::flushCache();

        $this->hydrateState();

        $this->toastSuccess(__('settings.integrations.messages.phone_login_saved'));
    }

    public function saveSmsSettings(): void
    {
        $validated = $this->validate([
            'smsBaseUrl' => ['required', 'url'],
            'smsLowBalanceThreshold' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'smsTokenInput' => ['nullable', 'string', 'max:255'],
        ]);

        $adminId = auth('admin')->id();

        AppSetting::updateValue('sms.fewatech.base_url', ['value_string' => rtrim($validated['smsBaseUrl'], '/')], $adminId);

        if (filled($validated['smsLowBalanceThreshold'] ?? null)) {
            AppSetting::updateValue('sms.fewatech.low_balance_threshold', ['value_int' => (int) $validated['smsLowBalanceThreshold']], $adminId);
        }

        if (filled($validated['smsTokenInput'] ?? null)) {
            $this->currentTenant()?->setSecret('sms.fewatech.token', $validated['smsTokenInput']);
            // Never echo the token back to the form.
            $this->smsTokenInput = '';
        }

        Settings::flushCache();
        app(SmsWalletService::class)->forget();
        $this->applyOverridesToRuntime();
        $this->smsBalanceSnapshot = null;
        $this->hydrateState();

        $this->toastSuccess(__('settings.integrations.messages.sms_saved'));
    }

    public function fetchSmsBalance(): void
    {
        try {
            $balance = app(SmsWalletService::class)->balance(fresh: true);

            if ($balance === null) {
                $this->addError('smsBalance', __('settings.integrations.errors.sms_failed', ['message' => __('settings.integrations.balance.unavailable')]));

                return;
            }

            $this->smsBalanceSnapshot = $balance->toArray();

            $this->toastSuccess(__('settings.integrations.messages.sms_balance_refreshed'));
        } catch (SmsClientException $exception) {
            $this->addError('smsBalance', __('settings.integrations.errors.sms_failed', ['message' => $exception->getMessage()]));
        }
    }

    public function sendTestSms(): void
    {
        $validated = $this->validate([
            'smsTestNumber' => ['required', 'regex:/^\d{10}$/'],
            'smsTestMessage' => ['required', 'string', 'max:160'],
        ], [
            'smsTestNumber.regex' => __('settings.integrations.errors.sms_invalid_phone'),
        ]);

        try {
            $recipient = PhoneNumber::assertTenDigits($validated['smsTestNumber']);
        } catch (InvalidPhoneNumberException) {
            $this->addError('smsTestNumber', __('settings.integrations.errors.sms_invalid_phone'));

            return;
        }

        try {
            app(SmsClient::class)->send([$recipient], $validated['smsTestMessage']);
        } catch (SmsClientException $exception) {
            $this->addError('smsTestNumber', __('settings.integrations.errors.sms_failed', ['message' => $exception->getMessage()]));

            return;
        }

        $this->toastSuccess(__('settings.integrations.messages.sms_test_sent'));
    }

    public function render(): View
    {
        return view('livewire.admin.settings.integrations-settings-form')->layout('layouts.dashboard', [
            'title' => __('settings.integrations.title'),
        ]);
    }

    private function hydrateState(bool $resetTestDefaults = false): void
    {
        $this->otpChannel = Settings::otpChannel();
        $this->allowPhoneLogin = (bool) Settings::getBool('auth.allow_phone_login', true);
        $this->smsFeatureEnabled = (bool) Settings::getBool('features.enable_sms', false);

        $this->smsBaseUrl = rtrim((string) Settings::get('sms.fewatech.base_url', config('sms.fewatech.base_url', 'https://fewatech.com.np/teams/api/sms')), '/');
        $this->smsLowBalanceThreshold = (string) Settings::get('sms.fewatech.low_balance_threshold', config('sms.fewatech.low_balance_threshold', 100));

        // The actual token lives in the per-tenant secret store; fall back to
        // the env/config value for fresh installs that never used the UI.
        $token = $this->currentTenant()?->getSecret('sms.fewatech.token') ?? config('sms.fewatech.token');
        $this->smsTokenConfigured = filled($token);
        $this->smsTokenDisplay = $this->maskToken($token);

        if ($resetTestDefaults || $this->smsTestMessage === '') {
            $this->smsTestMessage = __('otp.test_sms_default', ['app' => config('app.name')]);
        }
    }

    private function applyOverridesToRuntime(): void
    {
        // Mirror SmsConfigOverrideProvider so the very next SmsClient built
        // inside this request picks up the freshly-saved values without waiting
        // for a process restart.
        config([
            'sms.fewatech.base_url' => $this->smsBaseUrl,
        ]);

        if (filled($this->smsLowBalanceThreshold)) {
            config(['sms.fewatech.low_balance_threshold' => (int) $this->smsLowBalanceThreshold]);
        }

        $token = $this->currentTenant()?->getSecret('sms.fewatech.token');
        if (filled($token)) {
            config(['sms.fewatech.token' => $token]);
        }
    }

    /**
     * Convenience for the Blade view: hydrate a snapshot into a DTO.
     */
    public function getSmsBalanceProperty(): ?SmsBalance
    {
        return $this->smsBalanceSnapshot ? SmsBalance::fromArray($this->smsBalanceSnapshot) : null;
    }

    private function maskToken(?string $token): ?string
    {
        if (! filled($token)) {
            return null;
        }

        $length = strlen($token);

        if ($length <= 4) {
            return str_repeat('•', $length);
        }

        $prefix = substr($token, 0, 2);
        $suffix = substr($token, -2);
        $masked = str_repeat('•', max($length - 4, 4));

        return $prefix.$masked.$suffix;
    }

    private function currentTenant(): ?Tenant
    {
        if (! function_exists('tenant')) {
            return null;
        }

        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant : null;
    }
}
