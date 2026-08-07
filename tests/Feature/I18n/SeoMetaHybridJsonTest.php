<?php

namespace Tests\Feature\I18n;

use App\Models\SeoMeta;
use App\Support\Seo\SeoHelper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `seo_meta` model (fan-out, Batch D —
 * CMS singletons, PROSE FIELDS ONLY). Bases: meta_title, meta_description,
 * meta_keywords, og_title, og_description, twitter_title, twitter_description
 * (all nullable). `og_locale_en`/`og_locale_ne` are structural constants and
 * deliberately stay PLAIN columns.
 */
class SeoMetaHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private array $proseBases = [
        'meta_title', 'meta_description', 'meta_keywords',
        'og_title', 'og_description', 'twitter_title', 'twitter_description',
    ];

    private function makeMeta(array $attributes = []): SeoMeta
    {
        return SeoMeta::create(array_merge([
            'metable_type' => '',
            'metable_id' => 0,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $meta = $this->makeMeta([
            'meta_title' => ['en' => 'Title EN', 'ne' => 'शीर्षक', 'ko' => '제목'],
            'meta_description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
        ]);

        $this->assertDatabaseHas('seo_meta', [
            'id' => $meta->id,
            'meta_title_en' => 'Title EN',
            'meta_title_ne' => 'शीर्षक',
            'meta_title_ko' => '제목',
            'meta_description_en' => 'Desc EN',
            'meta_description_ne' => 'विवरण',
        ]);

        $fresh = $meta->fresh();
        $this->assertSame('Title EN', $fresh->meta_title_en);
        $this->assertSame('제목', $fresh->meta_title_ko);
        $this->assertSame('विवरण', $fresh->meta_description_ne);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $meta = $this->makeMeta([
            'meta_title_en' => 'Legacy T',
            'meta_title_ne' => 'पुरानो',
            'og_title_en' => 'OG Legacy',
        ]);

        $this->assertSame('Legacy T', $meta->meta_title_en);
        $this->assertSame(['en' => 'Legacy T', 'ne' => 'पुरानो'], $meta->translations('meta_title'));

        $fresh = $meta->fresh();
        $this->assertSame('Legacy T', $fresh->meta_title_en);
        $this->assertSame('OG Legacy', $fresh->og_title_en);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $meta = $this->makeMeta([
            'meta_title' => ['en' => 'English T', 'ne' => 'नेपाली'],
            'og_title' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $meta->localized('meta_title'));
        $this->assertSame('Only EN', $meta->localized('og_title'));

        App::setLocale('en');
        $this->assertSame('English T', $meta->localized('meta_title'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $meta = $this->makeMeta(['meta_title' => ['en' => 'T']]);

        $this->assertNull($meta->fresh()->meta_title_ko);

        $meta->setTranslations('meta_title', ['ko' => '제목'])->save();

        $this->assertSame('제목', $meta->fresh()->meta_title_ko);
        $this->assertSame('T', $meta->fresh()->meta_title_en);
    }

    public function test_null_secondary_locale_extracts_to_sql_null_not_literal_null(): void
    {
        $meta = $this->makeMeta(['meta_title' => ['en' => 'EN only']]);

        $this->assertNull($meta->fresh()->meta_title_ne);
        $this->assertNull($meta->fresh()->og_title_en);

        $raw = DB::table('seo_meta')->where('id', $meta->id)->value('meta_title_ne');
        $this->assertNull($raw);
        $this->assertNotSame('null', $raw);
    }

    public function test_migration_produced_generated_columns_for_prose_only(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seo_meta'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ($this->proseBases as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $col = "{$base}_{$locale}";
                $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
                $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
            }
        }
    }

    public function test_og_locale_stays_a_plain_structural_column(): void
    {
        $columns = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seo_meta'
               AND COLUMN_NAME IN ('og_locale_en', 'og_locale_ne')"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        $this->assertArrayHasKey('og_locale_en', $columns->toArray());
        $this->assertArrayHasKey('og_locale_ne', $columns->toArray());
        $this->assertStringNotContainsString('GENERATED', strtoupper((string) $columns['og_locale_en']));
        $this->assertStringNotContainsString('GENERATED', strtoupper((string) $columns['og_locale_ne']));

        // The structural defaults survive round-trip unchanged.
        $meta = $this->makeMeta(['meta_title' => ['en' => 'T']]);
        $this->assertSame('en_US', $meta->fresh()->og_locale_en);
        $this->assertSame('ne_NP', $meta->fresh()->og_locale_ne);
    }

    public function test_seo_renderer_identical_for_en_and_ne(): void
    {
        $this->makeMeta([
            'route_name' => 'public.custom-seo-test',
            'meta_title' => ['en' => 'Meta EN', 'ne' => 'मेटा'],
            'meta_description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
            'og_title' => ['en' => 'OG EN', 'ne' => 'ओजी'],
        ]);

        $en = SeoHelper::forRoute('public.custom-seo-test', 'en');
        $this->assertSame('Meta EN', $en['meta_title']);
        $this->assertSame('Desc EN', $en['meta_description']);
        $this->assertSame('OG EN', $en['og_title']);
        $this->assertSame('en_US', $en['og_locale']);

        $ne = SeoHelper::forRoute('public.custom-seo-test', 'ne');
        $this->assertSame('मेटा', $ne['meta_title']);
        $this->assertSame('विवरण', $ne['meta_description']);
        $this->assertSame('ओजी', $ne['og_title']);
        $this->assertSame('ne_NP', $ne['og_locale']);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $meta = $this->makeMeta(['meta_title' => ['en' => 'Serialize me']])->fresh();

        $array = $meta->toArray();
        foreach ($this->proseBases as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('meta_title_en', $array);
        $this->assertSame('Serialize me', $array['meta_title_en']);
        // The structural column is still present and plain.
        $this->assertArrayHasKey('og_locale_en', $array);

        $this->assertStringNotContainsString('"meta_title":', $meta->toJson());
    }

    public function test_nullable_prose_base_saves_with_only_secondary_locale(): void
    {
        // No prose base is NOT NULL, so a ne-only meta_title must save cleanly.
        $meta = $this->makeMeta(['meta_title' => ['ne' => 'नेपाली मात्र']]);

        $this->assertNull($meta->fresh()->meta_title_en);
        $this->assertSame('नेपाली मात्र', $meta->fresh()->meta_title_ne);
    }
}
