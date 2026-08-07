<?php

namespace Tests\Feature\I18n;

use App\Http\Resources\ActivityResource;
use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `activities` model (Batch B4).
 * Bases: title (VARCHAR 200, title_en NOT NULL), description (LONGTEXT, both NULL).
 */
class ActivityHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $activity = Activity::factory()->create([
            'title' => ['en' => 'Health Camp', 'ne' => 'स्वास्थ्य शिविर', 'ko' => '건강 캠프'],
            'description' => ['en' => 'Free checkups', 'ne' => 'निःशुल्क जाँच'],
        ]);

        $this->assertDatabaseHas('activities', [
            'id' => $activity->id,
            'title_en' => 'Health Camp',
            'title_ne' => 'स्वास्थ्य शिविर',
            'title_ko' => '건강 캠프',
            'description_en' => 'Free checkups',
            'description_ne' => 'निःशुल्क जाँच',
        ]);

        $fresh = $activity->fresh();
        $this->assertSame('Health Camp', $fresh->title_en);
        $this->assertSame('건강 캠프', $fresh->title_ko);
        $this->assertNull($fresh->description_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $activity = Activity::factory()->create([
            'title_en' => 'Legacy Activity',
            'title_ne' => 'पुरानो',
            'description_ne' => 'विवरण ने',
        ]);

        $this->assertSame(['en' => 'Legacy Activity', 'ne' => 'पुरानो'], $activity->translations('title'));

        $fresh = $activity->fresh();
        $this->assertSame('Legacy Activity', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('विवरण ने', $fresh->description_ne);
    }

    public function test_localized_helpers_resolve_locale_with_fallback(): void
    {
        $activity = Activity::factory()->create([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $activity->localizedTitle('ne'));
        $this->assertSame('Only EN', $activity->localizedDescription('ne'));

        App::setLocale('en');
        $this->assertSame('English Title', $activity->localizedTitle('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $activity = Activity::factory()->create([
            'title' => ['en' => 'T', 'ne' => 'ने'],
        ]);

        $this->assertNull($activity->fresh()->title_ko);

        $activity->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $activity->fresh()->title_ko);
        $this->assertSame('T', $activity->fresh()->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'activities'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $activity = Activity::factory()->create(['title_en' => 'Serialize me']);

        $array = $activity->fresh()->toArray();
        foreach (['title', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        Activity::factory()->create(['title' => ['ne' => 'शीर्षक मात्र']]);
    }

    public function test_api_resource_identical_for_en_and_ne(): void
    {
        $activity = Activity::factory()->create([
            'title_en' => 'API Title EN',
            'title_ne' => 'एपीआई शीर्षक',
            'description_en' => 'API description',
            'description_ne' => 'एपीआई विवरण',
        ])->fresh();

        $en = (new ActivityResource($activity))->toArray(Request::create('/', 'GET', ['lang' => 'en']));
        $this->assertSame('API Title EN', $en['title']);
        $this->assertSame('API Title EN', $en['title_en']);
        $this->assertSame('एपीआई शीर्षक', $en['title_ne']);
        $this->assertSame('API description', $en['description']);

        $ne = (new ActivityResource($activity))->toArray(Request::create('/', 'GET', ['lang' => 'ne']));
        $this->assertSame('एपीआई शीर्षक', $ne['title']);
        $this->assertSame('एपीआई विवरण', $ne['description']);
        // The raw suffix keys are byte-identical regardless of requested locale.
        $this->assertSame($en['title_en'], $ne['title_en']);
        $this->assertSame($en['title_ne'], $ne['title_ne']);
    }
}
