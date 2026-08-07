<?php

namespace Tests\Feature\I18n;

use App\Models\Associate;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `associates` (bases: name, logo_alt).
 * `associates` has NO NOT NULL translatable base (name_en was made nullable), so
 * there is no required-locale guard test. `name_en` keeps its original
 * VARCHAR(160) width; `name_ne`/`name_ko` are VARCHAR(255).
 */
class AssociateHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $associate = Associate::factory()->create([
            'name' => ['en' => 'Acme', 'ne' => 'एक्मे', 'ko' => '아크메'],
            'logo_alt' => ['en' => 'Acme logo', 'ne' => 'एक्मे लोगो'],
        ]);

        $this->assertDatabaseHas('associates', [
            'id' => $associate->id,
            'name_en' => 'Acme',
            'name_ne' => 'एक्मे',
            'name_ko' => '아크메',
            'logo_alt_en' => 'Acme logo',
        ]);

        $fresh = $associate->fresh();
        $this->assertSame('Acme', $fresh->name_en);
        $this->assertSame('एक्मे लोगो', $fresh->logo_alt_ne);
        $this->assertSame('아크메', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $associate = Associate::factory()->create([
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
        ]);

        $this->assertSame('Legacy', $associate->name_en);
        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $associate->translations('name'));

        $fresh = $associate->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $associate = Associate::factory()->create([
            'name' => ['en' => 'Partner', 'ne' => 'साझेदार'],
            'logo_alt' => ['en' => 'Only EN alt'],
        ]);

        App::setLocale('ne');
        $this->assertSame('साझेदार', $associate->localized('name'));
        $this->assertSame('Only EN alt', $associate->localized('logo_alt'));

        App::setLocale('en');
        $this->assertSame('Partner', $associate->localized('name'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        $associate = Associate::factory()->create([
            'name' => ['en' => 'Name EN', 'ne' => 'नाम ने'],
            'logo_alt' => ['en' => 'Alt EN', 'ne' => 'वैकल्पिक'],
        ]);

        $fresh = $associate->fresh();
        $this->assertSame('Name EN', $fresh->name_en);
        $this->assertSame('नाम ने', $fresh->name_ne);
        $this->assertSame('Alt EN', $fresh->logo_alt_en);
        $this->assertSame('वैकल्पिक', $fresh->logo_alt_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $associate = Associate::factory()->create(['name' => ['en' => 'N']]);
        $this->assertNull($associate->fresh()->name_ko);

        $associate->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $associate->fresh()->name_ko);
        $this->assertSame('N', $associate->fresh()->name_en);
    }

    public function test_name_can_be_ne_only_without_en(): void
    {
        // name has no NOT NULL guard -> a ne-only name must persist.
        $associate = Associate::factory()->create(['name' => ['ne' => 'नाम मात्र']]);

        $fresh = $associate->fresh();
        $this->assertNull($fresh->name_en);
        $this->assertSame('नाम मात्र', $fresh->name_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'associates'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko', 'logo_alt_en', 'logo_alt_ne', 'logo_alt_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $associate = Associate::factory()->create(['name_en' => 'Serialize me']);

        $array = $associate->fresh()->toArray();
        foreach (['name', 'logo_alt'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('name_en', $array);
    }
}
