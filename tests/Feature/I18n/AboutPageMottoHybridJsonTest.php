<?php

namespace Tests\Feature\I18n;

use App\Models\AboutPage;
use App\Models\AboutPageMotto;
use App\Support\Content\StaticPageRepository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `about_page_mottoes` model (fan-out,
 * Batch B). Bases: title, description (both en NOT NULL). Mirrors
 * NewsHybridJsonTest. No index existed on any translatable suffix column.
 */
class AboutPageMottoHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeMotto(array $attributes = []): AboutPageMotto
    {
        return AboutPageMotto::create(array_merge([
            'about_page_id' => AboutPage::factory()->create()->id,
            'is_active' => true,
            'order_index' => 10,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $motto = $this->makeMotto([
            'title' => ['en' => 'Member First', 'ne' => 'सदस्य पहिलो', 'ko' => '회원 우선'],
            'description' => ['en' => 'We serve.', 'ne' => 'हामी सेवा गर्छौं।'],
        ]);

        $this->assertDatabaseHas('about_page_mottoes', [
            'id' => $motto->id,
            'title_en' => 'Member First',
            'title_ne' => 'सदस्य पहिलो',
            'title_ko' => '회원 우선',
            'description_en' => 'We serve.',
            'description_ne' => 'हामी सेवा गर्छौं।',
        ]);

        $fresh = $motto->fresh();
        $this->assertSame('Member First', $fresh->title_en);
        $this->assertSame('회원 우선', $fresh->title_ko);
        $this->assertSame('We serve.', $fresh->description_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $motto = AboutPageMotto::factory()->create([
            'title_en' => 'Legacy T',
            'title_ne' => 'पुरानो',
            'description_en' => 'Legacy D',
            'description_ne' => 'पुरानो विवरण',
        ]);

        $this->assertSame('Legacy T', $motto->title_en);
        $this->assertSame(['en' => 'Legacy T', 'ne' => 'पुरानो'], $motto->translations('title'));

        $fresh = $motto->fresh();
        $this->assertSame('Legacy T', $fresh->title_en);
        $this->assertSame('पुरानो विवरण', $fresh->description_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $motto = $this->makeMotto([
            'title' => ['en' => 'English T', 'ne' => 'नेपाली'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $motto->localized('title'));
        $this->assertSame('Only EN', $motto->localized('description'));

        App::setLocale('en');
        $this->assertSame('English T', $motto->localized('title'));
        $this->assertSame('नेपाली', $motto->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $motto = $this->makeMotto([
            'title' => ['en' => 'T', 'ne' => 'ne'],
            'description' => ['en' => 'D'],
        ]);

        $this->assertNull($motto->fresh()->title_ko);

        $motto->setTranslations('title', ['ko' => '제목'])->save();

        $this->assertSame('제목', $motto->fresh()->title_ko);
        $this->assertSame('T', $motto->fresh()->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'about_page_mottoes'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_repository_serialization_identical_for_en_and_ne(): void
    {
        $page = AboutPage::factory()->create(['is_published' => true]);
        AboutPageMotto::factory()->create([
            'about_page_id' => $page->id,
            'title_en' => 'API T EN',
            'title_ne' => 'एपीआई शीर्षक',
            'description_en' => 'API D EN',
            'description_ne' => 'एपीआई विवरण',
            'is_active' => true,
        ]);

        $en = StaticPageRepository::about('en');
        $this->assertSame('API T EN', $en['mottos'][0]['title']);
        $this->assertSame('API D EN', $en['mottos'][0]['description']);

        $ne = StaticPageRepository::about('ne');
        $this->assertSame('एपीआई शीर्षक', $ne['mottos'][0]['title']);
        $this->assertSame('एपीआई विवरण', $ne['mottos'][0]['description']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $motto = AboutPageMotto::factory()->create(['title_en' => 'Original', 'title_ne' => 'मूल']);

        $hydrated = AboutPageMotto::query()->findOrFail($motto->id);
        $this->assertSame('Original', $hydrated->title_en);

        $hydrated->setTranslations('title', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->title_en);
        $this->assertSame('मूल', $hydrated->title_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->title_en);
        $this->assertSame('Updated', $hydrated->fresh()->title_en);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $motto = AboutPageMotto::factory()->create(['title_en' => 'Serialize me']);

        $array = $motto->fresh()->toArray();
        foreach (['title', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);

        $this->assertStringNotContainsString('"title":', $motto->fresh()->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeMotto([
            'title' => ['ne' => 'शीर्षक मात्र'],
            'description' => ['en' => 'has description'],
        ]);
    }
}
