<?php

namespace Tests\Feature\I18n;

use App\Models\AssociateType;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `associate_types` (bases: name,
 * description). `name_en` is NOT NULL (guarded). No generated index.
 */
class AssociateTypeHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $type = AssociateType::factory()->create([
            'name' => ['en' => 'Sponsors', 'ne' => 'प्रायोजक', 'ko' => '스폰서'],
            'description' => ['en' => 'Our sponsors', 'ne' => 'हाम्रा प्रायोजक'],
        ]);

        $this->assertDatabaseHas('associate_types', [
            'id' => $type->id,
            'name_en' => 'Sponsors',
            'name_ne' => 'प्रायोजक',
            'name_ko' => '스폰서',
            'description_en' => 'Our sponsors',
        ]);

        $fresh = $type->fresh();
        $this->assertSame('Sponsors', $fresh->name_en);
        $this->assertSame('हाम्रा प्रायोजक', $fresh->description_ne);
        $this->assertSame('스폰서', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $type = AssociateType::factory()->create([
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
        ]);

        $this->assertSame('Legacy', $type->name_en);
        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $type->translations('name'));

        $fresh = $type->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $type = AssociateType::factory()->create([
            'name' => ['en' => 'Partners', 'ne' => 'साझेदार'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('साझेदार', $type->localized('name'));
        $this->assertSame('Only EN', $type->localized('description'));

        App::setLocale('en');
        $this->assertSame('Partners', $type->localized('name'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        $type = AssociateType::factory()->create([
            'name' => ['en' => 'Name EN', 'ne' => 'नाम ने'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
        ]);

        $fresh = $type->fresh();
        $this->assertSame('Name EN', $fresh->name_en);
        $this->assertSame('नाम ने', $fresh->name_ne);
        $this->assertSame('Desc EN', $fresh->description_en);
        $this->assertSame('विवरण', $fresh->description_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $type = AssociateType::factory()->create(['name' => ['en' => 'N']]);
        $this->assertNull($type->fresh()->name_ko);

        $type->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $type->fresh()->name_ko);
        $this->assertSame('N', $type->fresh()->name_en);
    }

    public function test_builder_update_writes_json_base_not_generated_column(): void
    {
        // Regression: AssociateTypeTable::save() previously did a query-builder
        // ->update([...name_en...]) that would hit the read-only generated
        // column. It now writes the JSON base; assert a model-instance update
        // path round-trips through JSON.
        $type = AssociateType::factory()->create(['name' => ['en' => 'Before']]);
        $type->update(['name_en' => 'After']);

        $this->assertSame('After', $type->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'associate_types'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $type = AssociateType::factory()->create(['name_en' => 'Serialize me']);

        $array = $type->fresh()->toArray();
        foreach (['name', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('name_en', $array);
    }

    public function test_not_null_bases_without_required_locale_throw_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        AssociateType::factory()->create(['name' => ['ne' => 'नाम मात्र']]);
    }
}
