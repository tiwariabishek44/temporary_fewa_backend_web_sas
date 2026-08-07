<?php

namespace Tests\Feature\I18n;

use App\Models\NcdaBusinessCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `ncda_business_categories` (base: name).
 * Both `name_en`/`name_ne` were NOT NULL. Tenant-specific fork of
 * business_categories — same recipe.
 */
class NcdaBusinessCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $cat = NcdaBusinessCategory::create([
            'name' => ['en' => 'Retail', 'ne' => 'खुद्रा', 'ko' => '소매'],
            'slug' => 'retail-'.Str::lower(Str::random(4)),
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('ncda_business_categories', [
            'id' => $cat->id,
            'name_en' => 'Retail',
            'name_ne' => 'खुद्रा',
            'name_ko' => '소매',
        ]);

        $this->assertSame('Retail', $cat->fresh()->name_en);
        $this->assertSame('소매', $cat->fresh()->name_ko);
    }

    public function test_factory_legacy_suffix_write_routes_into_json(): void
    {
        $cat = NcdaBusinessCategory::factory()->create([
            'name_en' => 'Suppliers', 'name_ne' => 'आपूर्तिकर्ता',
        ]);

        $this->assertSame(['en' => 'Suppliers', 'ne' => 'आपूर्तिकर्ता'], $cat->translations('name'));
        $this->assertSame('आपूर्तिकर्ता', $cat->fresh()->name_ne);
    }

    public function test_localized_and_ko(): void
    {
        $cat = NcdaBusinessCategory::create([
            'name' => ['en' => 'Manufacturer', 'ne' => 'उत्पादक'],
            'slug' => 'mfr-'.Str::lower(Str::random(4)),
        ]);

        App::setLocale('ne');
        $this->assertSame('उत्पादक', $cat->localized('name'));
        App::setLocale('en');
        $this->assertSame('Manufacturer', $cat->localized('name'));

        $cat->setTranslations('name', ['ko' => '제조'])->save();
        $this->assertSame('제조', $cat->fresh()->name_ko);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ncda_business_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $cat = NcdaBusinessCategory::factory()->create();
        $this->assertArrayNotHasKey('name', $cat->fresh()->toArray());
        $this->assertArrayHasKey('name_en', $cat->fresh()->toArray());
    }

    public function test_not_null_base_without_en_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        NcdaBusinessCategory::create([
            'name' => ['ne' => 'नाम मात्र'],
            'slug' => 'x-'.Str::lower(Str::random(4)),
        ]);
    }
}
