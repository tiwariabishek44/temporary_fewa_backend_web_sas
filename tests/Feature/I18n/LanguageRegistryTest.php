<?php

namespace Tests\Feature\I18n;

use App\Models\Language;
use App\Support\Settings\Settings;
use Database\Seeders\LanguageSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Central language registry (Layer A foundation).
 *
 * The `languages` table is the single source of truth for supported locales
 * and the default (ultimate fallback) locale. These tests pin the seeded
 * shape, the "exactly one default" invariant, the active-languages helper, and
 * that Settings::supportedLocales() reads the registry while degrading
 * gracefully to config when the registry is empty.
 */
class LanguageRegistryTest extends TestCase
{
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();
        parent::setUp();

        // Registry lives on the transaction-wrapped central connection, so a
        // clean slate per test comes for free; wipe defensively regardless.
        Language::query()->delete();
        Settings::flushCache();
    }

    public function test_seeder_populates_five_language_slots(): void
    {
        (new LanguageSeeder)->run();

        $this->assertSame(5, Language::query()->count());
        $this->assertSame(['en', 'ne', 'ko'], Language::activeCodes());
    }

    public function test_exactly_one_default_language(): void
    {
        (new LanguageSeeder)->run();

        $this->assertSame(1, Language::query()->where('is_default', true)->count());
        $this->assertSame('en', Language::defaultCode());
        $this->assertSame('en', Language::default()->code);
    }

    public function test_active_languages_helper_returns_only_active_in_sort_order(): void
    {
        Language::create(['code' => 'ko', 'name' => 'Korean', 'native_name' => '한국어', 'is_active' => true, 'is_default' => false, 'sort' => 3]);
        Language::create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_active' => true, 'is_default' => true, 'sort' => 1]);
        Language::create(['code' => 'zz', 'name' => 'Reserved', 'native_name' => 'Reserved', 'is_active' => false, 'is_default' => false, 'sort' => 2]);

        // Sorted by `sort`, inactive excluded.
        $this->assertSame(['en', 'ko'], Language::activeCodes());
        $this->assertSame(['en', 'ko'], Language::activeLanguages()->pluck('code')->all());
    }

    public function test_supported_locales_reads_registry_only_when_flag_on(): void
    {
        (new LanguageSeeder)->run();
        Settings::flushCache();

        // Flag ON → active registry codes drive supported locales.
        config(['i18n.enabled' => true]);
        Settings::flushCache();
        $this->assertSame(['en', 'ne', 'ko'], Settings::supportedLocales());
    }

    public function test_supported_locales_ignores_seeded_registry_when_flag_off(): void
    {
        // Registry seeded with en/ne/ko active…
        (new LanguageSeeder)->run();
        // …but the flag is OFF → strict parity: config list only, no 'ko' leak.
        config(['i18n.enabled' => false]);
        Settings::flushCache();

        $this->assertSame(
            array_values(array_unique(array_map('strtolower', config('app.supported_locales', ['en', 'ne'])))),
            Settings::supportedLocales(),
        );
        $this->assertNotContains('ko', Settings::supportedLocales());
    }

    public function test_supported_locales_falls_back_to_config_when_registry_empty(): void
    {
        // No language rows → legacy config-driven behaviour is preserved even
        // with the flag ON.
        $this->assertSame(0, Language::query()->count());
        config(['i18n.enabled' => true]);
        Settings::flushCache();

        $this->assertSame(
            array_values(array_unique(array_map('strtolower', config('app.supported_locales', ['en', 'ne'])))),
            Settings::supportedLocales(),
        );
    }
}
