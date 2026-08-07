<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Models\ThemeSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Settings::flushCache();
        Theme::clear();
    }

    public function test_navigation_renders_configured_contacts_and_social_links(): void
    {
        $this->seedSettings();

        $this->get('/')
            ->assertOk()
            ->assertSee('+977-01-1111111', false)
            ->assertSee('+977-01-2222222', false)
            ->assertSee('info@fewaoms.com', false)
            ->assertSee('https://facebook.com/fewaoms', false)
            ->assertSee(__('nav.public.cta_join'), false)
            ->assertSee('data-nav-language-toggle', false)
            ->assertDontSee('Coming soon', false)
            ->assertSee('style="background-color: #0F172A"', false)
            ->assertDontSee('Asha Sharma', false)
            ->assertDontSee('Everest Store', false);
    }

    private function seedSettings(): void
    {
        $settings = [
            'org.phone_primary' => ['value_string' => '+977-01-1111111'],
            'org.phone_secondary' => ['value_string' => '+977-01-2222222'],
            'org.phone' => ['value_string' => '+977-01-1111111'],
            'org.email' => ['value_string' => 'info@fewaoms.com'],
            'org.social.facebook' => ['value_string' => 'https://facebook.com/fewaoms'],
            'org.social.instagram' => ['value_string' => 'https://instagram.com/fewaoms'],
            'org.social.youtube' => ['value_string' => 'https://youtube.com/@fewaoms'],
            'org.social.x' => ['value_string' => 'https://x.com/fewaoms'],
            'org.social.tiktok' => ['value_string' => 'https://tiktok.com/@fewaoms'],
            'org.name_en' => ['value_string' => 'Fewa Organization Management System'],
        ];

        foreach ($settings as $key => $values) {
            AppSetting::query()->updateOrCreate(['key' => $key], $values);
        }

        $theme = [
            'theme.brand.primary' => ['value_string' => '#1D4ED8'],
            'theme.brand.secondary' => ['value_string' => '#9333EA'],
            'theme.brand.accent' => ['value_string' => '#F97316'],
            'theme.public.topbar_background' => ['value_string' => '#F3FBFF'],
            'theme.public.footer_background' => ['value_string' => '#0F172A'],
            'icon.style' => ['value_string' => 'outline'],
            'theme.store_location_enabled' => ['value_bool' => false],
        ];

        foreach ($theme as $key => $values) {
            ThemeSetting::query()->updateOrCreate(['key' => $key], $values);
        }

        Settings::flushCache();
        Theme::clear();
    }
}
