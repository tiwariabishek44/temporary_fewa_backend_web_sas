<?php

namespace Tests\Feature\I18n;

use App\Models\FrCampaign;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `fr_campaigns` (bases: title, summary,
 * body). Mirrors the `news` pilot test. `FrCampaign` has no factory, so rows
 * are created directly via the model.
 */
class FrCampaignHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeCampaign(array $overrides = []): FrCampaign
    {
        return FrCampaign::create(array_merge([
            'title' => ['en' => 'Hello', 'ne' => 'नमस्ते', 'ko' => '안녕'],
            'summary' => ['en' => 'Sum EN', 'ne' => 'सारांश'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
            'slug' => 'hello-'.Str::random(6),
            'min_donation_npr' => 100,
            'status' => FrCampaign::STATUS_ACTIVE,
            'published_at' => now(),
        ], $overrides));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $campaign = $this->makeCampaign();

        $this->assertDatabaseHas('fr_campaigns', [
            'id' => $campaign->id,
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'title_ko' => '안녕',
            'summary_en' => 'Sum EN',
            'body_en' => '<p>Body</p>',
        ]);

        $fresh = $campaign->fresh();
        $this->assertSame('Hello', $fresh->title_en);
        $this->assertSame('नमस्ते', $fresh->title_ne);
        $this->assertSame('안녕', $fresh->title_ko);
        $this->assertSame('Sum EN', $fresh->summary_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $campaign = FrCampaign::create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'summary_ne' => 'सारांश ने',
            'slug' => 'legacy-'.Str::random(6),
            'min_donation_npr' => 100,
            'status' => FrCampaign::STATUS_DRAFT,
        ]);

        $this->assertSame('Legacy Title', $campaign->title_en);
        $this->assertSame('पुरानो', $campaign->title_ne);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $campaign->translations('title'));

        $fresh = $campaign->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('सारांश ने', $fresh->summary_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $campaign = $this->makeCampaign([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'summary' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $campaign->localized('title'));
        $this->assertSame('Only EN', $campaign->localized('summary'));

        App::setLocale('en');
        $this->assertSame('English Title', $campaign->localized('title'));
        $this->assertSame('नेपाली', $campaign->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $campaign = $this->makeCampaign(['title' => ['en' => 'T', 'ne' => 'ne']]);

        $this->assertNull($campaign->fresh()->title_ko);

        $campaign->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $campaign->fresh()->title_ko);
        $this->assertSame('T', $campaign->fresh()->title_en);
        $this->assertSame('ne', $campaign->fresh()->title_ne);
    }

    public function test_generated_columns_are_real_queryable_columns(): void
    {
        $campaign = $this->makeCampaign(['title' => ['en' => 'Findable', 'ne' => 'खोज्न']]);

        $this->assertTrue(
            FrCampaign::query()->where('title_en', 'Findable')->whereKey($campaign->id)->exists()
        );
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fr_campaigns'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'title_en', 'title_ne', 'title_ko',
            'summary_en', 'summary_ne', 'summary_ko',
            'body_en', 'body_ne', 'body_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_localized_read_surface_identical_for_en_and_ne(): void
    {
        $campaign = $this->makeCampaign([
            'title' => ['en' => 'API Title EN', 'ne' => 'एपीआई शीर्षक'],
            'summary' => ['en' => 'API summary', 'ne' => 'एपीआई सारांश'],
            'body' => ['en' => '<p>EN body</p>', 'ne' => '<p>ने body</p>'],
        ])->fresh();

        $this->assertSame('API Title EN', $campaign->localizedTitle('en'));
        $this->assertSame('API summary', $campaign->localizedSummary('en'));
        $this->assertSame('<p>EN body</p>', $campaign->localizedBody('en'));

        $this->assertSame('एपीआई शीर्षक', $campaign->localizedTitle('ne'));
        $this->assertSame('एपीआई सारांश', $campaign->localizedSummary('ne'));
        $this->assertSame('<p>ने body</p>', $campaign->localizedBody('ne'));
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $campaign = $this->makeCampaign(['title' => ['en' => 'Original', 'ne' => 'मूल']]);

        $hydrated = FrCampaign::query()->findOrFail($campaign->id);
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
        $campaign = $this->makeCampaign()->fresh();

        $array = $campaign->toArray();
        foreach (['title', 'summary', 'body'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Hello', $array['title_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeCampaign(['title' => ['ne' => 'शीर्षक मात्र']]);
    }
}
