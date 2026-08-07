<?php

namespace Tests\Feature\I18n;

use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `local_levels` (base: name; `type` is a
 * structural enum, left as a plain column). Geo lookup — migration + trait only.
 */
class LocalLevelHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function district(): District
    {
        $province = Province::create(['name' => ['en' => 'P', 'ne' => 'पी']]);

        return District::create(['province_id' => $province->id, 'name' => ['en' => 'D', 'ne' => 'डी']]);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $ll = LocalLevel::create([
            'district_id' => $this->district()->id,
            'name' => ['en' => 'Pokhara', 'ne' => 'पोखरा', 'ko' => '포카라'],
            'type' => 'metropolitan',
        ]);

        $this->assertDatabaseHas('local_levels', [
            'id' => $ll->id,
            'name_en' => 'Pokhara',
            'name_ne' => 'पोखरा',
            'name_ko' => '포카라',
            'type' => 'metropolitan',
        ]);

        $fresh = $ll->fresh();
        $this->assertSame('Pokhara', $fresh->name_en);
        $this->assertSame('पोखरा', $fresh->name_ne);
        $this->assertSame('포카라', $fresh->name_ko);
        $this->assertSame('metropolitan', $fresh->type);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $ll = LocalLevel::create([
            'district_id' => $this->district()->id,
            'name_en' => 'Bharatpur',
            'name_ne' => 'भरतपुर',
            'type' => 'metropolitan',
        ]);

        $this->assertSame(['en' => 'Bharatpur', 'ne' => 'भरतपुर'], $ll->translations('name'));

        $fresh = $ll->fresh();
        $this->assertSame('Bharatpur', $fresh->name_en);
        $this->assertSame('भरतपुर', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $did = $this->district()->id;
        $withNe = LocalLevel::create(['district_id' => $did, 'name' => ['en' => 'Waling', 'ne' => 'वालिङ']]);
        $enOnly = LocalLevel::create(['district_id' => $did, 'name' => ['en' => 'Putalibazar']]);

        App::setLocale('ne');
        $this->assertSame('वालिङ', $withNe->localized('name'));
        $this->assertSame('Putalibazar', $enOnly->localized('name'));
        App::setLocale('en');
        $this->assertSame('Waling', $withNe->localized('name'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $ll = LocalLevel::create(['district_id' => $this->district()->id, 'name' => ['en' => 'Lekhnath', 'ne' => 'लेखनाथ']]);

        $this->assertNull($ll->fresh()->name_ko);
        $ll->setTranslations('name', ['ko' => '레크나트'])->save();

        $this->assertSame('레크나트', $ll->fresh()->name_ko);
        $this->assertSame('Lekhnath', $ll->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'local_levels'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $ll = LocalLevel::create(['district_id' => $this->district()->id, 'name_en' => 'Serialize me']);

        $array = $ll->fresh()->toArray();
        $this->assertArrayNotHasKey('name', $array);
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        LocalLevel::create(['district_id' => $this->district()->id, 'name' => ['ne' => 'नाम मात्र']]);
    }
}
