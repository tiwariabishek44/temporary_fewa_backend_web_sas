<?php

namespace Tests\Feature\I18n;

use App\Models\AboutPage;
use App\Support\Content\StaticPageRepository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `about_pages` CMS singleton (fan-out,
 * Batch D). Bases: banner_title, banner_subtitle, story_title, story_body,
 * story_image_alt. NOT NULL bases: banner_title, story_title, story_body.
 * No index existed on any translatable suffix column.
 */
class AboutPageHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makePage(array $attributes = []): AboutPage
    {
        return AboutPage::create(array_merge([
            'banner_title' => ['en' => 'About Us'],
            'story_title' => ['en' => 'Our Story'],
            'story_body' => ['en' => '<p>Body</p>'],
            'is_published' => true,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'About', 'ne' => 'बारेमा', 'ko' => '소개'],
            'story_body' => ['en' => 'Story EN', 'ne' => 'कथा'],
        ]);

        $this->assertDatabaseHas('about_pages', [
            'id' => $page->id,
            'banner_title_en' => 'About',
            'banner_title_ne' => 'बारेमा',
            'banner_title_ko' => '소개',
            'story_body_en' => 'Story EN',
            'story_body_ne' => 'कथा',
        ]);

        $fresh = $page->fresh();
        $this->assertSame('About', $fresh->banner_title_en);
        $this->assertSame('소개', $fresh->banner_title_ko);
        $this->assertSame('कथा', $fresh->story_body_ne);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $page = AboutPage::factory()->create([
            'banner_title_en' => 'Legacy T',
            'banner_title_ne' => 'पुरानो',
            'story_title_en' => 'Legacy S',
            'story_body_en' => 'Legacy B',
        ]);

        $this->assertSame('Legacy T', $page->banner_title_en);
        $this->assertSame(['en' => 'Legacy T', 'ne' => 'पुरानो'], $page->translations('banner_title'));

        $fresh = $page->fresh();
        $this->assertSame('Legacy T', $fresh->banner_title_en);
        $this->assertSame('पुरानो', $fresh->banner_title_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'English T', 'ne' => 'नेपाली'],
            'story_body' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $page->localized('banner_title'));
        $this->assertSame('Only EN', $page->localized('story_body'));

        App::setLocale('en');
        $this->assertSame('English T', $page->localized('banner_title'));
        $this->assertSame('नेपाली', $page->localized('banner_title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'T', 'ne' => 'ne'],
        ]);

        $this->assertNull($page->fresh()->banner_title_ko);

        $page->setTranslations('banner_title', ['ko' => '제목'])->save();

        $this->assertSame('제목', $page->fresh()->banner_title_ko);
        $this->assertSame('T', $page->fresh()->banner_title_en);
    }

    public function test_null_secondary_locale_extracts_to_sql_null_not_literal_null(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'EN only'],
        ]);

        // In-memory + hydrated read is SQL NULL, never the 4-char string 'null'.
        $this->assertNull($page->fresh()->banner_title_ne);
        $this->assertNull($page->fresh()->banner_title_ko);

        // Prove the generated column is genuinely SQL NULL at the DB layer.
        $raw = DB::table('about_pages')->where('id', $page->id)->value('banner_title_ne');
        $this->assertNull($raw);
        $this->assertNotSame('null', $raw);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'about_pages'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        $expected = [];
        foreach (['banner_title', 'banner_subtitle', 'story_title', 'story_body', 'story_image_alt'] as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $expected[] = "{$base}_{$locale}";
            }
        }

        foreach ($expected as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_repository_serialization_identical_for_en_and_ne(): void
    {
        $this->makePage([
            'is_published' => true,
            'banner_title' => ['en' => 'Banner EN', 'ne' => 'ब्यानर'],
            'story_title' => ['en' => 'Story EN', 'ne' => 'कथा शीर्षक'],
            'story_body' => ['en' => 'Body EN', 'ne' => 'कथा'],
        ]);

        $en = StaticPageRepository::about('en');
        $this->assertSame('Banner EN', $en['banner']['title']);
        $this->assertSame('Story EN', $en['story']['title']);
        $this->assertSame('Body EN', $en['story']['body']);

        $ne = StaticPageRepository::about('ne');
        $this->assertSame('ब्यानर', $ne['banner']['title']);
        $this->assertSame('कथा शीर्षक', $ne['story']['title']);
        $this->assertSame('कथा', $ne['story']['body']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $page = $this->makePage(['banner_title' => ['en' => 'Original', 'ne' => 'मूल']]);

        $hydrated = AboutPage::query()->findOrFail($page->id);
        $this->assertSame('Original', $hydrated->banner_title_en);

        $hydrated->setTranslations('banner_title', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->banner_title_en);
        $this->assertSame('मूल', $hydrated->banner_title_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->banner_title_en);
        $this->assertSame('Updated', $hydrated->fresh()->banner_title_en);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $page = $this->makePage()->fresh();

        $array = $page->toArray();
        foreach (['banner_title', 'banner_subtitle', 'story_title', 'story_body', 'story_image_alt'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('banner_title_en', $array);
        $this->assertSame('About Us', $array['banner_title_en']);

        $this->assertStringNotContainsString('"banner_title":', $page->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makePage([
            'banner_title' => ['ne' => 'नेपाली मात्र'],
        ]);
    }
}
