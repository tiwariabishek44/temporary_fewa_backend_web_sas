<?php

namespace Tests\Feature\I18n;

use App\Http\Resources\BannerResource;
use App\Models\Banner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `banners` model (Batch B4, app-slider SDUI).
 * Bases: title (VARCHAR 160, both NULL), alt_text (VARCHAR 160, both NULL).
 * No NOT NULL base — a banner may be image-only.
 */
class BannerHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $banner = Banner::factory()->create([
            'title' => ['en' => 'Slide', 'ne' => 'स्लाइड', 'ko' => '슬라이드'],
            'alt_text' => ['en' => 'Alt EN', 'ne' => 'वैकल्पिक'],
        ]);

        $this->assertDatabaseHas('banners', [
            'id' => $banner->id,
            'title_en' => 'Slide',
            'title_ne' => 'स्लाइड',
            'title_ko' => '슬라이드',
            'alt_text_en' => 'Alt EN',
            'alt_text_ne' => 'वैकल्पिक',
        ]);

        $fresh = $banner->fresh();
        $this->assertSame('Slide', $fresh->title_en);
        $this->assertSame('슬라이드', $fresh->title_ko);
        $this->assertNull($fresh->alt_text_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $banner = Banner::factory()->create([
            'title_en' => 'Legacy Slide',
            'title_ne' => 'पुरानो',
            'alt_text_ne' => 'वैकल्पिक ने',
        ]);

        $this->assertSame(['en' => 'Legacy Slide', 'ne' => 'पुरानो'], $banner->translations('title'));

        $fresh = $banner->fresh();
        $this->assertSame('Legacy Slide', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('वैकल्पिक ने', $fresh->alt_text_ne);
    }

    public function test_image_only_banner_allows_null_title(): void
    {
        // No NOT NULL base: an image-only banner (null title/alt) must save.
        $banner = Banner::factory()->create([
            'title' => ['en' => null, 'ne' => null],
            'alt_text' => ['en' => null, 'ne' => null],
        ]);

        $fresh = $banner->fresh();
        $this->assertNull($fresh->title_en);
        $this->assertNull($fresh->alt_text_en);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $banner = Banner::factory()->create([
            'title' => ['en' => 'T', 'ne' => 'ने'],
        ]);

        $this->assertNull($banner->fresh()->title_ko);

        $banner->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $banner->fresh()->title_ko);
        $this->assertSame('T', $banner->fresh()->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'banners'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'alt_text_en', 'alt_text_ne', 'alt_text_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $banner = Banner::factory()->create(['title_en' => 'Serialize me']);

        $array = $banner->fresh()->toArray();
        foreach (['title', 'alt_text'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }

    public function test_api_resource_identical_for_en_and_ne(): void
    {
        // SDUI byte-parity: BannerResource reads the generated suffix columns,
        // so en/ne output is unchanged by the hybrid JSON conversion.
        $banner = Banner::factory()->create([
            'title_en' => 'Banner EN',
            'title_ne' => 'ब्यानर',
            'alt_text_en' => 'Alt EN',
            'alt_text_ne' => 'वैकल्पिक',
        ])->fresh();

        App::setLocale('en');
        $en = (new BannerResource($banner))->toArray(Request::create('/', 'GET', ['lang' => 'en']));
        $this->assertSame('Banner EN', $en['title']);
        $this->assertSame('Alt EN', $en['alt']);

        $ne = (new BannerResource($banner))->toArray(Request::create('/', 'GET', ['lang' => 'ne']));
        $this->assertSame('ब्यानर', $ne['title']);
        $this->assertSame('वैकल्पिक', $ne['alt']);
    }
}
