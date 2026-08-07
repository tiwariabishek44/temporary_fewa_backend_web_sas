<?php

namespace Tests\Feature\I18n;

use App\Models\Download;
use App\Services\PublicSite\DownloadCenter;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `downloads` model.
 * Bases: title (VARCHAR 200, title_en NOT NULL), description (TEXT, both NULL).
 */
class DownloadHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $download = Download::factory()->create([
            'title' => ['en' => 'Form 16', 'ne' => 'फारम १६', 'ko' => '양식'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
        ]);

        $this->assertDatabaseHas('downloads', [
            'id' => $download->id,
            'title_en' => 'Form 16',
            'title_ne' => 'फारम १६',
            'title_ko' => '양식',
            'description_en' => 'Desc EN',
            'description_ne' => 'विवरण',
        ]);

        $fresh = $download->fresh();
        $this->assertSame('Form 16', $fresh->title_en);
        $this->assertSame('फारम १६', $fresh->title_ne);
        $this->assertSame('양식', $fresh->title_ko);
        $this->assertNull($fresh->description_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $download = Download::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'description_ne' => 'विवरण ने',
        ]);

        $this->assertSame('Legacy Title', $download->title_en);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $download->translations('title'));

        $fresh = $download->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('विवरण ने', $fresh->description_ne);
    }

    public function test_localized_helpers_resolve_locale_with_fallback(): void
    {
        $download = Download::factory()->create([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $download->localized('title'));
        $this->assertSame('नेपाली', $download->localizedTitle('ne'));
        // description has no `ne` -> falls back to `en`.
        $this->assertSame('Only EN', $download->localized('description'));
        $this->assertSame('Only EN', $download->localizedDescription('ne'));

        App::setLocale('en');
        $this->assertSame('English Title', $download->localizedTitle('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $download = Download::factory()->create([
            'title' => ['en' => 'T', 'ne' => 'ने'],
        ]);

        $this->assertNull($download->fresh()->title_ko);

        $download->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $download->fresh()->title_ko);
        $this->assertSame('T', $download->fresh()->title_en);
        $this->assertSame('ने', $download->fresh()->title_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'downloads'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $download = Download::factory()->create(['title_en' => 'Serialize me']);

        $array = $download->fresh()->toArray();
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

        // The save-time guard throws before the INSERT, so no file_id is needed.
        Download::create(['title' => ['ne' => 'शीर्षक मात्र']]);
    }

    public function test_api_serialization_identical_for_en_and_ne(): void
    {
        Download::factory()->published()->create([
            'title_en' => 'API Title EN',
            'title_ne' => 'एपीआई शीर्षक',
            'description_en' => 'API description',
            'description_ne' => 'एपीआई विवरण',
        ]);

        $center = app(DownloadCenter::class);

        $en = collect($center->listLatest('en', 10))->firstWhere('title', 'API Title EN');
        $this->assertNotNull($en);
        $this->assertSame('API description', $en['description']);

        $ne = collect($center->listLatest('ne', 10))->firstWhere('title', 'एपीआई शीर्षक');
        $this->assertNotNull($ne);
        $this->assertSame('एपीआई विवरण', $ne['description']);
    }
}
