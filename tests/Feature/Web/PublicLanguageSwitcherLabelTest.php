<?php

namespace Tests\Feature\Web;

use App\Models\Language;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\I18n\RequiresIsolatedI18nDatabase;
use Tests\TestCase;

/**
 * Registry-driven public language switcher labels.
 *
 * The public navbar used to render its locale chip with a hardcoded ternary,
 * `$supportedLocale === 'en' ? 'EN' : 'ने'`, so ANY non-English active locale
 * (e.g. a newly activated `ko`) was mislabelled with the Nepali chip 'ने'.
 *
 * The switcher now maps each active locale to its own compact chip label from
 * the `languages` registry ({@see Language::chipLabelMap()}): the endonym's
 * first two characters, uppercased. This reproduces the historical en/ne chips
 * exactly (EN / ने) while giving each further locale its own native chip and a
 * graceful uppercased-code fallback when a registry row is missing.
 */
class PublicLanguageSwitcherLabelTest extends TestCase
{
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();

        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // Registry lives on the transaction-wrapped central connection; wipe
        // defensively so each test starts from a known-empty slate.
        Language::query()->delete();
    }

    private function seedTrilingualRegistry(): void
    {
        Language::create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_active' => true, 'is_default' => true, 'sort' => 1]);
        Language::create(['code' => 'ne', 'name' => 'Nepali', 'native_name' => 'नेपाली', 'is_active' => true, 'is_default' => false, 'sort' => 2]);
        Language::create(['code' => 'ko', 'name' => 'Korean', 'native_name' => '한국어', 'is_active' => true, 'is_default' => false, 'sort' => 3]);
    }

    public function test_chip_label_map_uses_native_endonym_and_preserves_en_ne(): void
    {
        $this->seedTrilingualRegistry();

        $labels = Language::chipLabelMap(['en', 'ne', 'ko']);

        // en/ne appearance preserved EXACTLY vs the old hardcoded ternary.
        $this->assertSame('EN', $labels['en']);
        $this->assertSame('ने', $labels['ne']);

        // The 3rd active locale gets its OWN native chip — never the Nepali 'ने'.
        $this->assertSame('한국', $labels['ko']);
        $this->assertNotSame('ने', $labels['ko']);
    }

    public function test_switcher_blade_expression_renders_correct_third_locale_label(): void
    {
        $this->seedTrilingualRegistry();

        $labels = Language::chipLabelMap(['en', 'ne', 'ko']);

        // The exact Blade expression the public navbar chips now render.
        $render = fn (string $code): string => trim(Blade::render(
            '{{ $localeLabels[$supportedLocale] ?? strtoupper($supportedLocale) }}',
            ['localeLabels' => $labels, 'supportedLocale' => $code],
        ));

        $this->assertSame('EN', $render('en'));
        $this->assertSame('ने', $render('ne'));
        $this->assertSame('한국', $render('ko'));

        // Regression guard for the original bug: ko must not render as Nepali.
        $this->assertNotSame('ने', $render('ko'));
    }

    public function test_missing_registry_row_falls_back_to_uppercased_code(): void
    {
        // Only `en` seeded; ne/ko rows absent (unseeded registry / flag-OFF
        // file-only app) → graceful uppercased-code label, no crash, no 'ने'.
        Language::create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_active' => true, 'is_default' => true, 'sort' => 1]);

        $labels = Language::chipLabelMap(['en', 'ne', 'ko']);

        $this->assertSame('EN', $labels['en']);
        $this->assertSame('NE', $labels['ne']);
        $this->assertSame('KO', $labels['ko']);
        $this->assertNotSame('ने', $labels['ko']);
    }
}
