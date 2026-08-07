<?php

namespace Tests\Feature\Api\V1\Meta;

use App\Models\AppSetting;
use App\Models\ThemeSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicInfoMetaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Settings::flushCache();
        Theme::clear();
        Storage::fake('public');
    }

    public function test_public_infos_returns_configured_payload(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'org.name_en'], ['value_string' => 'Fewa Organization Management System']);
        AppSetting::query()->updateOrCreate(['key' => 'org.name_ne'], ['value_string' => 'काठमाडौँ मदिरा संघ']);
        AppSetting::query()->updateOrCreate(['key' => 'org.address_en'], ['value_string' => 'New Baneshwor, Kathmandu']);
        AppSetting::query()->updateOrCreate(['key' => 'org.address_ne'], ['value_string' => 'नयाँ बानेश्वर, काठमाडौं']);
        AppSetting::query()->updateOrCreate(['key' => 'org.phone_primary'], ['value_string' => '+977-01-1111111']);
        AppSetting::query()->updateOrCreate(['key' => 'org.phone_secondary'], ['value_string' => '+977-01-2222222']);
        AppSetting::query()->updateOrCreate(['key' => 'org.email'], ['value_string' => 'info@fewaoms.com']);
        AppSetting::query()->updateOrCreate(['key' => 'org.social.facebook'], ['value_string' => 'https://facebook.com/fewaoms']);
        AppSetting::query()->updateOrCreate(['key' => 'org.social.youtube'], ['value_string' => 'https://youtube.com/fewaoms']);
        AppSetting::query()->updateOrCreate(['key' => 'org.established_year'], ['value_int' => 1995]);
        AppSetting::query()->updateOrCreate(['key' => 'org.signature.chief_secretary_path'], ['value_string' => 'signatures/chief.png']);
        AppSetting::query()->updateOrCreate(['key' => 'org.signature.president_path'], ['value_string' => 'signatures/president.png']);
        AppSetting::query()->updateOrCreate(['key' => 'features.enable_push'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'features.enable_sms'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'features.dashboard.show_notices'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'features.dashboard.show_news'], ['value_bool' => false]);
        AppSetting::query()->updateOrCreate(['key' => 'features.dashboard.show_prices'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'features.dashboard.show_media'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'features.dashboard.show_downloads'], ['value_bool' => false]);
        AppSetting::query()->updateOrCreate(['key' => 'features.dashboard.show_notifications'], ['value_bool' => true]);

        ThemeSetting::query()->updateOrCreate(['key' => 'theme.logo.primary_path'], ['value_string' => 'https://cdn.test/logo.png']);
        ThemeSetting::query()->updateOrCreate(['key' => 'theme.logo.favicon_path'], ['value_string' => 'https://cdn.test/favicon.png']);

        Settings::flushCache();
        Theme::clear();

        $this->getJson('/api/v1/meta/public-infos?lang=ne')
            ->assertOk()
            ->assertJsonPath('data.organization.name', 'काठमाडौँ मदिरा संघ')
            ->assertJsonPath('data.organization.name_en', 'Fewa Organization Management System')
            ->assertJsonPath('data.organization.address', 'नयाँ बानेश्वर, काठमाडौं')
            ->assertJsonPath('data.organization.established_year', 1995)
            ->assertJsonPath('data.organization.signatures.chief_secretary', Storage::disk('public')->url('signatures/chief.png'))
            ->assertJsonPath('data.organization.signatures.president', Storage::disk('public')->url('signatures/president.png'))
            ->assertJsonPath('data.contact.phone_primary', '+977-01-1111111')
            ->assertJsonPath('data.contact.social_links.facebook', 'https://facebook.com/fewaoms')
            ->assertJsonMissingPath('data.contact.social_links.instagram')
            ->assertJsonMissingPath('data.branding.colors')
            ->assertJsonPath('data.branding.logos.primary', 'https://cdn.test/logo.png')
            ->assertJsonPath('data.features.enable_sms', true)
            ->assertJsonPath('data.features.dashboard.show_news', false)
            ->assertJsonPath('data.features.dashboard.show_downloads', false)
            ->assertJsonPath('data.localization.default_locale', Settings::defaultLocaleApp())
            ->assertJsonPath('meta.locale', 'ne');
    }

    public function test_public_infos_falls_back_to_defaults_when_not_configured(): void
    {
        ThemeSetting::query()->whereIn('key', [
            'theme.logo.primary_path',
            'theme.logo.favicon_path',
        ])->delete();

        AppSetting::query()->whereIn('key', [
            'org.signature.chief_secretary_path',
            'org.signature.president_path',
        ])->delete();

        Settings::flushCache();
        Theme::clear();

        $this->getJson('/api/v1/meta/public-infos')
            ->assertOk()
            ->assertJsonPath('data.branding.logos.primary', asset('icons/logo.png'))
            ->assertJsonPath('data.branding.logos.favicon', asset('icons/favicon.png'))
            ->assertJsonPath('data.organization.signatures.chief_secretary', null)
            ->assertJsonPath('data.organization.signatures.president', null)
            ->assertJsonPath('meta.locale', Settings::defaultLocaleApp());
    }
}
