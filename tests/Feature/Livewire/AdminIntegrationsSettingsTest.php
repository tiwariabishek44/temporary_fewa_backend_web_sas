<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Admin\Settings\IntegrationsSettingsForm;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Models\Tenant;
use App\Support\Settings\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class AdminIntegrationsSettingsTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private const BASE = 'https://fewatech.com.np/teams/api/sms';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        // The SMS token secret store lives on the tenant, so the component
        // must run inside an initialized tenant context (tenant() must
        // resolve). CreatesTenant points the tenant DB at the already-migrated
        // test database, so AppSetting writes/reads work directly.
        $this->tenant = $this->createTestTenant('integrations');
        tenancy()->initialize($this->tenant);

        // Tenant DB rows survive between tests in this suite (the tenant
        // connection isn't wrapped by the refresh transaction). Clear the keys
        // and secret we touch so each test starts clean.
        AppSetting::query()->whereIn('key', [
            'auth.otp_channel',
            'features.enable_sms',
            'sms.fewatech.base_url',
            'sms.fewatech.low_balance_threshold',
        ])->delete();

        if ($this->tenant->hasSecret('sms.fewatech.token')) {
            $this->tenant->forgetSecret('sms.fewatech.token');
        }

        AppSetting::query()->updateOrCreate(['key' => 'auth.otp_channel'], ['value_string' => 'email']);
        AppSetting::query()->updateOrCreate(['key' => 'features.enable_sms'], ['value_bool' => true]);
        Settings::flushCache();

        config([
            'sms.fewatech.base_url' => self::BASE,
            'sms.fewatech.token' => null,
            'sms.fewatech.low_balance_threshold' => 100,
            'sms.fewatech.retry_sleep' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    public function test_admin_can_save_sms_settings_to_app_setting_and_secret(): void
    {
        $admin = $this->adminWithPermission('settings.manage');

        Http::fake([
            self::BASE.'/balance' => Http::response([
                'balance_points' => 500,
                'low_balance_threshold' => 100,
            ], 200),
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(IntegrationsSettingsForm::class)
            ->set('smsBaseUrl', self::BASE.'/')
            ->set('smsLowBalanceThreshold', '150')
            ->set('smsTokenInput', 'tsk_live_xyz')
            ->call('saveSmsSettings')
            ->assertDispatched('notify', fn (string $event, array $params) => ($params['type'] ?? null) === 'success')
            ->assertSet('smsTokenInput', '')
            ->assertSet('smsTokenConfigured', true)
            // The balance call works because the token was overlaid into config
            // by the save (applyOverridesToRuntime) — no .env, no config:cache.
            ->call('fetchSmsBalance')
            ->assertSet('smsBalanceSnapshot.balance_points', 500);

        // Base URL + threshold persisted as AppSetting rows (trailing slash trimmed).
        $this->assertSame(self::BASE, AppSetting::where('key', 'sms.fewatech.base_url')->value('value_string'));
        $this->assertSame(150, (int) AppSetting::where('key', 'sms.fewatech.low_balance_threshold')->value('value_int'));

        // Token persisted to the encrypted per-tenant secret store, NOT .env.
        $this->tenant->refresh();
        $this->assertTrue($this->tenant->hasSecret('sms.fewatech.token'));
        $this->assertSame('tsk_live_xyz', $this->tenant->getSecret('sms.fewatech.token'));

        // Config was overlaid in-request so consumers see the token.
        $this->assertSame('tsk_live_xyz', config('sms.fewatech.token'));
    }

    public function test_saving_sms_settings_without_token_keeps_existing_secret(): void
    {
        $admin = $this->adminWithPermission('settings.manage');

        $this->tenant->setSecret('sms.fewatech.token', 'pre-existing');
        $this->tenant->refresh();

        Livewire::actingAs($admin, 'admin')
            ->test(IntegrationsSettingsForm::class)
            ->set('smsBaseUrl', self::BASE)
            ->set('smsLowBalanceThreshold', '100')
            ->set('smsTokenInput', '')
            ->call('saveSmsSettings')
            ->assertDispatched('notify', fn (string $event, array $params) => ($params['type'] ?? null) === 'success')
            ->assertSet('smsTokenConfigured', true);

        $this->tenant->refresh();
        $this->assertSame('pre-existing', $this->tenant->getSecret('sms.fewatech.token'));
    }

    public function test_admin_can_send_test_sms(): void
    {
        $admin = $this->adminWithPermission('settings.manage');

        $this->tenant->setSecret('sms.fewatech.token', 'tsk_live_xyz');
        $this->tenant->refresh();
        config(['sms.fewatech.token' => 'tsk_live_xyz']);

        Http::fake([
            self::BASE.'/send' => Http::response(['data' => ['message_id' => 1, 'status' => 'sent', 'points_charged' => 1]], 200),
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(IntegrationsSettingsForm::class)
            ->set('smsTestNumber', '9812345678')
            ->set('smsTestMessage', 'Hello from the test suite')
            ->call('sendTestSms')
            ->assertDispatched('notify', fn (string $event, array $params) => ($params['type'] ?? null) === 'success');

        Http::assertSent(fn ($request) => $request->url() === self::BASE.'/send'
            && $request['to'] === ['9812345678']);
    }

    public function test_can_switch_otp_channel_to_sms(): void
    {
        $admin = $this->adminWithPermission('settings.manage');

        Livewire::actingAs($admin, 'admin')
            ->test(IntegrationsSettingsForm::class)
            ->set('otpChannel', 'sms')
            ->call('updateOtpChannel')
            ->assertDispatched('notify', fn (string $event, array $params) => ($params['type'] ?? null) === 'success')
            ->assertSet('otpChannel', 'sms');

        $this->assertSame('sms', AppSetting::where('key', 'auth.otp_channel')->value('value_string'));
    }

    public function test_switching_otp_channel_clears_stale_boolean_flags(): void
    {
        $admin = $this->adminWithPermission('settings.manage');

        AppSetting::query()->updateOrCreate(['key' => 'auth.otp_channel'], [
            'value_bool' => false,
        ]);

        Settings::flushCache();

        Livewire::actingAs($admin, 'admin')
            ->test(IntegrationsSettingsForm::class)
            ->set('otpChannel', 'sms')
            ->call('updateOtpChannel')
            ->assertDispatched('notify', fn (string $event, array $params) => ($params['type'] ?? null) === 'success')
            ->assertSet('otpChannel', 'sms');

        $setting = AppSetting::query()->where('key', 'auth.otp_channel')->first();

        $this->assertNotNull($setting);
        $this->assertSame('sms', $setting->value_string);
        // updateOtpChannel() intentionally writes only value_string, clearing
        // any stale value_bool from a prior boolean write of this key.
        $this->assertNull($setting->value_bool);
        $this->assertSame('sms', Settings::otpChannel());
    }

    private function adminWithPermission(string $permission): AdminUser
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $permissionId = Permission::where('name', $permission)->value('id');
        $admin->permissions()->attach($permissionId);

        return $admin;
    }
}
