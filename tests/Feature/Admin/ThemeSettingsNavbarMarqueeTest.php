<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Settings\ThemeSettingsForm;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\ThemeSetting;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track B2 — ThemeSettingsForm: navbar variant + marquee settings section.
 *
 * Verifies:
 *   1. The form mounts with the stored navbar_variant (default classic).
 *   2. Saving persists theme.navbar_variant.
 *   3. The form mounts with marquee.enabled, background_hex, text_hex.
 *   4. Saving persists all three marquee settings.
 *   5. Validation rejects invalid navbar_variant values.
 *   6. The rendered view contains the "Navigation & Marquee" section.
 */
class ThemeSettingsNavbarMarqueeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Theme::clear();

        $this->actingAsAdmin();
    }

    // -----------------------------------------------------------------------
    // Mount defaults
    // -----------------------------------------------------------------------

    public function test_mounts_with_default_navbar_variant_classic(): void
    {
        ThemeSetting::query()->where('key', 'theme.navbar_variant')->delete();
        Theme::clear();

        Livewire::test(ThemeSettingsForm::class)
            ->assertSet('navbarVariant', 'classic');
    }

    public function test_mounts_with_stored_navbar_variant(): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.navbar_variant'],
            ['value_string' => 'compact', 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();

        Livewire::test(ThemeSettingsForm::class)
            ->assertSet('navbarVariant', 'compact');
    }

    public function test_mounts_with_marquee_defaults_when_absent(): void
    {
        ThemeSetting::query()->whereIn('key', [
            'theme.marquee.enabled',
            'theme.marquee.background_hex',
            'theme.marquee.text_hex',
        ])->delete();
        Theme::clear();

        Livewire::test(ThemeSettingsForm::class)
            ->assertSet('marqueeEnabled', false)
            ->assertSet('marqueeBackgroundHex', '#C8102E')
            ->assertSet('marqueeTextHex', '#FFFFFF');
    }

    public function test_mounts_with_stored_marquee_settings(): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.enabled'],
            ['value_bool' => true, 'value_string' => null, 'value_json' => null, 'value_int' => null]
        );
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.background_hex'],
            ['value_string' => '#003366', 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.text_hex'],
            ['value_string' => '#FFCC00', 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();

        Livewire::test(ThemeSettingsForm::class)
            ->assertSet('marqueeEnabled', true)
            ->assertSet('marqueeBackgroundHex', '#003366')
            ->assertSet('marqueeTextHex', '#FFCC00');
    }

    // -----------------------------------------------------------------------
    // Save — navbar variant is DISPLAY-ONLY here
    // -----------------------------------------------------------------------

    /**
     * navbarVariant is mounted for display but is deliberately NOT saved by this
     * form: variant selection moved to the superadmin panel
     * (TenantDetail::selectMenuVariant — see ThemeSettingsForm:35-37). The two
     * old tests here (test_save_persists_navbar_variant /
     * ..._compact_navbar_variant) plus test_invalid_navbar_variant_fails_validation
     * asserted the removed tenant-side write and validation; they were replaced by
     * Tests\Feature\Superadmin\TenantDetailMenuVariantTest against the new write
     * path. This test pins the intentional removal so a tenant-side write cannot
     * quietly come back.
     */
    public function test_save_does_not_persist_navbar_variant(): void
    {
        ThemeSetting::query()->where('key', 'theme.navbar_variant')->delete();
        Theme::clear();

        Livewire::test(ThemeSettingsForm::class)
            ->set('navbarVariant', 'centered')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull(
            ThemeSetting::query()->where('key', 'theme.navbar_variant')->first(),
            'ThemeSettingsForm is display-only for navbar variant; the write lives in the superadmin panel',
        );
    }

    // -----------------------------------------------------------------------
    // Save — marquee settings
    // -----------------------------------------------------------------------

    public function test_save_persists_marquee_enabled(): void
    {
        Livewire::test(ThemeSettingsForm::class)
            ->set('marqueeEnabled', true)
            ->call('save');

        $setting = ThemeSetting::query()->where('key', 'theme.marquee.enabled')->first();
        $this->assertNotNull($setting);
        $this->assertTrue((bool) $setting->value_bool);
    }

    public function test_save_persists_marquee_background_hex(): void
    {
        Livewire::test(ThemeSettingsForm::class)
            ->set('marqueeBackgroundHex', '#112233')
            ->call('save');

        $setting = ThemeSetting::query()->where('key', 'theme.marquee.background_hex')->first();
        $this->assertNotNull($setting);
        $this->assertEquals('#112233', $setting->value_string);
    }

    public function test_save_persists_marquee_text_hex(): void
    {
        Livewire::test(ThemeSettingsForm::class)
            ->set('marqueeTextHex', '#AABBCC')
            ->call('save');

        $setting = ThemeSetting::query()->where('key', 'theme.marquee.text_hex')->first();
        $this->assertNotNull($setting);
        $this->assertEquals('#AABBCC', $setting->value_string);
    }

    // -----------------------------------------------------------------------
    // Validation
    // -----------------------------------------------------------------------

    public function test_invalid_marquee_hex_fails_validation(): void
    {
        Livewire::test(ThemeSettingsForm::class)
            ->set('marqueeBackgroundHex', 'not-a-hex')
            ->call('save')
            ->assertHasErrors(['marqueeBackgroundHex']);
    }

    // -----------------------------------------------------------------------
    // View rendering
    // -----------------------------------------------------------------------

    public function test_view_renders_navigation_and_marquee_section(): void
    {
        $html = Livewire::test(ThemeSettingsForm::class)
            ->set('marqueeEnabled', true)
            ->html();

        // The old assertion — "the lowercased html contains 'classic'" — was
        // near-vacuous: 'classic' occurs in unrelated markup, so it would have
        // stayed green with the whole Navigation & Marquee section deleted. Pin
        // the actual controls this section owns instead.
        $this->assertStringContainsString('wire:model.live="marqueeEnabled"', $html);
        $this->assertStringContainsString('wire:model.lazy="marqueeBackgroundHex"', $html);
        $this->assertStringContainsString('wire:model.lazy="marqueeTextHex"', $html);
        // The variant is rendered read-only: no input is bound to navbarVariant
        // (the write lives in the superadmin panel).
        $this->assertDoesNotMatchRegularExpression('/wire:model[^=]*="navbarVariant"/', $html);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function actingAsAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'settings.theme.manage'],
            [
                'display_name' => 'Manage Theme Settings',
                'group' => 'settings',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
