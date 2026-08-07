<?php

namespace Tests\Feature\I18n;

use App\Models\AvailabilityNetwork;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `availability_networks` (availability-map
 * network definitions). Bases: title, description. No suffix index existed.
 */
class AvailabilityNetworkHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $network = AvailabilityNetwork::factory()->create([
            'title' => ['en' => 'Pharmacies', 'ne' => 'फार्मेसी', 'ko' => '약국'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
        ]);

        $this->assertDatabaseHas('availability_networks', [
            'id' => $network->id,
            'title_en' => 'Pharmacies',
            'title_ne' => 'फार्मेसी',
            'title_ko' => '약국',
            'description_en' => 'Desc EN',
        ]);

        $fresh = $network->fresh();
        $this->assertSame('Pharmacies', $fresh->title_en);
        $this->assertSame('विवरण', $fresh->description_ne);
        $this->assertSame('약국', $fresh->title_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $network = AvailabilityNetwork::factory()->create([
            'title_en' => 'Legacy',
            'title_ne' => 'पुरानो',
        ]);

        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $network->translations('title'));

        $fresh = $network->fresh();
        $this->assertSame('Legacy', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
    }

    public function test_localized_helper_and_model_accessor(): void
    {
        $network = AvailabilityNetwork::factory()->create([
            'title' => ['en' => 'Clinics', 'ne' => 'क्लिनिक'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('क्लिनिक', $network->localized('title'));
        $this->assertSame('Only EN', $network->localized('description'));
        $this->assertSame('क्लिनिक', $network->title('ne'));
        $this->assertSame('Clinics', $network->title('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $network = AvailabilityNetwork::factory()->create(['title' => ['en' => 'N']]);

        $this->assertNull($network->fresh()->title_ko);
        $network->setTranslations('title', ['ko' => '서울'])->save();
        $this->assertSame('서울', $network->fresh()->title_ko);
        $this->assertSame('N', $network->fresh()->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'availability_networks'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'title_en', 'title_ne', 'title_ko',
            'description_en', 'description_ne', 'description_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $network = AvailabilityNetwork::factory()->create(['title_en' => 'Serialize me']);

        $array = $network->fresh()->toArray();
        foreach (['title', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertSame('Serialize me', $array['title_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        AvailabilityNetwork::factory()->create(['title' => ['ne' => 'शीर्षक मात्र']]);
    }
}
