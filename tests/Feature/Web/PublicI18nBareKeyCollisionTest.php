<?php

namespace Tests\Feature\Web;

use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression guard for the systemic "bare capitalized translation key" bug.
 *
 * A bare key such as __('Vision') / __('Medicines') / __('Notices') has no dot,
 * so Laravel treats the whole string as a translation GROUP and, on a
 * case-insensitive filesystem (macOS), loads lang/<locale>/<word>.php and
 * returns the ENTIRE array. Echoing that array in Blade then throws
 * "htmlspecialchars(): Argument #1 ($string) must be of type string, array
 * given" -> HTTP 500.
 *
 * The fix is to use proper dotted keys. This test asserts (a) every fixed key
 * resolves to a string (never an array) in both locales, and (b) every vision
 * home-section variant renders its populated content without throwing.
 *
 * @see HomeNewsGridEmptyStateTest for the sibling news_grid coverage.
 */
class PublicI18nBareKeyCollisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    /**
     * The exact keys that replaced colliding bare keys across the fixed views.
     * If any of these ever resolves to an array again the source view will 500.
     */
    public static function fixedKeys(): array
    {
        return [
            // public/home vision section (default, cards, stacked)
            ['home.sections.vision'],
            ['home.sections.mission'],
            ['home.sections.objectives'],
            // public frontend medicines directory
            ['medicines.title'],
            // member portal pages
            ['downloads.title'],
            ['documents.title'],
            ['notifications.title'],
            // shared member/admin dashboard shell (layouts.dashboard)
            ['profile.title'],
            // admin recall-page segmented tabs
            ['recall.tab_notices'],
            ['recall.tab_reports'],
        ];
    }

    /**
     * @dataProvider fixedKeys
     */
    public function test_fixed_key_resolves_to_string_not_group_array(string $key): void
    {
        foreach (['en', 'ne'] as $locale) {
            app()->setLocale($locale);
            $value = __($key);

            $this->assertIsString(
                $value,
                "[$locale] __('$key') resolved to a ".gettype($value)
                    .' instead of a string — this is the bare-key/group collision that 500s in Blade.'
            );
            $this->assertNotSame('', $value, "[$locale] __('$key') resolved to an empty string.");
        }
    }

    /**
     * Every vision-section variant must render its populated Vision / Mission /
     * Objectives content without hitting the htmlspecialchars() array crash.
     */
    public function test_every_vision_variant_renders_populated_content(): void
    {
        app()->setLocale('en');

        $home = [
            'vision' => [
                'vision' => 'Our vision statement.',
                'mission' => 'Our mission statement.',
                'objectives' => 'Our objectives statement.',
            ],
        ];

        foreach (config('home_sections.home.vision') as $variant) {
            try {
                $html = view("public.home.sections.vision.{$variant}", [
                    'home' => $home,
                    'locale' => 'en',
                ])->render();
            } catch (\Throwable $e) {
                $this->fail("vision/{$variant} threw while rendering: ".$e->getMessage());
            }

            $this->assertStringContainsString('data-section="vision"', $html,
                "vision/{$variant} did not render its section");
            // Headings come from the (previously colliding) translation keys.
            $this->assertStringContainsString('Vision', $html, "vision/{$variant} missing Vision heading");
            $this->assertStringContainsString('Mission', $html, "vision/{$variant} missing Mission heading");
            $this->assertStringContainsString('Objectives', $html, "vision/{$variant} missing Objectives heading");
        }
    }
}
