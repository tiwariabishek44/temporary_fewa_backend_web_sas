<?php

namespace Tests\Feature\I18n;

use App\Models\District;
use App\Models\Province;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `districts` (base: name; `code` is a
 * structural SVG-map identifier, left as a plain column). Geo lookup —
 * migration + trait only. Mirrors the `news` pilot.
 */
class DistrictHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function province(): Province
    {
        return Province::create(['name' => ['en' => 'P', 'ne' => 'पी']]);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $district = District::create([
            'province_id' => $this->province()->id,
            'name' => ['en' => 'Kaski', 'ne' => 'कास्की', 'ko' => '카스키'],
            'code' => 'KASKI',
        ]);

        $this->assertDatabaseHas('districts', [
            'id' => $district->id,
            'name_en' => 'Kaski',
            'name_ne' => 'कास्की',
            'name_ko' => '카스키',
            'code' => 'KASKI',
        ]);

        $fresh = $district->fresh();
        $this->assertSame('Kaski', $fresh->name_en);
        $this->assertSame('कास्की', $fresh->name_ne);
        $this->assertSame('카스키', $fresh->name_ko);
        // structural `code` column untouched.
        $this->assertSame('KASKI', $fresh->code);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $district = District::create([
            'province_id' => $this->province()->id,
            'name_en' => 'Lalitpur',
            'name_ne' => 'ललितपुर',
        ]);

        $this->assertSame(['en' => 'Lalitpur', 'ne' => 'ललितपुर'], $district->translations('name'));

        $fresh = $district->fresh();
        $this->assertSame('Lalitpur', $fresh->name_en);
        $this->assertSame('ललितपुर', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $pid = $this->province()->id;
        $withNe = District::create(['province_id' => $pid, 'name' => ['en' => 'Jhapa', 'ne' => 'झापा']]);
        $enOnly = District::create(['province_id' => $pid, 'name' => ['en' => 'Morang']]);

        App::setLocale('ne');
        $this->assertSame('झापा', $withNe->localized('name'));
        $this->assertSame('Morang', $enOnly->localized('name'));
        App::setLocale('en');
        $this->assertSame('Jhapa', $withNe->localized('name'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $district = District::create(['province_id' => $this->province()->id, 'name' => ['en' => 'Bara', 'ne' => 'बारा']]);

        $this->assertNull($district->fresh()->name_ko);
        $district->setTranslations('name', ['ko' => '바라'])->save();

        $this->assertSame('바라', $district->fresh()->name_ko);
        $this->assertSame('Bara', $district->fresh()->name_en);
    }

    public function test_order_by_name_en_still_works(): void
    {
        $pid = $this->province()->id;
        District::create(['province_id' => $pid, 'name' => ['en' => 'Zeta']]);
        District::create(['province_id' => $pid, 'name' => ['en' => 'Alpha']]);

        $names = District::query()->orderBy('name_en')->pluck('name_en')->all();
        $this->assertSame(['Alpha', 'Zeta'], $names);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'districts'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $district = District::create(['province_id' => $this->province()->id, 'name_en' => 'Serialize me']);

        $array = $district->fresh()->toArray();
        $this->assertArrayNotHasKey('name', $array);
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        District::create(['province_id' => $this->province()->id, 'name' => ['ne' => 'नाम मात्र']]);
    }
}
