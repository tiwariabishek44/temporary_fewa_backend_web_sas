<?php

namespace Tests\Feature\PublicSite;

use App\Models\AppSetting;
use App\Models\ThemeSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use App\View\Components\Public\Navigation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * DDA navbar logo row — flag + AD/BS date + live Kathmandu clock.
 *
 * These assert the MARKUP the feature actually consists of, scoped through the
 * `data-nav-variant="dda"` marker. NavbarVariantTest already pins which PARTIAL
 * is chosen, but it asserts on $view->getName() only, so it would stay green if
 * the partial were gutted (CLAUDE.md rule 11 — assert the thing you mean).
 *
 * Rendering goes through the Navigation component — the same idiom as
 * MenuRenderingTest and NavbarVariantTest — NOT $this->get('/').
 *
 * These were originally written as $this->get('/') HTTP smoke tests, and every
 * one of them was checking the WRONG PAGE: the public navbar exists only on
 * TENANT routes (routes/tenant-web.php, `public.home`), but a bare
 * $this->get('/') in the test env resolves to the CENTRAL apex host and returns
 * the marketing landing page (routes/marketing.php, `marketing.home`), which
 * never renders this component at all. Six of the seven failed outright; the
 * seventh ("other variants render neither…") passed VACUOUSLY, because a page
 * with no navbar on it trivially satisfies every assertDontSee. Tenant HTTP
 * resolution needs a Domain row that Tests\Feature\Tenancy\CreatesTenant does
 * not create, which is why the sibling navbar tests all render the component.
 *
 * NOT covered here, verified in a browser instead: the @push('scripts') clock
 * ticker, which only materialises against the layout's @stack('scripts') and so
 * cannot appear in a standalone component render (CLAUDE.md rule 10).
 */
class DdaNavbarHeaderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Theme::clear();
        Settings::flushCache();

        AppSetting::query()->updateOrCreate(
            ['key' => 'org.name_en'],
            ['value_string' => 'Fewa Organization Management System']
        );

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function setVariant(string $variant): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.navbar_variant'],
            ['value_string' => $variant, 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();
    }

    /**
     * Store the tenant's web locale AND activate it, mirroring exactly what
     * App\Http\Middleware\SetLocaleFromCookie does on a real tenant request
     * (`app()->setLocale(Settings::defaultLocaleWeb())`). Navigation::render()
     * reads app()->getLocale(), so storing the setting alone would leave the
     * render in `en` and the assertions below would be checking English markup
     * while claiming to test Nepali.
     */
    private function setWebLocale(string $locale): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'i18n.default_locale_web'],
            ['value_string' => $locale]
        );
        Settings::flushCache();

        app()->setLocale(Settings::defaultLocaleWeb());
    }

    /**
     * Render the public navbar exactly as a tenant page would.
     *
     * Asserts the render is non-trivial, so that the assertStringNotContains
     * assertions below can never pass against an empty/failed render.
     */
    private function renderNavbar(): string
    {
        $html = (new Navigation)->render()->render();

        $this->assertStringContainsString('<header', $html, 'no navbar was rendered at all');

        return $html;
    }

    /**
     * Return just the <div> carrying $marker (e.g. `data-nav-date-ad`).
     *
     * The AD and BS dates sit in sibling divs a few bytes apart, both in
     * Devanagari. Asserting "साउन is absent" against the WHOLE navbar could only
     * ever fail, since the BS line legitimately contains it — and asserting
     * "जुलाई is present" against the whole navbar would not prove it landed on
     * the AD line rather than the BS one. Both directions need the line isolated.
     */
    private function extractLine(string $html, string $marker): string
    {
        $this->assertSame(
            1,
            preg_match('/<div '.preg_quote($marker, '/').'\b.*?<\/div>/s', $html, $m),
            "no <div> carrying {$marker} was found"
        );

        return $m[0];
    }

    // -----------------------------------------------------------------------
    // Structure
    // -----------------------------------------------------------------------

    public function test_dda_navbar_renders_the_variant_marker(): void
    {
        $this->setVariant('dda');

        $this->assertStringContainsString('data-nav-variant="dda"', $this->renderNavbar());
    }

    public function test_dda_navbar_renders_flag_date_block_and_clock(): void
    {
        // Mid-morning NPT, so AD and BS agree with the UTC date and this test
        // isolates STRUCTURE only — the timezone behaviour is pinned separately
        // by test_dda_navbar_dates_use_kathmandu_date_not_utc_date().
        Carbon::setTestNow(Carbon::parse('2026-07-17 04:00:00', 'UTC')); // 09:45 NPT

        $this->setVariant('dda');

        $html = $this->renderNavbar();

        // The right-hand block and its three parts.
        $this->assertStringContainsString('data-nav-datetime', $html);
        $this->assertStringContainsString('images/nepal-flag.gif', $html);
        $this->assertStringContainsString(__('nav.public.datetime.flag_alt'), $html);
        $this->assertStringContainsString('data-nav-date-ad', $html);
        $this->assertStringContainsString('data-nav-date-bs', $html);
        $this->assertStringContainsString('data-nav-clock', $html);

        // Server-rendered values (no flash of empty before the JS runs).
        $this->assertStringContainsString('17 July 2026', $html);   // AD, en locale
        $this->assertStringContainsString('२०८३ साउन १ गते', $html);  // BS
        $this->assertStringContainsString('09:45:00', $html);       // clock seed, NPT

        // The clock's epoch anchor must be present for the ticker to bind.
        $this->assertStringContainsString('data-npt-epoch="'.Carbon::getTestNow()->getTimestampMs().'"', $html);
    }

    public function test_dda_navbar_logo_box_uses_the_scaled_up_heights(): void
    {
        $this->setVariant('dda');

        // 20% larger than `centered`'s 38/48/72. Pinned because the footer
        // mirrors these values in Footer::navbarLogoHeightClass() and the two
        // are only correct together.
        $this->assertStringContainsString('h-[46px] sm:h-[58px] lg:h-[86px]', $this->renderNavbar());
    }

    // -----------------------------------------------------------------------
    // Timezone — the highest-value assertion here
    // -----------------------------------------------------------------------

    /**
     * config/app.php runs the app in UTC. Between 18:15 and midnight UTC it is
     * ALREADY tomorrow in Kathmandu, so a bare now() would render yesterday's
     * AD and BS date to every visitor for 5h45m every single day — silently,
     * and never in a developer's own working hours.
     *
     * 2026-07-17 19:30 UTC == 2026-07-18 01:15 NPT.
     *
     * Both sides were confirmed against the real converter, so this test is
     * known to discriminate: with setTimezone() the BS date is "२०८३ साउन २ गते";
     * dropping it (a bare now()) yields "२०८३ साउन १ गते" and turns all six
     * assertions below red.
     */
    public function test_dda_navbar_dates_use_kathmandu_date_not_utc_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-17 19:30:00', 'UTC'));

        $this->setVariant('dda');

        $html = $this->renderNavbar();

        // AD: the Kathmandu day, not the UTC day.
        $this->assertStringContainsString('18 July 2026', $html);
        $this->assertStringNotContainsString('17 July 2026', $html);

        // BS: likewise. Saun 2 is the Kathmandu day; Saun 1 is what the
        // UTC-naive version rendered.
        $this->assertStringContainsString('२०८३ साउन २ गते', $html);
        $this->assertStringNotContainsString('२०८३ साउन १ गते', $html);

        // The clock seed is Kathmandu wall time (01:15), not UTC (19:30).
        $this->assertStringContainsString('01:15:00', $html);
        $this->assertStringNotContainsString('19:30:00', $html);
    }

    // -----------------------------------------------------------------------
    // BS null path
    // -----------------------------------------------------------------------

    /**
     * NepaliCalendar::toBs() returns null outside the converter's BS 1970–2099
     * window (AD 2044+ is past the top end). The BS line must simply be omitted
     * rather than fataling the whole navbar on every page of the site.
     */
    public function test_dda_navbar_omits_the_bs_line_when_the_date_is_out_of_converter_range(): void
    {
        // Persist the variant BEFORE travelling: theme_settings.updated_at is a
        // MySQL TIMESTAMP, whose range ends 2038-01-19, so writing this row
        // under a 2045 test-now dies with "Incorrect datetime value" (SQLSTATE
        // 22007) before the navbar is ever rendered. Only the render needs to
        // believe it is 2045.
        $this->setVariant('dda');

        Carbon::setTestNow(Carbon::parse('2045-01-01 04:00:00', 'UTC'));

        $html = $this->renderNavbar();

        // AD line and the clock survive; only BS drops out.
        $this->assertStringContainsString('data-nav-date-ad', $html);
        $this->assertStringContainsString('1 January 2045', $html);
        $this->assertStringContainsString('data-nav-clock', $html);
        $this->assertStringNotContainsString('data-nav-date-bs', $html);
    }

    // -----------------------------------------------------------------------
    // Localization
    // -----------------------------------------------------------------------

    public function test_dda_navbar_renders_the_date_block_in_nepali(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-17 04:00:00', 'UTC')); // 09:45 NPT

        $this->setWebLocale('ne');
        $this->setVariant('dda');

        $html = $this->renderNavbar();

        $this->assertStringContainsString('नेपालको झण्डा', $html);      // flag alt
        $this->assertStringContainsString('वि.सं.', $html);              // BS marker
        $this->assertStringContainsString('ई.सं.', $html);               // AD marker
        $this->assertStringContainsString('१७ जुलाई २०२६', $html);        // AD, Nepali month name
        $this->assertStringContainsString('२०८३ साउन १ गते', $html);      // BS
        $this->assertStringContainsString('०९:४५:००', $html);             // clock seed, Devanagari
        // The JS transliterates its own output; the flag tells it to.
        $this->assertStringContainsString('data-nav-clock-devanagari="1"', $html);

        // The AD line must no longer fall back to the bare numeric form it
        // rendered before Nepali Gregorian month names existed.
        $this->assertStringNotContainsString('२०२६-०७-१७', $html);
        // English must not leak into the Nepali render.
        $this->assertStringNotContainsString('July', $html);
    }

    /**
     * The AD line renders the GREGORIAN month in Nepali, NOT the Bikram Sambat
     * month that overlaps it. This is the single easiest way to get this feature
     * wrong: BsDateFormatter::MONTHS and config('nepali-date.bsMonths') are both
     * sitting right there, both are Devanagari month names, and reusing either
     * would render "साउन" (BS) on a line labelled ई.सं. (AD).
     *
     * On 2026-07-17 the AD month is जुलाई and the BS month is साउन — so this
     * discriminates: the AD line must carry जुलाई, and the BS month name must
     * appear ONLY on the BS line.
     */
    public function test_dda_navbar_ne_ad_line_uses_gregorian_months_not_bikram_sambat_months(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-17 04:00:00', 'UTC')); // 09:45 NPT

        $this->setWebLocale('ne');
        $this->setVariant('dda');

        $html = $this->renderNavbar();

        $adLine = $this->extractLine($html, 'data-nav-date-ad');
        $bsLine = $this->extractLine($html, 'data-nav-date-bs');

        $this->assertStringContainsString('१७ जुलाई २०२६', $adLine);
        $this->assertStringNotContainsString('साउन', $adLine);

        $this->assertStringContainsString('साउन', $bsLine);
        $this->assertStringNotContainsString('जुलाई', $bsLine);
    }

    /**
     * Every one of the twelve Nepali Gregorian month names renders, spelled as
     * pinned in AdDateFormatter (source: Unicode CLDR ne.xml, gregorian
     * monthContext=format monthWidth=wide).
     *
     * Driven through the real navbar rather than the formatter in isolation, so
     * this also pins that the partial keeps routing the AD line through it.
     * The 04:00 UTC test-now is mid-morning NPT, so the Kathmandu day equals the
     * UTC day and each case reads unambiguously.
     */
    public function test_dda_navbar_renders_every_nepali_gregorian_month_name(): void
    {
        $expected = [
            1 => '१ जनवरी २०२६',
            2 => '१ फेब्रुअरी २०२६',
            3 => '१ मार्च २०२६',
            4 => '१ अप्रिल २०२६',
            5 => '१ मे २०२६',
            6 => '१ जुन २०२६',
            7 => '१ जुलाई २०२६',
            8 => '१ अगस्ट २०२६',
            9 => '१ सेप्टेम्बर २०२६',
            10 => '१ अक्टोबर २०२६',
            11 => '१ नोभेम्बर २०२६',
            12 => '१ डिसेम्बर २०२६',
        ];

        $this->setWebLocale('ne');
        $this->setVariant('dda');

        foreach ($expected as $month => $rendered) {
            Carbon::setTestNow(Carbon::parse(sprintf('2026-%02d-01 04:00:00', $month), 'UTC'));

            $this->assertStringContainsString(
                $rendered,
                $this->extractLine($this->renderNavbar(), 'data-nav-date-ad'),
                'month '.$month
            );
        }
    }

    public function test_dda_navbar_en_ad_line_is_unaffected_by_the_nepali_month_names(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-01 04:00:00', 'UTC')); // 09:45 NPT

        $this->setVariant('dda');

        $adLine = $this->extractLine($this->renderNavbar(), 'data-nav-date-ad');

        $this->assertStringContainsString('1 August 2026', $adLine);
        $this->assertStringNotContainsString('अगस्ट', $adLine);
    }

    // -----------------------------------------------------------------------
    // The other three variants must be untouched
    // -----------------------------------------------------------------------

    public function test_other_variants_render_neither_the_marker_nor_the_datetime_block(): void
    {
        foreach (['classic', 'centered', 'compact'] as $variant) {
            $this->setVariant($variant);

            // renderNavbar() asserts a real navbar came back, so these
            // negatives cannot pass vacuously the way the HTTP version did.
            $html = $this->renderNavbar();

            $this->assertStringNotContainsString('data-nav-variant="dda"', $html, $variant);
            $this->assertStringNotContainsString('data-nav-datetime', $html, $variant);
            $this->assertStringNotContainsString('nepal-flag.gif', $html, $variant);
            $this->assertStringNotContainsString('data-nav-clock', $html, $variant);
        }
    }
}
