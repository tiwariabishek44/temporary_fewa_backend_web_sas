<?php

namespace Tests\Feature\I18n;

use App\Models\ProfessionalCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `professional_categories` (bases: name,
 * description). `name_en` is NOT NULL (guarded); name columns are VARCHAR(150).
 */
class ProfessionalCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $category = ProfessionalCategory::factory()->create([
            'name' => ['en' => 'Doctor', 'ne' => 'डाक्टर', 'ko' => '의사'],
            'description' => ['en' => 'Medical doctor', 'ne' => 'चिकित्सक'],
        ]);

        $this->assertDatabaseHas('professional_categories', [
            'id' => $category->id,
            'name_en' => 'Doctor',
            'name_ne' => 'डाक्टर',
            'name_ko' => '의사',
            'description_en' => 'Medical doctor',
        ]);

        $fresh = $category->fresh();
        $this->assertSame('Doctor', $fresh->name_en);
        $this->assertSame('चिकित्सक', $fresh->description_ne);
        $this->assertSame('의사', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $category = ProfessionalCategory::factory()->create([
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
        ]);

        $this->assertSame('Legacy', $category->name_en);
        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $category->translations('name'));

        $fresh = $category->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $category = ProfessionalCategory::factory()->create([
            'name' => ['en' => 'Nurse', 'ne' => 'नर्स'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नर्स', $category->localized('name'));
        $this->assertSame('Only EN', $category->localized('description'));

        App::setLocale('en');
        $this->assertSame('Nurse', $category->localized('name'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        $category = ProfessionalCategory::factory()->create([
            'name' => ['en' => 'Name EN', 'ne' => 'नाम ने'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
        ]);

        $fresh = $category->fresh();
        $this->assertSame('Name EN', $fresh->name_en);
        $this->assertSame('नाम ने', $fresh->name_ne);
        $this->assertSame('Desc EN', $fresh->description_en);
        $this->assertSame('विवरण', $fresh->description_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $category = ProfessionalCategory::factory()->create(['name' => ['en' => 'N']]);
        $this->assertNull($category->fresh()->name_ko);

        $category->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $category->fresh()->name_ko);
        $this->assertSame('N', $category->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'professional_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $category = ProfessionalCategory::factory()->create(['name_en' => 'Serialize me']);

        $array = $category->fresh()->toArray();
        foreach (['name', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('name_en', $array);
    }

    public function test_not_null_bases_without_required_locale_throw_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        ProfessionalCategory::factory()->create(['name' => ['ne' => 'नाम मात्र']]);
    }
}
