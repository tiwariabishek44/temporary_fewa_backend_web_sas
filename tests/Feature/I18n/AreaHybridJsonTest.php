<?php

namespace Tests\Feature\I18n;

use App\Models\Area;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `areas` (base: name). Admin-managed geo
 * subdivision — migration + trait only. Mirrors the `news` pilot.
 */
class AreaHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function localLevel(): LocalLevel
    {
        $province = Province::create(['name' => ['en' => 'P', 'ne' => 'पी']]);
        $district = District::create(['province_id' => $province->id, 'name' => ['en' => 'D', 'ne' => 'डी']]);

        return LocalLevel::create(['district_id' => $district->id, 'name' => ['en' => 'L', 'ne' => 'एल']]);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $area = Area::create([
            'local_level_id' => $this->localLevel()->id,
            'name' => ['en' => 'Ward 1', 'ne' => 'वडा १', 'ko' => '1구역'],
        ]);

        $this->assertDatabaseHas('areas', [
            'id' => $area->id,
            'name_en' => 'Ward 1',
            'name_ne' => 'वडा १',
            'name_ko' => '1구역',
        ]);

        $fresh = $area->fresh();
        $this->assertSame('Ward 1', $fresh->name_en);
        $this->assertSame('वडा १', $fresh->name_ne);
        $this->assertSame('1구역', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $area = Area::create([
            'local_level_id' => $this->localLevel()->id,
            'name_en' => 'Tole A',
            'name_ne' => 'टोल क',
        ]);

        $this->assertSame(['en' => 'Tole A', 'ne' => 'टोल क'], $area->translations('name'));

        $fresh = $area->fresh();
        $this->assertSame('Tole A', $fresh->name_en);
        $this->assertSame('टोल क', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $llid = $this->localLevel()->id;
        $withNe = Area::create(['local_level_id' => $llid, 'name' => ['en' => 'Ward 5', 'ne' => 'वडा ५']]);
        $enOnly = Area::create(['local_level_id' => $llid, 'name' => ['en' => 'Ward 6']]);

        App::setLocale('ne');
        $this->assertSame('वडा ५', $withNe->localized('name'));
        $this->assertSame('Ward 6', $enOnly->localized('name'));
        App::setLocale('en');
        $this->assertSame('Ward 5', $withNe->localized('name'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $area = Area::create(['local_level_id' => $this->localLevel()->id, 'name' => ['en' => 'Ward 9', 'ne' => 'वडा ९']]);

        $this->assertNull($area->fresh()->name_ko);
        $area->setTranslations('name', ['ko' => '9구역'])->save();

        $this->assertSame('9구역', $area->fresh()->name_ko);
        $this->assertSame('Ward 9', $area->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'areas'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $area = Area::create(['local_level_id' => $this->localLevel()->id, 'name_en' => 'Serialize me']);

        $array = $area->fresh()->toArray();
        $this->assertArrayNotHasKey('name', $array);
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        Area::create(['local_level_id' => $this->localLevel()->id, 'name' => ['ne' => 'नाम मात्र']]);
    }
}
