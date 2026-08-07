<?php

namespace Tests\Feature\I18n;

use App\Models\TrainingCategory;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `training_categories` (bases: name, description).
 * `name_en` is NOT NULL; `slug` is a separate non-translatable unique column.
 */
class TrainingCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $cat = TrainingCategory::create([
            'name' => ['en' => 'Safety', 'ne' => 'सुरक्षा', 'ko' => '안전'],
            'description' => ['en' => 'Desc', 'ne' => 'विवरण'],
            'slug' => 'safety',
            'order_index' => 0,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('training_categories', [
            'id' => $cat->id,
            'name_en' => 'Safety',
            'name_ne' => 'सुरक्षा',
            'name_ko' => '안전',
            'description_en' => 'Desc',
        ]);

        $this->assertSame('안전', $cat->fresh()->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $cat = TrainingCategory::factory()->create([
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
        ]);

        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $cat->translations('name'));
        $this->assertSame('Legacy', $cat->fresh()->name_en);
    }

    public function test_localized_helpers_resolve(): void
    {
        $cat = TrainingCategory::create([
            'name' => ['en' => 'Health', 'ne' => 'स्वास्थ्य'],
            'slug' => 'health',
            'order_index' => 0,
            'is_active' => true,
        ])->fresh();

        $this->assertSame('स्वास्थ्य', $cat->localizedName('ne'));
        $this->assertSame('Health', $cat->localizedName('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $cat = TrainingCategory::create([
            'name' => ['en' => 'Tech'],
            'slug' => 'tech',
            'order_index' => 0,
            'is_active' => true,
        ]);

        $this->assertNull($cat->fresh()->name_ko);
        $cat->setTranslations('name', ['ko' => '기술'])->save();
        $this->assertSame('기술', $cat->fresh()->name_ko);
    }

    public function test_not_null_name_without_en_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        TrainingCategory::create([
            'name' => ['ne' => 'नाम मात्र'],
            'slug' => 'no-en',
            'order_index' => 0,
            'is_active' => true,
        ]);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'training_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }
}
