<?php

namespace Tests\Feature\I18n;

use App\Http\Resources\BusinessFieldDefinitionResource;
use App\Models\BusinessListingFieldDefinition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `business_listing_field_definitions`
 * (base: label). Both `label_en`/`label_ne` were NOT NULL. Verifies the field
 * builder's write path + byte-parity of the directory field-definition API
 * resource for en/ne.
 */
class BusinessListingFieldDefinitionHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function make(array $attrs = []): BusinessListingFieldDefinition
    {
        return BusinessListingFieldDefinition::create(array_merge([
            'key' => 'k_'.Str::lower(Str::random(6)),
            'label' => ['en' => 'Owner Name', 'ne' => 'मालिकको नाम'],
            'type' => BusinessListingFieldDefinition::TYPE_TEXT,
            'sort_order' => 10,
        ], $attrs));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $def = $this->make(['label' => ['en' => 'Owner Name', 'ne' => 'मालिकको नाम', 'ko' => '이름']]);

        $this->assertDatabaseHas('business_listing_field_definitions', [
            'id' => $def->id,
            'label_en' => 'Owner Name',
            'label_ne' => 'मालिकको नाम',
            'label_ko' => '이름',
        ]);

        $this->assertSame('Owner Name', $def->fresh()->label_en);
        $this->assertSame('이름', $def->fresh()->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $def = BusinessListingFieldDefinition::create([
            'key' => 'k_'.Str::lower(Str::random(6)),
            'label_en' => 'Email', 'label_ne' => 'इमेल',
            'type' => BusinessListingFieldDefinition::TYPE_EMAIL, 'sort_order' => 20,
        ]);

        $this->assertSame(['en' => 'Email', 'ne' => 'इमेल'], $def->translations('label'));
        $this->assertSame('इमेल', $def->fresh()->label_ne);
    }

    public function test_localized_and_ko(): void
    {
        $def = $this->make();

        App::setLocale('ne');
        $this->assertSame('मालिकको नाम', $def->localized('label'));

        $def->setTranslations('label', ['ko' => '이름'])->save();
        $this->assertSame('이름', $def->fresh()->label_ko);
        $this->assertSame('Owner Name', $def->fresh()->label_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'business_listing_field_definitions'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['label_en', 'label_ne', 'label_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $def = $this->make();
        $this->assertArrayNotHasKey('label', $def->fresh()->toArray());
        $this->assertArrayHasKey('label_en', $def->fresh()->toArray());
    }

    public function test_api_resource_byte_parity_for_en_and_ne(): void
    {
        $def = $this->make();

        $en = (new BusinessFieldDefinitionResource($def->fresh()))->toArray(Request::create('/', 'GET', ['lang' => 'en']));
        $ne = (new BusinessFieldDefinitionResource($def->fresh()))->toArray(Request::create('/', 'GET', ['lang' => 'ne']));

        $this->assertSame('Owner Name', $en['label']);
        $this->assertSame('मालिकको नाम', $ne['label']);
        $this->assertSame('Owner Name', $en['label_en']);
        $this->assertSame('मालिकको नाम', $en['label_ne']);
        $this->assertSame($en['label_en'], $ne['label_en']);
        $this->assertSame($en['label_ne'], $ne['label_ne']);
    }

    public function test_not_null_base_without_en_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        BusinessListingFieldDefinition::create([
            'key' => 'k_'.Str::lower(Str::random(6)),
            'label' => ['ne' => 'नाम मात्र'],
            'type' => BusinessListingFieldDefinition::TYPE_TEXT,
        ]);
    }
}
