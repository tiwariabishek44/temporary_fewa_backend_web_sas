<?php

namespace Tests\Feature\I18n;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `availability_network_fields`
 * (availability-map field definitions). Bases: label, placeholder, help.
 * No suffix index existed.
 */
class AvailabilityNetworkFieldHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeNetwork(): AvailabilityNetwork
    {
        return AvailabilityNetwork::factory()->create(['title' => ['en' => 'Parent net']]);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $field = AvailabilityNetworkField::factory()->create([
            'network_id' => $this->makeNetwork()->id,
            'label' => ['en' => 'Available?', 'ne' => 'उपलब्ध?', 'ko' => '가능'],
            'placeholder' => ['en' => 'Pick one'],
            'help' => ['en' => 'Help EN', 'ne' => 'सहायता'],
        ]);

        $this->assertDatabaseHas('availability_network_fields', [
            'id' => $field->id,
            'label_en' => 'Available?',
            'label_ne' => 'उपलब्ध?',
            'label_ko' => '가능',
            'placeholder_en' => 'Pick one',
            'help_ne' => 'सहायता',
        ]);

        $fresh = $field->fresh();
        $this->assertSame('Available?', $fresh->label_en);
        $this->assertSame('가능', $fresh->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $field = AvailabilityNetworkField::factory()->create([
            'network_id' => $this->makeNetwork()->id,
            'label_en' => 'Legacy',
            'label_ne' => 'पुरानो',
        ]);

        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $field->translations('label'));

        $fresh = $field->fresh();
        $this->assertSame('Legacy', $fresh->label_en);
        $this->assertSame('पुरानो', $fresh->label_ne);
    }

    public function test_localized_helper_and_model_accessor(): void
    {
        $field = AvailabilityNetworkField::factory()->create([
            'network_id' => $this->makeNetwork()->id,
            'label' => ['en' => 'Stock', 'ne' => 'स्टक'],
        ]);

        App::setLocale('ne');
        $this->assertSame('स्टक', $field->localized('label'));
        $this->assertSame('स्टक', $field->label('ne'));
        $this->assertSame('Stock', $field->label('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $field = AvailabilityNetworkField::factory()->create([
            'network_id' => $this->makeNetwork()->id,
            'label' => ['en' => 'L'],
        ]);

        $this->assertNull($field->fresh()->label_ko);
        $field->setTranslations('label', ['ko' => '서울'])->save();
        $this->assertSame('서울', $field->fresh()->label_ko);
        $this->assertSame('L', $field->fresh()->label_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'availability_network_fields'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'label_en', 'label_ne', 'label_ko',
            'placeholder_en', 'placeholder_ne', 'placeholder_ko',
            'help_en', 'help_ne', 'help_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $field = AvailabilityNetworkField::factory()->create([
            'network_id' => $this->makeNetwork()->id,
            'label_en' => 'Serialize me',
        ]);

        $array = $field->fresh()->toArray();
        foreach (['label', 'placeholder', 'help'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertSame('Serialize me', $array['label_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        AvailabilityNetworkField::factory()->create([
            'network_id' => $this->makeNetwork()->id,
            'label' => ['ne' => 'लेबल मात्र'],
        ]);
    }
}
