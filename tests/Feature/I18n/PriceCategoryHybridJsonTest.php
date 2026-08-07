<?php

namespace Tests\Feature\I18n;

use App\Http\Resources\PriceCategoryResource;
use App\Models\PriceCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `price_categories` (base: name). `name_en`
 * was NOT NULL, `name_ne` nullable. Verifies the price-catalog editor's write
 * path (JSON base) and byte-parity of the price API resource for en/ne.
 */
class PriceCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $cat = PriceCategory::create([
            'name' => ['en' => 'Whisky', 'ne' => 'ह्विस्की', 'ko' => '위스키'],
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->assertDatabaseHas('price_categories', [
            'id' => $cat->id,
            'name_en' => 'Whisky',
            'name_ne' => 'ह्विस्की',
            'name_ko' => '위스키',
        ]);

        $fresh = $cat->fresh();
        $this->assertSame('Whisky', $fresh->name_en);
        $this->assertSame('ह्विस्की', $fresh->name_ne);
        $this->assertSame('위스키', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $cat = PriceCategory::create(['name_en' => 'Rum', 'name_ne' => 'रम']);

        $this->assertSame(['en' => 'Rum', 'ne' => 'रम'], $cat->translations('name'));
        $this->assertSame('Rum', $cat->fresh()->name_en);
        $this->assertSame('रम', $cat->fresh()->name_ne);
    }

    public function test_localized_and_ko_via_set_translations(): void
    {
        $cat = PriceCategory::create(['name' => ['en' => 'Beer', 'ne' => 'बियर']]);

        App::setLocale('ne');
        $this->assertSame('बियर', $cat->localized('name'));
        $this->assertSame('बियर', $cat->localizedName('ne'));
        App::setLocale('en');
        $this->assertSame('Beer', $cat->localized('name'));

        $this->assertNull($cat->fresh()->name_ko);
        $cat->setTranslations('name', ['ko' => '맥주'])->save();
        $this->assertSame('맥주', $cat->fresh()->name_ko);
        $this->assertSame('Beer', $cat->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'price_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $cat = PriceCategory::create(['name_en' => 'X', 'name_ne' => 'ने']);
        $this->assertArrayNotHasKey('name', $cat->fresh()->toArray());
        $this->assertArrayHasKey('name_en', $cat->fresh()->toArray());
    }

    public function test_api_resource_byte_parity_for_en_and_ne(): void
    {
        $cat = PriceCategory::create(['name' => ['en' => 'Whisky', 'ne' => 'ह्विस्की']]);

        $en = (new PriceCategoryResource($cat->fresh()))->toArray(Request::create('/', 'GET', ['lang' => 'en']));
        $ne = (new PriceCategoryResource($cat->fresh()))->toArray(Request::create('/', 'GET', ['lang' => 'ne']));

        $this->assertSame(['id' => $cat->id, 'name' => 'Whisky', 'name_en' => 'Whisky', 'name_ne' => 'ह्विस्की'], $en);
        $this->assertSame(['id' => $cat->id, 'name' => 'ह्विस्की', 'name_en' => 'Whisky', 'name_ne' => 'ह्विस्की'], $ne);
    }

    public function test_not_null_base_without_en_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        PriceCategory::create(['name' => ['ne' => 'नाम मात्र']]);
    }
}
