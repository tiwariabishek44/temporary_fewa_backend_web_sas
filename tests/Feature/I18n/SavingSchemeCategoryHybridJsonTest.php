<?php

namespace Tests\Feature\I18n;

use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `saving_scheme_categories`
 * (bases: name, description). BOTH `name_en` and `name_ne` are NOT NULL.
 */
class SavingSchemeCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $cat = SavingSchemeCategory::create([
            'name' => ['en' => 'Regular', 'ne' => 'नियमित', 'ko' => '정기'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
            'position' => 1,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('saving_scheme_categories', [
            'id' => $cat->id,
            'name_en' => 'Regular',
            'name_ne' => 'नियमित',
            'name_ko' => '정기',
            'description_en' => 'Desc EN',
        ]);

        $fresh = $cat->fresh();
        $this->assertSame('Regular', $fresh->name_en);
        $this->assertSame('정기', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $cat = SavingSchemeCategory::factory()->create([
            'name_en' => 'Fixed',
            'name_ne' => 'निश्चित',
        ]);

        $this->assertSame(['en' => 'Fixed', 'ne' => 'निश्चित'], $cat->translations('name'));
        $this->assertSame('Fixed', $cat->fresh()->name_en);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $cat = SavingSchemeCategory::create([
            'name' => ['en' => 'Child', 'ne' => 'बाल'],
            'position' => 0,
            'is_active' => true,
        ]);

        $this->assertNull($cat->fresh()->name_ko);
        $cat->setTranslations('name', ['ko' => '아동'])->save();
        $this->assertSame('아동', $cat->fresh()->name_ko);
        $this->assertSame('Child', $cat->fresh()->name_en);
    }

    public function test_not_null_name_without_en_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        SavingSchemeCategory::create([
            'name' => ['ne' => 'नाम मात्र'],
            'position' => 0,
            'is_active' => true,
        ]);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'saving_scheme_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }

        // name_en + name_ne preserve the original NOT NULL contract.
        $nullability = collect(DB::select(
            "SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'saving_scheme_categories'"
        ))->pluck('IS_NULLABLE', 'COLUMN_NAME');
        $this->assertSame('NO', $nullability['name_en']);
        $this->assertSame('NO', $nullability['name_ne']);
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $cat = SavingSchemeCategory::factory()->create(['name_en' => 'Serialize', 'name_ne' => 'क्रमबद्ध'])->fresh();

        $array = $cat->toArray();
        $this->assertArrayNotHasKey('name', $array);
        $this->assertArrayNotHasKey('description', $array);
        $this->assertArrayHasKey('name_en', $array);
    }
}
