<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\ConfigurationSettings;
use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regression coverage for the "App Login Mode" soft guard in
 * App\Livewire\Admin\Settings\ConfigurationSettings.
 *
 * Selecting the phone_otp login mode is only allowed when SMS-delivered OTP is
 * actually configured — features.enable_sms=true AND auth.otp_channel='sms' AND
 * a provider token exists. The readiness check lives in
 * getPhoneOtpReadyProperty(); save() blocks the persist with an inline
 * validation error on `authLoginMode` when it is not ready.
 *
 * The bug this file guards against: the token condition used to read the DEAD
 * key config('services.aakash_sms.token') (leftover from the retired "Aakash
 * SMS" provider). config/services.php has no aakash_sms entry, so it resolved to
 * null for EVERY tenant → phoneOtpReady was permanently false → no tenant could
 * ever pick phone_otp, even with SMS fully working. The fix repoints the guard
 * to config('sms.fewatech.token') — exactly the key App\Services\Auth\OtpService
 * reads at send time (populated per-tenant by SmsConfigOverrideProvider).
 */
class ConfigurationSettingsLoginModeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Hermetic start: drop the three keys the guard + persist touch so each
        // case controls the full readiness picture, then flush the settings cache.
        AppSetting::query()
            ->whereIn('key', ['auth.login_mode', 'features.enable_sms', 'auth.otp_channel'])
            ->delete();
        Settings::flushCache();

        // Ensure the provider token starts UNSET so a token from one case cannot
        // leak into the next (config is process-global, not DB-transactional).
        config(['sms.fewatech.token' => null]);
    }

    /**
     * (a) SMS fully configured → phone_otp is accepted and persisted.
     *
     * TRUE REGRESSION TEST: we set ONLY sms.fewatech.token and deliberately do
     * NOT touch services.aakash_sms.token. Against the OLD code (which read the
     * dead aakash key) phoneOtpReady would be false → save() would addError and
     * NOT persist, so this test would go RED. Against the FIXED code (which reads
     * sms.fewatech.token) it passes and persists. That gap is what makes this a
     * genuine regression test rather than a self-confirming one.
     */
    public function test_phone_otp_persists_when_sms_fully_configured(): void
    {
        AppSetting::updateValue('features.enable_sms', ['value_bool' => true]);
        AppSetting::updateValue('auth.otp_channel', ['value_string' => 'sms']);
        Settings::flushCache();
        config(['sms.fewatech.token' => 'tsk_test_dummy']);

        Livewire::test(ConfigurationSettings::class)
            ->set('authLoginMode', 'phone_otp')
            ->call('save')
            ->assertHasNoErrors();

        Settings::flushCache();
        $this->assertSame('phone_otp', Settings::get('auth.login_mode'));
    }

    /**
     * (b) Token missing → phone_otp is blocked even with SMS enabled + channel=sms.
     */
    public function test_phone_otp_blocked_when_token_missing(): void
    {
        AppSetting::updateValue('features.enable_sms', ['value_bool' => true]);
        AppSetting::updateValue('auth.otp_channel', ['value_string' => 'sms']);
        Settings::flushCache();
        config(['sms.fewatech.token' => null]);

        Livewire::test(ConfigurationSettings::class)
            ->set('authLoginMode', 'phone_otp')
            ->call('save')
            ->assertHasErrors('authLoginMode');

        Settings::flushCache();
        $this->assertNotSame('phone_otp', Settings::get('auth.login_mode'));
    }

    /**
     * (c) OTP channel is not SMS → phone_otp is blocked (the app would strand on
     * an SMS-OTP screen the backend delivers over email).
     */
    public function test_phone_otp_blocked_when_channel_not_sms(): void
    {
        AppSetting::updateValue('features.enable_sms', ['value_bool' => true]);
        AppSetting::updateValue('auth.otp_channel', ['value_string' => 'email']);
        Settings::flushCache();
        config(['sms.fewatech.token' => 'tsk_test_dummy']);

        Livewire::test(ConfigurationSettings::class)
            ->set('authLoginMode', 'phone_otp')
            ->call('save')
            ->assertHasErrors('authLoginMode');

        Settings::flushCache();
        $this->assertNotSame('phone_otp', Settings::get('auth.login_mode'));
    }

    /**
     * (d) SMS feature disabled → phone_otp is blocked even with channel=sms + token.
     */
    public function test_phone_otp_blocked_when_sms_disabled(): void
    {
        AppSetting::updateValue('features.enable_sms', ['value_bool' => false]);
        AppSetting::updateValue('auth.otp_channel', ['value_string' => 'sms']);
        Settings::flushCache();
        config(['sms.fewatech.token' => 'tsk_test_dummy']);

        Livewire::test(ConfigurationSettings::class)
            ->set('authLoginMode', 'phone_otp')
            ->call('save')
            ->assertHasErrors('authLoginMode');

        Settings::flushCache();
        $this->assertNotSame('phone_otp', Settings::get('auth.login_mode'));
    }

    /**
     * Positive control: the password-based login modes are NEVER gated by SMS
     * readiness. With no SMS configured at all they save cleanly and persist.
     */
    public function test_password_login_modes_are_not_gated_by_sms(): void
    {
        // No enable_sms, no otp_channel, no token — set in setUp() teardown state.
        Livewire::test(ConfigurationSettings::class)
            ->set('authLoginMode', 'phone_password')
            ->call('save')
            ->assertHasNoErrors();

        Settings::flushCache();
        $this->assertSame('phone_password', Settings::get('auth.login_mode'));

        Livewire::test(ConfigurationSettings::class)
            ->set('authLoginMode', 'email_password')
            ->call('save')
            ->assertHasNoErrors();

        Settings::flushCache();
        $this->assertSame('email_password', Settings::get('auth.login_mode'));
    }
}
