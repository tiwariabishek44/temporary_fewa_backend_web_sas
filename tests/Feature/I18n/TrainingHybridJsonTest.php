<?php

namespace Tests\Feature\I18n;

use App\Models\Training;
use App\Models\TrainingCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `trainings` (bases: title, summary,
 * description). Mirrors the `news` pilot test.
 */
class TrainingHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeTraining(array $overrides = []): Training
    {
        $categoryId = TrainingCategory::factory()->create()->id;

        return Training::create(array_merge([
            'training_category_id' => $categoryId,
            'title' => ['en' => 'Hello', 'ne' => 'नमस्ते', 'ko' => '안녕'],
            'summary' => ['en' => 'Sum EN', 'ne' => 'सारांश'],
            'description' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
            'slug' => 'hello-'.Str::random(6),
            'access_tier' => Training::TIER_MEMBER,
            'is_published' => true,
            'published_at' => now(),
        ], $overrides));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $training = $this->makeTraining();

        $this->assertDatabaseHas('trainings', [
            'id' => $training->id,
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'title_ko' => '안녕',
            'summary_en' => 'Sum EN',
            'description_en' => '<p>Body</p>',
        ]);

        $fresh = $training->fresh();
        $this->assertSame('Hello', $fresh->title_en);
        $this->assertSame('नमस्ते', $fresh->title_ne);
        $this->assertSame('안녕', $fresh->title_ko);
        $this->assertSame('Sum EN', $fresh->summary_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $training = Training::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'summary_ne' => 'सारांश ने',
        ]);

        $this->assertSame('Legacy Title', $training->title_en);
        $this->assertSame('पुरानो', $training->title_ne);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $training->translations('title'));

        $fresh = $training->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('सारांश ने', $fresh->summary_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $training = $this->makeTraining([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'summary' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $training->localized('title'));
        $this->assertSame('Only EN', $training->localized('summary'));

        App::setLocale('en');
        $this->assertSame('English Title', $training->localized('title'));
        $this->assertSame('नेपाली', $training->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $training = $this->makeTraining(['title' => ['en' => 'T', 'ne' => 'ne']]);

        $this->assertNull($training->fresh()->title_ko);

        $training->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $training->fresh()->title_ko);
        $this->assertSame('T', $training->fresh()->title_en);
        $this->assertSame('ne', $training->fresh()->title_ne);
    }

    public function test_generated_columns_are_real_queryable_columns(): void
    {
        $training = $this->makeTraining(['title' => ['en' => 'Findable', 'ne' => 'खोज्न']]);

        // The generated column is a real column: a WHERE on it resolves the row.
        $this->assertTrue(
            Training::query()->where('title_en', 'Findable')->whereKey($training->id)->exists()
        );
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'trainings'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'title_en', 'title_ne', 'title_ko',
            'summary_en', 'summary_ne', 'summary_ko',
            'description_en', 'description_ne', 'description_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_localized_read_surface_identical_for_en_and_ne(): void
    {
        $training = $this->makeTraining([
            'title' => ['en' => 'API Title EN', 'ne' => 'एपीआई शीर्षक'],
            'summary' => ['en' => 'API summary', 'ne' => 'एपीआई सारांश'],
            'description' => ['en' => '<p>EN body</p>', 'ne' => '<p>ने body</p>'],
        ])->fresh();

        $this->assertSame('API Title EN', $training->localizedTitle('en'));
        $this->assertSame('API summary', $training->localizedSummary('en'));
        $this->assertSame('<p>EN body</p>', $training->localizedDescription('en'));

        $this->assertSame('एपीआई शीर्षक', $training->localizedTitle('ne'));
        $this->assertSame('एपीआई सारांश', $training->localizedSummary('ne'));
        $this->assertSame('<p>ने body</p>', $training->localizedDescription('ne'));
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $training = $this->makeTraining(['title' => ['en' => 'Original', 'ne' => 'मूल']]);

        $hydrated = Training::query()->findOrFail($training->id);
        $this->assertSame('Original', $hydrated->title_en);

        $hydrated->setTranslations('title', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->title_en);
        $this->assertSame('मूल', $hydrated->title_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->title_en);
        $this->assertSame('Updated', $hydrated->fresh()->title_en);
    }

    public function test_json_bases_absent_from_array_serialization(): void
    {
        $training = $this->makeTraining()->fresh();

        $array = $training->toArray();
        foreach (['title', 'summary', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Hello', $array['title_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeTraining(['title' => ['ne' => 'शीर्षक मात्र']]);
    }
}
