<?php

namespace Tests\Feature\I18n;

use App\Models\DocumentType;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `document_types` (bases: name,
 * description). `name_en` was NOT NULL, so a `name` base without an `en` value
 * throws the trait's clear guard exception.
 */
class DocumentTypeHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $type = DocumentType::create([
            'code' => 'pan',
            'name' => ['en' => 'PAN Card', 'ne' => 'प्यान कार्ड', 'ko' => '팬 카드'],
            'description' => ['en' => 'Tax ID', 'ne' => 'कर परिचय'],
            'allowed_mime' => ['application/pdf'],
            'max_size_kb' => 2048,
            'order_index' => 10,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('document_types', [
            'id' => $type->id,
            'name_en' => 'PAN Card',
            'name_ne' => 'प्यान कार्ड',
            'name_ko' => '팬 카드',
            'description_en' => 'Tax ID',
            'description_ne' => 'कर परिचय',
        ]);

        $fresh = $type->fresh();
        $this->assertSame('PAN Card', $fresh->name_en);
        $this->assertSame('팬 카드', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $type = DocumentType::factory()->create([
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
            'description_en' => 'Legacy desc',
        ]);

        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $type->translations('name'));

        $fresh = $type->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
        $this->assertSame('Legacy desc', $fresh->description_en);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $type = DocumentType::create([
            'code' => 'reg',
            'name' => ['en' => 'English', 'ne' => 'नेपाली'],
            // description only has EN -> falls back to EN when NE requested.
            'description' => ['en' => 'Only EN'],
            'max_size_kb' => 2048,
            'order_index' => 10,
            'is_active' => true,
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $type->localized('name'));
        $this->assertSame('Only EN', $type->localized('description'));

        App::setLocale('en');
        $this->assertSame('English', $type->localized('name'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $type = DocumentType::factory()->create(['name_en' => 'N', 'name_ne' => null]);

        $this->assertNull($type->fresh()->name_ko);

        $type->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $type->fresh()->name_ko);
        $this->assertSame('N', $type->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_types'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'name_en', 'name_ne', 'name_ko',
            'description_en', 'description_ne', 'description_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $type = DocumentType::factory()->create(['name_en' => 'Serialize me']);

        $array = $type->fresh()->toArray();
        foreach (['name', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        DocumentType::create([
            'code' => 'no-en',
            'name' => ['ne' => 'नाम मात्र'],
            'max_size_kb' => 2048,
            'order_index' => 10,
            'is_active' => true,
        ]);
    }
}
