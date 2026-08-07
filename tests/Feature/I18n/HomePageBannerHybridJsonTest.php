<?php

namespace Tests\Feature\I18n;

use App\Models\HomePageBanner;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `home_page_banners` model (Batch B4,
 * homepage SDUI slider). Bases: title (VARCHAR 255, both NULL), image_alt
 * (VARCHAR 255, both NULL). No NOT NULL base.
 */
class HomePageBannerHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $banner = HomePageBanner::factory()->create([
            'title' => ['en' => 'Hero', 'ne' => 'हिरो', 'ko' => '히어로'],
            'image_alt' => ['en' => 'Alt EN', 'ne' => 'वैकल्पिक'],
        ]);

        $this->assertDatabaseHas('home_page_banners', [
            'id' => $banner->id,
            'title_en' => 'Hero',
            'title_ne' => 'हिरो',
            'title_ko' => '히어로',
            'image_alt_en' => 'Alt EN',
            'image_alt_ne' => 'वैकल्पिक',
        ]);

        $fresh = $banner->fresh();
        $this->assertSame('Hero', $fresh->title_en);
        $this->assertSame('히어로', $fresh->title_ko);
        $this->assertNull($fresh->image_alt_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        // The StaticPagesSeeder writes these rows via `$page->banners()->createMany`
        // (through the model) — routed into JSON.
        $banner = HomePageBanner::factory()->create([
            'title_en' => 'Legacy Hero',
            'title_ne' => 'पुरानो',
            'image_alt_ne' => 'वैकल्पिक ने',
        ]);

        $this->assertSame(['en' => 'Legacy Hero', 'ne' => 'पुरानो'], $banner->translations('title'));

        $fresh = $banner->fresh();
        $this->assertSame('Legacy Hero', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('वैकल्पिक ने', $fresh->image_alt_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $banner = HomePageBanner::factory()->create([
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
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'home_page_banners'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'image_alt_en', 'image_alt_ne', 'image_alt_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $banner = HomePageBanner::factory()->create(['title_en' => 'Serialize me']);

        $array = $banner->fresh()->toArray();
        foreach (['title', 'image_alt'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }
}
