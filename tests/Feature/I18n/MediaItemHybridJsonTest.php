<?php

namespace Tests\Feature\I18n;

use App\Models\MediaItem;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `media_items` model (child of media_albums,
 * Batch B4). Bases: title (VARCHAR 255, both NULL), caption (TEXT, both NULL).
 * No NOT NULL base — media items may be untitled/uncaptioned.
 */
class MediaItemHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $item = MediaItem::factory()->create([
            'title' => ['en' => 'Photo', 'ne' => 'फोटो', 'ko' => '사진'],
            'caption' => ['en' => 'Cap EN', 'ne' => 'क्याप्सन'],
        ]);

        $this->assertDatabaseHas('media_items', [
            'id' => $item->id,
            'title_en' => 'Photo',
            'title_ne' => 'फोटो',
            'title_ko' => '사진',
            'caption_en' => 'Cap EN',
            'caption_ne' => 'क्याप्सन',
        ]);

        $fresh = $item->fresh();
        $this->assertSame('Photo', $fresh->title_en);
        $this->assertSame('사진', $fresh->title_ko);
        $this->assertNull($fresh->caption_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        // Mirrors the parent MediaAlbum: the AlbumForm item modal writes
        // `$item->title_en = ...` through the model — routed into JSON.
        $item = MediaItem::factory()->create([
            'title_en' => 'Legacy Photo',
            'title_ne' => 'पुरानो',
            'caption_ne' => 'क्याप्सन ने',
        ]);

        $this->assertSame(['en' => 'Legacy Photo', 'ne' => 'पुरानो'], $item->translations('title'));

        $fresh = $item->fresh();
        $this->assertSame('Legacy Photo', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('क्याप्सन ने', $fresh->caption_ne);
    }

    public function test_localized_helpers_resolve_locale_with_fallback(): void
    {
        $item = MediaItem::factory()->create([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'caption' => ['en' => 'Only EN'],
        ]);

        $this->assertSame('नेपाली', $item->localizedTitle('ne'));
        $this->assertSame('English Title', $item->localizedTitle('en'));
        $this->assertSame('Only EN', $item->localizedCaption('ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $item = MediaItem::factory()->create([
            'title' => ['en' => 'T', 'ne' => 'ने'],
        ]);

        $this->assertNull($item->fresh()->title_ko);

        $item->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $item->fresh()->title_ko);
        $this->assertSame('T', $item->fresh()->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'media_items'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'caption_en', 'caption_ne', 'caption_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $item = MediaItem::factory()->create(['title_en' => 'Serialize me']);

        $array = $item->fresh()->toArray();
        foreach (['title', 'caption'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }
}
