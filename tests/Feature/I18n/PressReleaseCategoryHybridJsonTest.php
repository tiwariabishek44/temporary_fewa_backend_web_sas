<?php

namespace Tests\Feature\I18n;

use App\Models\PressReleaseCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `press_release_categories` model (Batch C).
 * Single base: name (VARCHAR 150, name_en NOT NULL / name_ne NULL).
 */
class PressReleaseCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $category = PressReleaseCategory::factory()->create([
            'name' => ['en' => 'Community', 'ne' => 'समुदाय', 'ko' => '커뮤니티'],
        ]);

        $this->assertDatabaseHas('press_release_categories', [
            'id' => $category->id,
            'name_en' => 'Community',
            'name_ne' => 'समुदाय',
            'name_ko' => '커뮤니티',
        ]);

        $fresh = $category->fresh();
        $this->assertSame('Community', $fresh->name_en);
        $this->assertSame('커뮤니티', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $category = PressReleaseCategory::factory()->create([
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
        $category = PressReleaseCategory::factory()->create([
            'name' => ['en' => 'English Name', 'ne' => 'नेपाली'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $category->localizedName('ne'));
        $this->assertSame('नेपाली', $category->localized('name'));

        App::setLocale('en');
        $this->assertSame('English Name', $category->localizedName('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $category = PressReleaseCategory::factory()->create([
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
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'press_release_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_en_ne_parity_unchanged(): void
    {
        $category = PressReleaseCategory::factory()->create([
            'name' => ['en' => 'Parity EN', 'ne' => 'समानता'],
        ])->fresh();

        // Legacy read surface (suffix columns) returns exactly the stored values.
        $this->assertSame('Parity EN', $category->name_en);
        $this->assertSame('समानता', $category->name_ne);
    }

    public function test_name_en_orderby_still_works(): void
    {
        PressReleaseCategory::factory()->create(['name' => ['en' => 'Zebra'], 'order_index' => 1]);
        PressReleaseCategory::factory()->create(['name' => ['en' => 'Apple'], 'order_index' => 1]);

        // scopeOrdered() sorts by order_index then name_en (the generated column).
        $names = PressReleaseCategory::query()->ordered()->pluck('name_en')->all();
        $this->assertSame(['Apple', 'Zebra'], array_values(array_intersect($names, ['Apple', 'Zebra'])));
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $category = PressReleaseCategory::factory()->create(['name_en' => 'Serialize me'])->fresh();

        $array = $category->toArray();
        $this->assertArrayNotHasKey('name', $array, 'name JSON base must be hidden from toArray()');
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        PressReleaseCategory::create(['name' => ['ne' => 'नाम मात्र'], 'slug' => 'ne-only']);
    }
}
