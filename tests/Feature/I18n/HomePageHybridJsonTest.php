<?php

namespace Tests\Feature\I18n;

use App\Models\HomePage;
use App\Support\Content\HomePageRepository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the CMS singleton `home_pages` (Batch D).
 *
 * 21 translatable bases; only `who_title_en` is NOT NULL. Covers a
 * representative slice of the bases (short varchar + long text, required +
 * optional) across the standard hybrid contract: JSON roundtrip, legacy-suffix
 * routing, NULL-safe secondary locales, KO surfacing, staleness, serialization
 * hiding, NOT NULL guard, and en/ne repository parity.
 */
class HomePageHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $page = HomePage::factory()->create([
            'who_title' => ['en' => 'Who We Are', 'ne' => 'हामी को हौं', 'ko' => '우리는'],
            'vision' => ['en' => 'Our vision', 'ne' => 'हाम्रो दृष्टिकोण'],
            'president_body' => ['en' => 'Message', 'ne' => 'सन्देश'],
            'mobile_app_title' => ['en' => 'Get the app', 'ne' => 'एप लिनुहोस्'],
        ]);

        $this->assertDatabaseHas('home_pages', [
            'id' => $page->id,
            'who_title_en' => 'Who We Are',
            'who_title_ne' => 'हामी को हौं',
            'who_title_ko' => '우리는',
            'vision_en' => 'Our vision',
            'vision_ne' => 'हाम्रो दृष्टिकोण',
            'president_body_en' => 'Message',
            'mobile_app_title_en' => 'Get the app',
        ]);

        $fresh = $page->fresh();
        $this->assertSame('Who We Are', $fresh->who_title_en);
        $this->assertSame('우리는', $fresh->who_title_ko);
        $this->assertSame('Our vision', $fresh->vision_en);
        $this->assertSame('सन्देश', $fresh->president_body_ne);
    }

    public function test_legacy_suffix_write_via_factory_routes_into_json(): void
    {
        // HomePageFactory writes `who_title_en`/`who_title_ne` suffix keys directly.
        $page = HomePage::factory()->create([
            'who_title_en' => 'Legacy title',
            'who_title_ne' => 'पुरानो',
            'president_name_en' => 'Jane',
            'president_name_ne' => null,
        ]);

        $this->assertSame(['en' => 'Legacy title', 'ne' => 'पुरानो'], $page->translations('who_title'));

        $fresh = $page->fresh();
        $this->assertSame('Legacy title', $fresh->who_title_en);
        $this->assertSame('पुरानो', $fresh->who_title_ne);
        $this->assertSame('Jane', $fresh->president_name_en);
        $this->assertNull($fresh->president_name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $page = HomePage::factory()->create([
            'vision' => ['en' => 'English vision', 'ne' => 'नेपाली दृष्टिकोण'],
            'mission' => ['en' => 'Only EN mission'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली दृष्टिकोण', $page->localized('vision'));
        // ne missing → falls back to en.
        $this->assertSame('Only EN mission', $page->localized('mission'));

        App::setLocale('en');
        $this->assertSame('English vision', $page->localized('vision'));
        $this->assertSame('नेपाली दृष्टिकोण', $page->localized('vision', 'ne'));
    }

    public function test_null_secondary_locale_is_sql_null_not_literal_string(): void
    {
        // BUG-1 guard: a null ne must extract to SQL NULL, never the string 'null'.
        $page = HomePage::factory()->create([
            'objectives_en' => 'Objectives EN',
            'objectives_ne' => null,
        ]);

        $fresh = $page->fresh();
        $this->assertSame('Objectives EN', $fresh->objectives_en);
        $this->assertNull($fresh->objectives_ne);
        $this->assertDatabaseHas('home_pages', ['id' => $page->id, 'objectives_ne' => null]);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $page = HomePage::factory()->create([
            'latest_news_title' => ['en' => 'Latest News', 'ne' => 'ताजा समाचार'],
        ]);

        $this->assertNull($page->fresh()->latest_news_title_ko);

        $page->setTranslations('latest_news_title', ['ko' => '최신 뉴스'])->save();

        $this->assertSame('최신 뉴스', $page->fresh()->latest_news_title_ko);
        // Untouched locales preserved.
        $this->assertSame('Latest News', $page->fresh()->latest_news_title_en);
        $this->assertSame('ताजा समाचार', $page->fresh()->latest_news_title_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'home_pages'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        // 22 bases (21 + mobile_app_image_2_alt from the download-app section) × 3 locales = 66 generated columns.
        $this->assertCount(66, $generated);

        foreach (['who_title', 'vision', 'president_body', 'mobile_app_title', 'latest_news_cta'] as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $col = "{$base}_{$locale}";
                $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be generated");
                $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
            }
        }

        // A JSON base column is NOT a generated column.
        $this->assertArrayNotHasKey('who_title', $generated->toArray());
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_and_after_save(): void
    {
        $page = HomePage::factory()->create([
            'who_title' => ['en' => 'Original', 'ne' => 'मूल'],
        ]);

        $hydrated = HomePage::query()->findOrFail($page->id);
        $this->assertSame('Original', $hydrated->who_title_en);

        $hydrated->setTranslations('who_title', ['en' => 'Updated']);
        // Dirty-read freshness: reflects NEW value before save.
        $this->assertSame('Updated', $hydrated->who_title_en);
        $this->assertSame('मूल', $hydrated->who_title_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->who_title_en);
        $this->assertSame('Updated', $hydrated->fresh()->who_title_en);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $page = HomePage::factory()->create(['who_title_en' => 'Serialize me'])->fresh();

        $array = $page->toArray();
        foreach (['who_title', 'vision', 'president_body', 'mobile_app_title'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        // The generated suffix columns stay visible (read surface untouched).
        $this->assertArrayHasKey('who_title_en', $array);
        $this->assertSame('Serialize me', $array['who_title_en']);

        $this->assertStringNotContainsString('"who_title":', $page->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/who_title is NOT NULL and requires a non-empty "en"/');

        HomePage::create([
            'who_title' => ['ne' => 'नेपाली मात्र'],
            'latest_news_limit' => 3,
            'is_published' => true,
        ]);
    }

    public function test_repository_web_payload_identical_for_en_and_ne(): void
    {
        HomePage::factory()->create([
            'is_published' => true,
            'who_title' => ['en' => 'Who EN', 'ne' => 'को NE'],
            'who_description' => ['en' => 'Desc EN', 'ne' => 'विवरण NE'],
            'vision' => ['en' => 'Vision EN', 'ne' => 'दृष्टि NE'],
            'president_body' => ['en' => 'Body EN', 'ne' => 'सन्देश NE'],
            'mobile_app_title' => ['en' => 'App EN', 'ne' => 'एप NE'],
            'latest_news_title' => ['en' => 'News EN', 'ne' => 'समाचार NE'],
        ]);

        $en = HomePageRepository::forWeb('en');
        $this->assertSame('Who EN', $en['who_we_are']['title']);
        $this->assertSame('Desc EN', $en['who_we_are']['description']);
        $this->assertSame('Vision EN', $en['vision']['vision']);
        $this->assertSame('Body EN', $en['president']['body']);
        $this->assertSame('App EN', $en['mobile_app']['title']);
        $this->assertSame('News EN', $en['latest_news']['title']);

        $ne = HomePageRepository::forWeb('ne');
        $this->assertSame('को NE', $ne['who_we_are']['title']);
        $this->assertSame('विवरण NE', $ne['who_we_are']['description']);
        $this->assertSame('दृष्टि NE', $ne['vision']['vision']);
        $this->assertSame('सन्देश NE', $ne['president']['body']);
        $this->assertSame('एप NE', $ne['mobile_app']['title']);
        $this->assertSame('समाचार NE', $ne['latest_news']['title']);
    }
}
