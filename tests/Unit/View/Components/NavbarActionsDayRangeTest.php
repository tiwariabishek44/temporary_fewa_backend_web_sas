<?php

namespace Tests\Unit\View\Components;

use App\View\Components\Public\NavbarActions;
use Tests\TestCase;

/**
 * Pure unit coverage for the navbar business-hours day-range formatter.
 *
 * No database is touched: the test boots the framework only so `__()` resolves
 * the `nav.public.hours.days.*` short labels from lang/en/nav.php. The grouping
 * logic itself (dayRangeGroups) is locale-free and asserted independently.
 *
 * Week order is fixed Sun → Sat (sun=0 … sat=6). Contiguous runs in that order
 * condense to a dash range ("Sun – Fri"); gaps break into a comma list
 * ("Sun, Tue, Thu"). There is NO wrap-around: a Sat→Sun adjacency is not joined,
 * so the documented wrap case [fri, sat, sun] groups as Sun (alone) + Fri–Sat
 * and renders "Sun, Fri – Sat".
 */
class NavbarActionsDayRangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
    }

    public function test_contiguous_week_condenses_to_a_single_range(): void
    {
        $this->assertSame(
            'Sun – Fri',
            NavbarActions::formatDayRange(['sun', 'mon', 'tue', 'wed', 'thu', 'fri']),
        );
    }

    public function test_non_contiguous_days_render_as_a_comma_list(): void
    {
        $this->assertSame(
            'Sun, Tue, Thu',
            NavbarActions::formatDayRange(['sun', 'tue', 'thu']),
        );
    }

    public function test_single_day_renders_just_that_day(): void
    {
        $this->assertSame('Sat', NavbarActions::formatDayRange(['sat']));
    }

    public function test_empty_input_renders_empty_string(): void
    {
        $this->assertSame('', NavbarActions::formatDayRange([]));
    }

    public function test_wrap_case_does_not_join_across_the_week_boundary(): void
    {
        // [fri, sat, sun] — Sat→Sun is NOT treated as contiguous. In fixed
        // Sun→Sat order this is Sun (alone) followed by the Fri–Sat run.
        $this->assertSame(
            'Sun, Fri – Sat',
            NavbarActions::formatDayRange(['fri', 'sat', 'sun']),
        );
    }

    public function test_input_order_is_normalised_to_week_order(): void
    {
        // Shuffled, with a stray duplicate and an unknown token — all cleaned up.
        $this->assertSame(
            'Mon – Wed',
            NavbarActions::formatDayRange(['wed', 'mon', 'tue', 'mon', 'bogus']),
        );
    }

    public function test_format_day_range_honours_explicit_locale(): void
    {
        // Active locale is 'en' (set in setUp). An explicit 'ne' arg must switch
        // the rendered short day-names — the plumbing loadMenuPane() relies on to
        // make preview labels match the chosen preview language.
        $this->assertSame(
            __('nav.public.hours.days.sun', [], 'ne').' – '.__('nav.public.hours.days.fri', [], 'ne'),
            NavbarActions::formatDayRange(['sun', 'mon', 'tue', 'wed', 'thu', 'fri'], 'ne'),
        );

        // English stays English when 'en' is passed explicitly.
        $this->assertSame(
            'Sun – Fri',
            NavbarActions::formatDayRange(['sun', 'mon', 'tue', 'wed', 'thu', 'fri'], 'en'),
        );
    }

    public function test_day_range_groups_is_locale_free(): void
    {
        // Sun is a lone group (index 0); Fri–Sat is the contiguous run (5,6).
        $this->assertSame(
            [['sun', 'sun'], ['fri', 'sat']],
            NavbarActions::dayRangeGroups(['fri', 'sat', 'sun']),
        );

        $this->assertSame(
            [['sun', 'sun'], ['tue', 'tue'], ['thu', 'thu']],
            NavbarActions::dayRangeGroups(['thu', 'sun', 'tue']),
        );

        $this->assertSame([], NavbarActions::dayRangeGroups([]));
    }
}
