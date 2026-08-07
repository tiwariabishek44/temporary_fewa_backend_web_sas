<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\ConfigurationSettings;
use App\Models\AppSetting;
use App\Support\Home\GuestCtaDefault;
use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The admin toggle for the public-home guest CTA persists through the standard
 * AppSetting::updateValue + Settings::flushCache flow, and defaults OFF.
 */
class ConfigurationSettingsHomeCtaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AppSetting::query()->where('key', GuestCtaDefault::SETTING_KEY)->delete();
        Settings::flushCache();
    }

    public function test_toggle_defaults_off(): void
    {
        Livewire::test(ConfigurationSettings::class)
            ->assertSet('homeGuestCtaEnabled', false);

        $this->assertFalse((bool) Settings::get(GuestCtaDefault::SETTING_KEY, false));
    }

    public function test_toggle_persists_on_then_off(): void
    {
        Livewire::test(ConfigurationSettings::class)
            ->set('homeGuestCtaEnabled', true)
            ->call('save');

        Settings::flushCache();
        $this->assertTrue((bool) Settings::get(GuestCtaDefault::SETTING_KEY, false));

        Livewire::test(ConfigurationSettings::class)
            ->assertSet('homeGuestCtaEnabled', true)
            ->set('homeGuestCtaEnabled', false)
            ->call('save');

        Settings::flushCache();
        $this->assertFalse((bool) Settings::get(GuestCtaDefault::SETTING_KEY, false));
    }
}
