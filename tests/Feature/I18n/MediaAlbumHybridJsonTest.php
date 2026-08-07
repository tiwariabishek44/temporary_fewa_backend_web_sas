<?php

namespace Tests\Feature\I18n;

use App\Models\MediaAlbum;
use App\Services\PublicSite\MediaGallery;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `media_albums` model.
 * Bases: title (VARCHAR 255, title_en NOT NULL), description (TEXT, both NULL).
 */
class MediaAlbumHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $album = MediaAlbum::factory()->create([
            'title' => ['en' => 'Gallery', 'ne' => 'ग्यालरी', 'ko' => '갤러리'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
        ]);

        $this->assertDatabaseHas('media_albums', [
            'id' => $album->id,
            'title_en' => 'Gallery',
            'title_ne' => 'ग्यालरी',
            'title_ko' => '갤러리',
            'description_en' => 'Desc EN',
            'description_ne' => 'विवरण',
        ]);

        $fresh = $album->fresh();
        $this->assertSame('Gallery', $fresh->title_en);
        $this->assertSame('ग्यालरी', $fresh->title_ne);
        $this->assertSame('갤러리', $fresh->title_ko);
        $this->assertNull($fresh->description_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $album = MediaAlbum::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'description_ne' => 'विवरण ने',
        ]);

        $this->assertSame('Legacy Title', $album->title_en);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $album->translations('title'));

        $fresh = $album->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('विवरण ने', $fresh->description_ne);
    }

    public function test_localized_helpers_resolve_locale_with_fallback(): void
    {
        $album = MediaAlbum::factory()->create([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $album->localized('title'));
        $this->assertSame('नेपाली', $album->localizedTitle('ne'));
        $this->assertSame('Only EN', $album->localizedDescription('ne'));

        App::setLocale('en');
        $this->assertSame('English Title', $album->localizedTitle('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $album = MediaAlbum::factory()->create([
            'title' => ['en' => 'T', 'ne' => 'ने'],
        ]);

        $this->assertNull($album->fresh()->title_ko);

        $album->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $album->fresh()->title_ko);
        $this->assertSame('T', $album->fresh()->title_en);
        $this->assertSame('ने', $album->fresh()->title_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'media_albums'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $album = MediaAlbum::factory()->create(['title_en' => 'Serialize me']);

        $array = $album->fresh()->toArray();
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

        MediaAlbum::create(['title' => ['ne' => 'शीर्षक मात्र']]);
    }

    public function test_api_serialization_identical_for_en_and_ne(): void
    {
        $album = MediaAlbum::factory()->published()->create([
            'title_en' => 'API Title EN',
            'title_ne' => 'एपीआई शीर्षक',
            'description_en' => 'API description',
            'description_ne' => 'एपीआई विवरण',
        ]);

        $gallery = app(MediaGallery::class);

        $en = $gallery->albumDetail($album->fresh(), 'en', includeAllLocales: true);
        $this->assertSame('API Title EN', $en['title']);
        $this->assertSame('API description', $en['description']);
        $this->assertSame('API Title EN', $en['title_all_locales']['en']);
        $this->assertSame('एपीआई शीर्षक', $en['title_all_locales']['ne']);

        $ne = $gallery->albumDetail($album->fresh(), 'ne');
        $this->assertSame('एपीआई शीर्षक', $ne['title']);
        $this->assertSame('एपीआई विवरण', $ne['description']);
    }
}
