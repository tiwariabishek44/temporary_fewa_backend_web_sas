<?php

namespace Tests\Feature\I18n;

use App\Models\Province;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `provinces` (base: name). Geo lookup —
 * migration + trait only (seeded/imported, no admin form). Mirrors the `news`
 * pilot: canonical `name` JSON + STORED generated `name_en`/`name_ne`/`name_ko`,
 * legacy suffix writes still route into JSON, fallback + KO surfacing, and
 * byte-identical en/ne reads.
 */
class ProvinceHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $province = Province::create([
            'name' => ['en' => 'Bagmati', 'ne' => 'बागमती', 'ko' => '바그마티'],
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('provinces', [
            'id' => $province->id,
            'name_en' => 'Bagmati',
            'name_ne' => 'बागमती',
            'name_ko' => '바그마티',
        ]);

        $fresh = $province->fresh();
        $this->assertSame('Bagmati', $fresh->name_en);
        $this->assertSame('बागमती', $fresh->name_ne);
        $this->assertSame('바그마티', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        // Older code / raw-through-model writes still address `name_en`/`name_ne`.
        $province = Province::create([
            'name_en' => 'Gandaki',
            'name_ne' => 'गण्डकी',
        ]);

        $this->assertSame('Gandaki', $province->name_en);
        $this->assertSame(['en' => 'Gandaki', 'ne' => 'गण्डकी'], $province->translations('name'));

        $fresh = $province->fresh();
        $this->assertSame('Gandaki', $fresh->name_en);
        $this->assertSame('गण्डकी', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $withNe = Province::create(['name' => ['en' => 'Koshi', 'ne' => 'कोशी']]);
        $enOnly = Province::create(['name' => ['en' => 'Lumbini']]);

        App::setLocale('ne');
        $this->assertSame('कोशी', $withNe->localized('name'));
        // no `ne` -> falls back to `en`.
        $this->assertSame('Lumbini', $enOnly->localized('name'));

        App::setLocale('en');
        $this->assertSame('Koshi', $withNe->localized('name'));
        $this->assertSame('कोशी', $withNe->localized('name', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $province = Province::create(['name' => ['en' => 'Madhesh', 'ne' => 'मधेश']]);

        $this->assertNull($province->fresh()->name_ko);

        $province->setTranslations('name', ['ko' => '마데시'])->save();

        $this->assertSame('마데시', $province->fresh()->name_ko);
        $this->assertSame('Madhesh', $province->fresh()->name_en);
        $this->assertSame('मधेश', $province->fresh()->name_ne);
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        $province = Province::create(['name' => ['en' => 'Sudurpashchim', 'ne' => 'सुदूरपश्चिम']]);

        $fresh = $province->fresh();
        $this->assertSame('Sudurpashchim', $fresh->name_en);
        $this->assertSame('सुदूरपश्चिम', $fresh->name_ne);
    }

    public function test_order_by_name_en_still_works(): void
    {
        Province::create(['name' => ['en' => 'Zeta']]);
        Province::create(['name' => ['en' => 'Alpha']]);

        $names = Province::query()->orderBy('name_en')->pluck('name_en')->all();
        $this->assertSame(['Alpha', 'Zeta'], $names);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'provinces'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $province = Province::create(['name_en' => 'Serialize me']);

        $array = $province->fresh()->toArray();
        $this->assertArrayNotHasKey('name', $array, 'name JSON base must be hidden');
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        Province::create(['name' => ['ne' => 'नाम मात्र']]); // no 'en' for the NOT NULL name base
    }
}
