<?php

namespace Tests\Feature\I18n;

use App\Models\PriceItem;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `price_items` (base: name). `name_en` was
 * NOT NULL, `name_ne` nullable. Numeric price columns are untouched.
 */
class PriceItemHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_and_prices_untouched(): void
    {
        $item = PriceItem::create([
            'name' => ['en' => 'Old Durbar', 'ne' => 'ओल्ड दरबार', 'ko' => '올드'],
            'price_retail' => 1250.00,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('price_items', [
            'id' => $item->id,
            'name_en' => 'Old Durbar',
            'name_ne' => 'ओल्ड दरबार',
            'name_ko' => '올드',
        ]);

        $fresh = $item->fresh();
        $this->assertSame('Old Durbar', $fresh->name_en);
        $this->assertSame('ओल्ड दरबार', $fresh->name_ne);
        $this->assertSame('1250.00', $fresh->price_retail);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $item = PriceItem::create(['name_en' => 'Khukuri Rum', 'name_ne' => 'खुकुरी रम']);
        $this->assertSame(['en' => 'Khukuri Rum', 'ne' => 'खुकुरी रम'], $item->translations('name'));
        $this->assertSame('खुकुरी रम', $item->fresh()->name_ne);
    }

    public function test_localized_and_ko(): void
    {
        $item = PriceItem::create(['name' => ['en' => 'Gorkha', 'ne' => 'गोर्खा']]);

        App::setLocale('ne');
        $this->assertSame('गोर्खा', $item->localized('name'));
        $this->assertSame('गोर्खा', $item->localizedName('ne'));

        $item->setTranslations('name', ['ko' => '고르카'])->save();
        $this->assertSame('고르카', $item->fresh()->name_ko);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'price_items'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $item = PriceItem::create(['name_en' => 'X', 'name_ne' => 'ने']);
        $this->assertArrayNotHasKey('name', $item->fresh()->toArray());
        $this->assertArrayHasKey('name_en', $item->fresh()->toArray());
    }

    public function test_not_null_base_without_en_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        PriceItem::create(['name' => ['ne' => 'नाम मात्र']]);
    }
}
