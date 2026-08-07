<?php

namespace Tests\Feature\I18n;

use App\Models\BusinessCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `business_categories` model (Batch C).
 * Single base: name (VARCHAR 120). NOTE both name_en AND name_ne are DB-NOT-NULL
 * for this table, so the generated name_ne column stays NOT NULL.
 */
class BusinessCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $category = BusinessCategory::factory()->create([
            'name' => ['en' => 'Community', 'ne' => 'समुदाय', 'ko' => '커뮤니티'],
        ]);

        $this->assertDatabaseHas('business_categories', [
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
        $category = BusinessCategory::factory()->create([
            'name_en' => 'Legacy Name',
            'name_ne' => 'पुरानो',
        ]);

        $this->assertSame('Legacy Name', $category->translations('name')['en']);
        $this->assertSame('पुरानो', $category->translations('name')['ne']);

        $fresh = $category->fresh();
        $this->assertSame('Legacy Name', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $category = BusinessCategory::factory()->create([
            'name' => ['en' => 'English Name', 'ne' => 'नेपाली'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $category->localized('name'));

        App::setLocale('en');
        $this->assertSame('English Name', $category->localized('name'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $category = BusinessCategory::factory()->create([
            'name' => ['en' => 'N', 'ne' => 'ने'],
        ]);

        $this->assertNull($category->fresh()->name_ko);

        $category->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $category->fresh()->name_ko);
        $this->assertSame('N', $category->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $columns = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'business_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->keyBy('COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $columns->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $columns[$col]->EXTRA);
        }

        // name_ne is NOT NULL for this table (unlike the other Batch C tables).
        $this->assertSame('NO', $columns['name_en']->IS_NULLABLE);
        $this->assertSame('NO', $columns['name_ne']->IS_NULLABLE);
        $this->assertSame('YES', $columns['name_ko']->IS_NULLABLE);
    }

    public function test_en_ne_parity_unchanged(): void
    {
        $category = BusinessCategory::factory()->create([
            'name' => ['en' => 'Parity EN', 'ne' => 'समानता'],
        ])->fresh();

        $this->assertSame('Parity EN', $category->name_en);
        $this->assertSame('समानता', $category->name_ne);
    }

    public function test_name_en_orderby_still_works(): void
    {
        BusinessCategory::factory()->create(['name' => ['en' => 'Zebra', 'ne' => 'जेब्रा'], 'slug' => 'zebra-cat']);
        BusinessCategory::factory()->create(['name' => ['en' => 'Apple', 'ne' => 'स्याउ'], 'slug' => 'apple-cat']);

        $names = BusinessCategory::query()->orderBy('name_en')->pluck('name_en')->all();
        $this->assertSame(['Apple', 'Zebra'], array_values(array_intersect($names, ['Apple', 'Zebra'])));
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $category = BusinessCategory::factory()->create(['name_en' => 'Serialize me'])->fresh();

        $array = $category->toArray();
        $this->assertArrayNotHasKey('name', $array, 'name JSON base must be hidden from toArray()');
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        BusinessCategory::create(['name' => ['ne' => 'नाम मात्र'], 'slug' => 'ne-only']);
    }
}
