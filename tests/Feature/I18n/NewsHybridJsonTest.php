<?php

namespace Tests\Feature\I18n;

use App\Models\News;
use App\Services\PublicSite\Newsroom;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 pilot — hybrid JSON content storage on the `news` model.
 *
 * Proves: JSON canonical + STORED generated `_en`/`_ne`/`_ko` columns, legacy
 * suffix writes still work (back-compat), the trait resolver + fallback, KO
 * surfacing, indexed generated columns, and byte-identical en/ne API output.
 */
class NewsHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $news = News::create([
            'title' => ['en' => 'Hello', 'ne' => 'नमस्ते', 'ko' => '안녕'],
            'summary' => ['en' => 'Sum EN', 'ne' => 'सारांश'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
            'slug' => 'hello-'.Str::random(6),
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        // Generated columns are materialised in the DB from the JSON.
        $this->assertDatabaseHas('news', [
            'id' => $news->id,
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'title_ko' => '안녕',
            'summary_en' => 'Sum EN',
            'body_en' => '<p>Body</p>',
        ]);

        // Direct suffix read after reload hits the real generated column.
        $fresh = $news->fresh();
        $this->assertSame('Hello', $fresh->title_en);
        $this->assertSame('नमस्ते', $fresh->title_ne);
        $this->assertSame('안녕', $fresh->title_ko);
        $this->assertSame('Sum EN', $fresh->summary_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        // Factories/older code still write `_en`/`_ne` directly — the trait
        // routes those into the canonical JSON base so nothing errors.
        $news = News::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'summary_ne' => 'सारांश ने',
        ]);

        // In-memory read works even before reload (derived from JSON base).
        $this->assertSame('Legacy Title', $news->title_en);
        $this->assertSame('पुरानो', $news->title_ne);

        // Canonical JSON was built from the suffix writes.
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $news->translations('title'));

        // And the DB generated columns reflect it after reload.
        $fresh = $news->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('सारांश ने', $fresh->summary_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $news = News::create([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'summary' => ['en' => 'Only EN'],
            'body' => ['en' => 'B'],
            'slug' => 'loc-'.Str::random(6),
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $news->localized('title'));
        // summary has no `ne` -> falls back to `en`.
        $this->assertSame('Only EN', $news->localized('summary'));

        App::setLocale('en');
        $this->assertSame('English Title', $news->localized('title'));

        // Explicit locale argument overrides app locale.
        $this->assertSame('नेपाली', $news->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $news = News::create([
            'title' => ['en' => 'T', 'ne' => 'ne'],
            'summary' => ['en' => 'S'],
            'body' => ['en' => 'B'],
            'slug' => 'ko-'.Str::random(6),
        ]);

        $this->assertNull($news->fresh()->title_ko);

        $news->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $news->fresh()->title_ko);
        // en/ne untouched by the partial KO merge.
        $this->assertSame('T', $news->fresh()->title_en);
        $this->assertSame('ne', $news->fresh()->title_ne);
    }

    public function test_generated_columns_are_indexed_and_used(): void
    {
        // Index existence: proves the generated column is a real indexed column.
        $indexes = collect(DB::select("SHOW INDEX FROM news WHERE Key_name = 'news_title_en_idx'"));
        $this->assertTrue($indexes->isNotEmpty(), 'news_title_en_idx should exist on the generated title_en column');

        // Seed enough rows that the planner prefers the index over a scan.
        foreach (range(1, 300) as $i) {
            News::create([
                'title' => ['en' => ($i % 5 === 0 ? 'Kathmandu' : 'Other').' headline '.$i],
                'summary' => ['en' => 'S'.$i],
                'body' => ['en' => 'B'.$i],
                'slug' => 'idx-'.$i,
                'publish_status' => 'published',
                'published_at' => now(),
            ]);
        }

        $plan = collect(DB::select("EXPLAIN FORMAT=TREE SELECT id FROM news WHERE title_en LIKE 'Kathmandu%'"))
            ->map(fn ($r) => (array) $r)
            ->flatMap(fn ($r) => array_values($r))
            ->implode(' ');

        $this->assertStringContainsString('news_title_en_idx', $plan, "EXPLAIN should use the index; got: {$plan}");
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'news'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'summary_en', 'summary_ne', 'summary_ko', 'body_en', 'body_ne', 'body_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_api_serialization_identical_for_en_and_ne(): void
    {
        // Newsroom::detail() is the exact payload the /api/v1/news/{news}
        // controller returns (it only wraps it in the envelope). Testing it
        // directly proves read/API content parity without depending on the
        // cms_pages module gate (not enabled in the isolated central test DB).
        $news = News::factory()->published()->create([
            'title_en' => 'API Title EN',
            'title_ne' => 'एपीआई शीर्षक',
            'summary_en' => 'API summary',
            'summary_ne' => 'एपीआई सारांश',
            'body_en' => '<p>EN body</p>',
            'body_ne' => '<p>ने body</p>',
            'slug' => 'api-parity',
        ]);

        $newsroom = app(Newsroom::class);

        $en = $newsroom->detail($news->fresh(), 'en');
        $this->assertSame('API Title EN', $en['title']);
        $this->assertSame('API summary', $en['summary']);
        $this->assertSame('<p>EN body</p>', $en['body']);

        $ne = $newsroom->detail($news->fresh(), 'ne');
        $this->assertSame('एपीआई शीर्षक', $ne['title']);
        $this->assertSame('एपीआई सारांश', $ne['summary']);
        $this->assertSame('<p>ने body</p>', $ne['body']);

        // include_all_locales still emits the en/ne keys the Flutter apps parse,
        // sourced from the generated columns.
        $all = $newsroom->detail($news->fresh(), 'en', includeAllLocales: true);
        $this->assertSame('API Title EN', $all['title_all_locales']['en']);
        $this->assertSame('एपीआई शीर्षक', $all['title_all_locales']['ne']);
    }

    /** FIX 1: a hydrated model reflects a mutation in $model->title_en BEFORE save. */
    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $news = News::factory()->create(['title_en' => 'Original', 'title_ne' => 'मूल']);

        // Re-hydrate from the DB so the generated column holds the OLD value.
        $hydrated = News::query()->findOrFail($news->id);
        $this->assertSame('Original', $hydrated->title_en);

        // Mutate the JSON without saving. The stale generated column must NOT win.
        $hydrated->setTranslations('title', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->title_en, 'in-request read must reflect the dirty JSON');
        $this->assertSame('मूल', $hydrated->title_ne, 'untouched locale preserved');

        // slug regen / listeners reading title_en mid-request now see the new value.
        $hydrated->save();

        // After save, the in-memory generated column is stale until refreshed.
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->title_en);
        // And it never tried to write the read-only generated column.
        $this->assertSame('Updated', $hydrated->fresh()->title_en);
    }

    /** FIX 2: the JSON bases are hidden from wholesale serialization. */
    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $news = News::factory()->create(['title_en' => 'Serialize me']);

        $array = $news->fresh()->toArray();
        foreach (['title', 'summary', 'body'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        // The generated suffix columns still serialize (back-compat).
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);

        // Same for toJson().
        $this->assertStringNotContainsString('"title":', $news->fresh()->toJson());
    }

    /** FIX 5: a NOT NULL base without its required en value throws a clear error. */
    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        News::create([
            'title' => ['ne' => 'शीर्षक मात्र'], // no 'en' for the NOT NULL title base
            'summary' => ['en' => 'S'],
            'body' => ['en' => 'B'],
            'slug' => 'no-en-'.Str::random(6),
        ]);
    }
}
