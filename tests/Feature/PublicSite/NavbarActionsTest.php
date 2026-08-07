<?php

namespace Tests\Feature\PublicSite;

use App\Models\ThemeSetting;
use App\Support\Theme\Theme;
use App\View\Components\Public\NavbarActions;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Public navbar right-side slot — NavbarActions mode resolution.
 *
 * Like NavbarVariantTest, this writes theme.* ThemeSetting rows to the default
 * connection (no $tenant->run() provisioning needed) and asserts that the
 * NavbarActions component resolves the correct slot mode and labels from those
 * stored values. Covers the three slot states and the hours-win precedence.
 */
class NavbarActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Theme::clear();
        ThemeSetting::query()->whereIn('key', [
            'theme.cta_buttons.hidden',
            'theme.business_hours.enabled',
            'theme.business_hours.open',
            'theme.business_hours.close',
            'theme.business_hours.days',
        ])->delete();
        Theme::clear();
        app()->setLocale('en');
    }

    private function setBool(string $key, bool $value): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value_bool' => $value, 'value_string' => null, 'value_json' => null, 'value_int' => null],
        );
        Theme::clear();
    }

    private function setString(string $key, string $value): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value_string' => $value, 'value_bool' => null, 'value_json' => null, 'value_int' => null],
        );
        Theme::clear();
    }

    // -----------------------------------------------------------------------
    // Default — nothing stored
    // -----------------------------------------------------------------------

    public function test_default_mode_is_cta_when_nothing_configured(): void
    {
        $component = new NavbarActions('classic');

        $this->assertSame('cta', $component->mode);
    }

    public function test_hiding_cta_with_no_hours_yields_none(): void
    {
        $this->setBool('theme.cta_buttons.hidden', true);

        $component = new NavbarActions('classic');

        $this->assertSame('none', $component->mode);
    }

    // -----------------------------------------------------------------------
    // Hours mode
    // -----------------------------------------------------------------------

    public function test_business_hours_enabled_with_data_yields_hours_mode_with_labels(): void
    {
        $this->setBool('theme.business_hours.enabled', true);
        $this->setString('theme.business_hours.open', '09:00');
        $this->setString('theme.business_hours.close', '17:00');
        $this->setString('theme.business_hours.days', 'sun,mon,tue,wed,thu,fri');

        $component = new NavbarActions('classic');

        $this->assertSame('hours', $component->mode);
        $this->assertSame('9:00 AM – 5:00 PM', $component->hoursLabel);
        $this->assertSame('Sun – Fri', $component->daysLabel);
    }

    public function test_hours_win_over_cta_when_both_enabled(): void
    {
        $this->setBool('theme.cta_buttons.hidden', false);
        $this->setBool('theme.business_hours.enabled', true);
        $this->setString('theme.business_hours.open', '10:30');
        $this->setString('theme.business_hours.close', '16:00');
        $this->setString('theme.business_hours.days', 'mon,tue,wed,thu,fri');

        $component = new NavbarActions('centered');

        $this->assertSame('hours', $component->mode);
        $this->assertSame('10:30 AM – 4:00 PM', $component->hoursLabel);
        $this->assertSame('Mon – Fri', $component->daysLabel);
    }

    public function test_hours_enabled_but_no_data_falls_through_to_cta(): void
    {
        // Toggle on, but no open/close/days set → not "usable data" → CTA.
        $this->setBool('theme.business_hours.enabled', true);

        $component = new NavbarActions('classic');

        $this->assertSame('cta', $component->mode);
    }

    public function test_hours_enabled_with_only_days_still_renders_hours(): void
    {
        $this->setBool('theme.business_hours.enabled', true);
        $this->setString('theme.business_hours.days', 'sat');

        $component = new NavbarActions('compact');

        $this->assertSame('hours', $component->mode);
        $this->assertSame('', $component->hoursLabel);
        $this->assertSame('Sat', $component->daysLabel);
    }

    // -----------------------------------------------------------------------
    // Rendered markup smoke checks (per variant)
    // -----------------------------------------------------------------------

    public function test_cta_mode_renders_register_and_login_links_classic(): void
    {
        $html = (new NavbarActions('classic'))->render()->with([
            'mode' => 'cta', 'hoursLabel' => '', 'daysLabel' => '', 'variant' => 'classic',
        ])->render();

        $this->assertStringContainsString(route('register.show'), $html);
        $this->assertStringContainsString(route('login'), $html);
    }

    public function test_none_mode_renders_empty_slot(): void
    {
        $html = trim((new NavbarActions('classic'))->render()->with([
            'mode' => 'none', 'hoursLabel' => '', 'daysLabel' => '', 'variant' => 'classic',
        ])->render());

        // Pin the exact output. The old `assertStringNotContainsString` pair was
        // vacuous: the slot renders '' here, so "does not contain the register
        // link" was trivially true and would have stayed green if the whole
        // component were deleted. test_cta_mode_renders_register_and_login_links_classic
        // is the paired positive control proving the CTA markup still exists.
        $this->assertSame('', $html);
    }

    /**
     * Business hours are NOT rendered by the classic main-row slot: they moved to
     * the thin top utility bar (the 'topbar' variant) in 0284cdd2. This pins that
     * intentional split — the classic slot must stay silent in hours mode and must
     * not leak the CTA buttons back in.
     */
    public function test_classic_slot_renders_nothing_in_hours_mode(): void
    {
        $html = trim((new NavbarActions('classic'))->render()->with([
            'mode' => 'hours', 'hoursLabel' => '9:00 AM – 5:00 PM', 'daysLabel' => 'Sun – Fri', 'variant' => 'classic',
        ])->render());

        $this->assertSame('', $html);
    }

    public function test_hours_mode_renders_labels_in_topbar_variant(): void
    {
        $html = (new NavbarActions('topbar'))->render()->with([
            'mode' => 'hours', 'hoursLabel' => '9:00 AM – 5:00 PM', 'daysLabel' => 'Sun – Fri', 'variant' => 'topbar',
        ])->render();

        $this->assertStringContainsString('9:00 AM – 5:00 PM', $html);
        $this->assertStringContainsString('Sun – Fri', $html);
        $this->assertStringNotContainsString(route('register.show'), $html);
    }

    // -----------------------------------------------------------------------
    // resolveState() — single source of truth shared by constructor + preview
    // -----------------------------------------------------------------------

    public function test_resolve_state_reads_theme_and_formats_labels(): void
    {
        $this->setBool('theme.business_hours.enabled', true);
        $this->setString('theme.business_hours.open', '09:00');
        $this->setString('theme.business_hours.close', '17:00');
        $this->setString('theme.business_hours.days', 'sun,mon,tue,wed,thu,fri');

        $this->assertSame(
            ['mode' => 'hours', 'hoursLabel' => '9:00 AM – 5:00 PM', 'daysLabel' => 'Sun – Fri'],
            NavbarActions::resolveState('en'),
        );
    }

    public function test_resolve_state_honours_explicit_locale_for_day_labels(): void
    {
        // Active locale is English (set in setUp); passing 'ne' must still yield
        // Nepali day labels — this is exactly how loadMenuPane() makes the
        // preview labels match the chosen preview language.
        $this->setBool('theme.business_hours.enabled', true);
        $this->setString('theme.business_hours.days', 'sat');

        $state = NavbarActions::resolveState('ne');

        $this->assertSame('hours', $state['mode']);
        $this->assertSame(__('nav.public.hours.days.sat', [], 'ne'), $state['daysLabel']);
        $this->assertSame('शनि', $state['daysLabel']);
    }

    public function test_resolve_state_defaults_to_cta_and_none(): void
    {
        $this->assertSame('cta', NavbarActions::resolveState('en')['mode']);

        $this->setBool('theme.cta_buttons.hidden', true);
        $this->assertSame('none', NavbarActions::resolveState('en')['mode']);
    }

    // -----------------------------------------------------------------------
    // $resolved bypass — the preview path (no Theme::get() at render time)
    // -----------------------------------------------------------------------

    public function test_resolved_argument_is_used_verbatim_bypassing_theme(): void
    {
        // Theme says CTA, but the pre-resolved payload says hours. The component
        // MUST honour the injected $resolved (this is what makes the superadmin
        // Menu-tab preview reflect tenant settings while rendering on the central
        // domain, outside any $tenant->run() scope).
        $this->setBool('theme.cta_buttons.hidden', false); // would resolve to 'cta'

        $component = new NavbarActions('classic', [
            'mode' => 'hours',
            'hoursLabel' => '8:00 AM – 4:00 PM',
            'daysLabel' => 'Mon – Fri',
        ]);

        $this->assertSame('hours', $component->mode);
        $this->assertSame('8:00 AM – 4:00 PM', $component->hoursLabel);
        $this->assertSame('Mon – Fri', $component->daysLabel);
    }

    public function test_null_resolved_falls_back_to_self_resolution(): void
    {
        // The live-navbar path: $resolved is null → component self-resolves via
        // Theme::get() (tenancy initialized in the real request).
        $this->setBool('theme.cta_buttons.hidden', true);

        $component = new NavbarActions('classic', null);

        $this->assertSame('none', $component->mode);
    }

    // -----------------------------------------------------------------------
    // Days-chip tooltip uses "Working days", not "Open" (FIX 2)
    // -----------------------------------------------------------------------

    public function test_days_chip_tooltip_uses_working_days_label(): void
    {
        // 'topbar', not 'classic': the hours/days chips live in the top utility
        // bar since 0284cdd2 — the classic slot renders nothing in hours mode.
        $html = (new NavbarActions('topbar'))->render()->with([
            'mode' => 'hours', 'hoursLabel' => '9:00 AM – 5:00 PM', 'daysLabel' => 'Sun – Fri', 'variant' => 'topbar',
        ])->render();

        // The calendar/day chip's title is the working-days label; the clock chip
        // keeps the "Open" label. Both must be present, neither missing.
        $this->assertStringContainsString('title="'.__('nav.public.hours.days_label').'"', $html);
        $this->assertStringContainsString('title="'.__('nav.public.hours.open').'"', $html);
        $this->assertSame('Working days', __('nav.public.hours.days_label'));
    }
}
