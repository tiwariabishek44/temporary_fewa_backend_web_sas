<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Models\Associate;
use App\Models\AssociateType;
use App\Models\HomePage;
use App\Models\HomePageStat;
use App\Models\News;
use App\Support\Content\HomePageRepository;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Wave 1 guard — every variant declared in config/home_sections.php must compile
 * and render without error inside a full page render, with realistic data so the
 * populated branches (not just empty-state guards) are exercised.
 */
class HomeSectionVariantsRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        app()->setLocale('en');

        $page = HomePage::factory()->create([
            'banner_image_path' => 'placeholders/600_100_paceholder.png',
            'banner_mobile_image_path' => 'placeholders/600_100_paceholder.png',
            'banner_image_alt_en' => 'Banner',
            'vision_en' => 'Our vision statement for the community.',
            'mission_en' => 'Our mission is to serve members well.',
            'objectives_en' => 'Key objectives we pursue each year.',
        ]);

        HomePageStat::factory()->for($page, 'homePage')->create([
            'stat_value' => '245+',
            'description_en' => 'Active members',
        ]);

        $associateType = AssociateType::factory()->create([
            'name_en' => 'Partners',
            'placement' => 'home_section',
            'is_active' => true,
        ]);

        Associate::factory()->for($associateType, 'associateType')->create([
            'name_en' => 'Valley Partners',
            'logo_path' => 'logos/valley.png',
            'link_url' => 'https://example.com',
        ]);

        News::factory()->published()->create([
            'title_en' => 'A published news item',
            'summary_en' => 'Summary text.',
        ]);
    }

    private function renderWithVariant(string $key, string $variant): string
    {
        AppSetting::updateValue('theme.sections.home', [
            'value_json' => [
                ['key' => $key, 'variant' => $variant, 'visible' => true, 'order' => 0],
            ],
        ]);
        Settings::flushCache();

        return view('public.home', [
            'home' => HomePageRepository::forWeb('en'),
            'locale' => 'en',
            'latestDownloads' => [],
            'latestPressReleases' => [],
            'latestNotices' => [],
            'upcomingEvents' => [],
            'sections' => PageSectionLayout::resolve('home'),
        ])->render();
    }

    public function test_every_manifest_variant_renders_without_error(): void
    {
        $manifest = config('home_sections.home');
        $this->assertNotEmpty($manifest);

        $rendered = 0;

        foreach ($manifest as $key => $variants) {
            foreach ($variants as $variant) {
                try {
                    $html = $this->renderWithVariant($key, $variant);
                } catch (\Throwable $e) {
                    $this->fail("Variant {$key}/{$variant} threw during render: ".$e->getMessage());
                }

                $this->assertNotEmpty(
                    trim($html),
                    "Variant {$key}/{$variant} rendered empty output"
                );
                $rendered++;
            }
        }

        // 9 defaults + 30 non-default variants (added 6 mobile_app variants:
        // showcase / gradient-panel / boxed-card / spotlight / dual-phone / feature-grid).
        $this->assertSame(39, $rendered, 'Expected to render all 39 manifest variants');
    }

    /**
     * dual-phone gracefully falls back to a single phone when the tenant has not
     * set a second screenshot, and shows both when they have.
     */
    public function test_dual_phone_variant_handles_single_and_double_screenshots(): void
    {
        // setUp's HomePage has no second screenshot → single-phone fallback.
        $fallback = $this->renderWithVariant('mobile_app', 'dual-phone');
        $this->assertMatchesRegularExpression('/data-section="mobile_app"/', $fallback);
        $this->assertStringNotContainsString('app-section-2', $fallback);

        HomePage::query()->firstOrFail()->update([
            'mobile_app_image_2_path' => 'placeholders/app-section-2.png',
            'mobile_app_image_2_alt_en' => 'Second screenshot',
        ]);

        $withSecond = $this->renderWithVariant('mobile_app', 'dual-phone');
        $this->assertStringContainsString('app-section-2', $withSecond);
    }

    /**
     * gradient-panel renders its store badges in the light tone so they stay
     * legible on the brand gradient, and only surfaces the buttons whose URL is set.
     */
    public function test_gradient_panel_variant_uses_light_tone_store_badges(): void
    {
        HomePage::query()->firstOrFail()->update([
            'mobile_app_ios_url' => 'https://apps.apple.com/app/example',
            'mobile_app_android_url' => 'https://play.google.com/store/apps/details?id=example',
        ]);

        $html = $this->renderWithVariant('mobile_app', 'gradient-panel');

        $this->assertStringContainsString('hero-gradient', $html);
        $this->assertStringContainsString('data-tone="light"', $html);
        $this->assertStringContainsString('App Store', $html);
        $this->assertStringContainsString('Google Play', $html);
    }

    /**
     * The three banner-derived welcome variants (split-panel, glass-card, solid-card) must
     * each render the welcome section with their defining brand-token treatment, so a future
     * edit that strips the gradient / blur / accent underline is caught.
     */
    public function test_banner_derived_welcome_variants_render_their_signature_markup(): void
    {
        $splitPanel = $this->renderWithVariant('welcome', 'split-panel');
        $this->assertMatchesRegularExpression('/data-section="welcome"/', $splitPanel);
        $this->assertStringContainsString('linear-gradient(135deg, var(--color-brand-primary), var(--color-brand-secondary))', $splitPanel);

        $glassCard = $this->renderWithVariant('welcome', 'glass-card');
        $this->assertMatchesRegularExpression('/data-section="welcome"/', $glassCard);
        $this->assertStringContainsString('backdrop-blur', $glassCard);
        $this->assertStringContainsString('color-mix(in srgb, var(--color-brand-primary) 82%, transparent)', $glassCard);

        $solidCard = $this->renderWithVariant('welcome', 'solid-card');
        $this->assertMatchesRegularExpression('/data-section="welcome"/', $solidCard);
        $this->assertStringContainsString('var(--color-brand-accent)', $solidCard);
    }

    /**
     * The associates section (used for e.g. a "Remittance Services" logo strip) must be
     * visible at every breakpoint — it was previously gated behind `hidden ... lg:block`,
     * which dropped it entirely on phones/tablets.
     */
    public function test_associates_variants_are_visible_on_all_screen_sizes(): void
    {
        foreach (config('home_sections.home.associates') as $variant) {
            $html = $this->renderWithVariant('associates', $variant);

            $this->assertMatchesRegularExpression(
                '/<section[^>]*data-section="associates"[^>]*>/',
                $html,
                "Associates variant {$variant} did not render its section"
            );
            preg_match('/<section[^>]*data-section="associates"[^>]*>/', $html, $m);
            $this->assertStringNotContainsString('hidden', $m[0], "Associates variant {$variant} is hidden by default");
            $this->assertStringNotContainsString('lg:block', $m[0], "Associates variant {$variant} is gated to lg+");
        }
    }
}
