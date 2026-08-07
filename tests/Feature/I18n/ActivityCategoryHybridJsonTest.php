<?php

namespace Tests\Feature\I18n;

use App\Models\ActivityCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `activity_categories` model (Batch B4).
 * Bases: name (VARCHAR 160, name_en NOT NULL), description (TEXT, both NULL).
 */
class ActivityCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $category = ActivityCategory::factory()->create([
            'name' => ['en' => 'Community', 'ne' => 'समुदाय', 'ko' => '커뮤니티'],
            'description' => ['en' => 'Outreach', 'ne' => 'आउटरिच'],
        ]);

        $this->assertDatabaseHas('activity_categories', [
            'id' => $category->id,
            'name_en' => 'Community',
            'name_ne' => 'समुदाय',
            'name_ko' => '커뮤니티',
            'description_en' => 'Outreach',
            'description_ne' => 'आउटरिच',
        ]);

        $fresh = $category->fresh();
        $this->assertSame('Community', $fresh->name_en);
        $this->assertSame('커뮤니티', $fresh->name_ko);
        $this->assertNull($fresh->description_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $category = ActivityCategory::factory()->create([
            'name_en' => 'Legacy Name',
            'name_ne' => 'पुरानो',
        ]);

        $this->assertSame(['en' => 'Legacy Name', 'ne' => 'पुरानो'], $category->translations('name'));

        $fresh = $category->fresh();
        $this->assertSame('Legacy Name', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $category = ActivityCategory::factory()->create([
            'name' => ['en' => 'English Name', 'ne' => 'नेपाली'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $category->localizedName('ne'));

        App::setLocale('en');
        $this->assertSame('English Name', $category->localizedName('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $category = ActivityCategory::factory()->create([
            'name' => ['en' => 'N', 'ne' => 'ने'],
        ]);

        $this->assertNull($category->fresh()->name_ko);

        $category->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $category->fresh()->name_ko);
        $this->assertSame('N', $category->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'activity_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $category = ActivityCategory::factory()->create(['name_en' => 'Serialize me']);

        $array = $category->fresh()->toArray();
        foreach (['name', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        ActivityCategory::create(['name' => ['ne' => 'नाम मात्र'], 'slug' => 'ne-only']);
    }
}
