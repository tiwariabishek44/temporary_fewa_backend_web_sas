<?php

namespace Tests\Feature\Api;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Database\Seeders\AppSettingsSeeder;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MetaConfigApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_meta_config_endpoint_returns_settings(): void
    {
        $this->seed(AppSettingsSeeder::class);

        Storage::fake('public');

        AppSetting::updateValue('org.signature.chief_secretary_path', ['value_string' => 'signatures/chief.png']);
        AppSetting::updateValue('org.signature.president_path', ['value_string' => 'signatures/president.png']);

        Settings::flushCache();

        $response = $this->getJson('/api/v1/meta/config');

        $response->assertOk()
            ->assertJsonPath('data.org.name', 'Fewa Organization Management System')
            ->assertJsonPath('data.org.signatures.chief_secretary', Storage::disk('public')->url('signatures/chief.png'))
            ->assertJsonPath('data.org.signatures.president', Storage::disk('public')->url('signatures/president.png'));
    }

    public function test_meta_config_exposes_auth_block_with_default_login_mode(): void
    {
        $this->seed(AppSettingsSeeder::class);

        $response = $this->getJson('/api/v1/meta/config');

        $response->assertOk()
            ->assertJsonPath('data.auth.login_mode', 'phone_password')
            ->assertJsonPath('data.auth.registration_requires_phone', true)
            ->assertJsonPath('data.auth.otp_channel', 'email');
    }

    public function test_meta_config_reflects_configured_login_mode(): void
    {
        $this->seed(AppSettingsSeeder::class);

        AppSetting::updateValue('auth.login_mode', ['value_string' => 'phone_otp']);
        Settings::flushCache();

        $response = $this->getJson('/api/v1/meta/config');

        $response->assertOk()
            ->assertJsonPath('data.auth.login_mode', 'phone_otp');
    }
}
