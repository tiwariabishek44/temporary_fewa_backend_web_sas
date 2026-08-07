<?php

namespace Tests\Feature\I18n;

use App\Models\PressRelease;
use App\Services\PublicSite\PressRoom;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `press_releases` model (fan-out,
 * Batch A). Bases: title, summary, body, source_organization. Mirrors
 * NewsHybridJsonTest. No index existed on any translatable suffix column, so
 * there is no index/EXPLAIN assertion.
 */
class PressReleaseHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makePressRelease(array $attributes = []): PressRelease
    {
        return PressRelease::create(array_merge([
            'slug' => 'pr-'.Str::random(8),
            'publish_status' => 'draft',
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $pr = $this->makePressRelease([
            'title' => ['en' => 'Hello', 'ne' => 'नमस्ते', 'ko' => '안녕'],
            'summary' => ['en' => 'Sum EN', 'ne' => 'सारांश'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
            'source_organization' => ['en' => 'Gov Office', 'ne' => 'सरकारी', 'ko' => '정부'],
        ]);

        $this->assertDatabaseHas('press_releases', [
            'id' => $pr->id,
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'title_ko' => '안녕',
            'summary_en' => 'Sum EN',
            'body_en' => '<p>Body</p>',
            'source_organization_en' => 'Gov Office',
            'source_organization_ko' => '정부',
        ]);

        $fresh = $pr->fresh();
        $this->assertSame('Hello', $fresh->title_en);
        $this->assertSame('नमस्ते', $fresh->title_ne);
        $this->assertSame('안녕', $fresh->title_ko);
        $this->assertSame('Gov Office', $fresh->source_organization_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $pr = PressRelease::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'source_organization_ne' => 'स्रोत ने',
        ]);

        $this->assertSame('Legacy Title', $pr->title_en);
        $this->assertSame('पुरानो', $pr->title_ne);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $pr->translations('title'));

        $fresh = $pr->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('स्रोत ने', $fresh->source_organization_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $pr = $this->makePressRelease([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'summary' => ['en' => 'Only EN'],
            'body' => ['en' => 'B'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $pr->localized('title'));
        $this->assertSame('Only EN', $pr->localized('summary'));

        App::setLocale('en');
        $this->assertSame('English Title', $pr->localized('title'));
        $this->assertSame('नेपाली', $pr->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $pr = $this->makePressRelease([
            'title' => ['en' => 'T', 'ne' => 'ne'],
        ]);

        $this->assertNull($pr->fresh()->title_ko);

        $pr->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $pr->fresh()->title_ko);
        $this->assertSame('T', $pr->fresh()->title_en);
        $this->assertSame('ne', $pr->fresh()->title_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'press_releases'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        $expected = [];
        foreach (['title', 'summary', 'body', 'source_organization'] as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $expected[] = "{$base}_{$locale}";
            }
        }

        foreach ($expected as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_api_serialization_identical_for_en_and_ne(): void
    {
        $pr = PressRelease::factory()->published()->create([
            'title_en' => 'API Title EN',
            'title_ne' => 'एपीआई शीर्षक',
            'summary_en' => 'API summary',
            'summary_ne' => 'एपीआई सारांश',
            'body_en' => '<p>EN body</p>',
            'body_ne' => '<p>ने body</p>',
            'source_organization_en' => 'Source EN',
            'source_organization_ne' => 'स्रोत',
        ]);

        $room = app(PressRoom::class);

        $en = $room->detail($pr->fresh(), 'en');
        $this->assertSame('API Title EN', $en['title']);
        $this->assertSame('API summary', $en['summary']);
        $this->assertSame('<p>EN body</p>', $en['body']);
        $this->assertSame('Source EN', $en['source_organization']);

        $ne = $room->detail($pr->fresh(), 'ne');
        $this->assertSame('एपीआई शीर्षक', $ne['title']);
        $this->assertSame('एपीआई सारांश', $ne['summary']);
        $this->assertSame('<p>ने body</p>', $ne['body']);
        $this->assertSame('स्रोत', $ne['source_organization']);

        $all = $room->detail($pr->fresh(), 'en', includeAllLocales: true);
        $this->assertSame('API Title EN', $all['title_all_locales']['en']);
        $this->assertSame('एपीआई शीर्षक', $all['title_all_locales']['ne']);
        $this->assertSame('Source EN', $all['source_organization_all_locales']['en']);
        $this->assertSame('स्रोत', $all['source_organization_all_locales']['ne']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $pr = PressRelease::factory()->create(['title_en' => 'Original', 'title_ne' => 'मूल']);

        $hydrated = PressRelease::query()->findOrFail($pr->id);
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
        $pr = PressRelease::factory()->create(['title_en' => 'Serialize me']);

        $array = $pr->fresh()->toArray();
        foreach (['title', 'summary', 'body', 'source_organization'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);

        $this->assertStringNotContainsString('"title":', $pr->fresh()->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makePressRelease([
            'title' => ['ne' => 'शीर्षक मात्र'],
        ]);
    }
}
