<?php

namespace Tests\Feature\I18n;

use App\Models\PriceItem;
use App\Models\PriceItemTier;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `price_item_tiers` (base: notes). Both
 * `notes_en`/`notes_ne` were nullable TEXT — no required-locale guard. The
 * numeric `amount_npr` and effective-date columns are untouched.
 */
class PriceItemTierHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeItem(): PriceItem
    {
        return PriceItem::create(['name' => ['en' => 'Parent Item']]);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $tier = PriceItemTier::create([
            'price_item_id' => $this->makeItem()->id,
            'tier' => 'retail',
            'amount_npr' => 999.50,
            'is_active' => true,
            'notes' => ['en' => 'Festival rate', 'ne' => 'चाडपर्व दर', 'ko' => '축제'],
        ]);

        $this->assertDatabaseHas('price_item_tiers', [
            'id' => $tier->id,
            'notes_en' => 'Festival rate',
            'notes_ne' => 'चाडपर्व दर',
            'notes_ko' => '축제',
        ]);

        $fresh = $tier->fresh();
        $this->assertSame('Festival rate', $fresh->notes_en);
        $this->assertSame('चाडपर्व दर', $fresh->notes_ne);
        $this->assertSame('999.50', $fresh->amount_npr);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $tier = PriceItemTier::create([
            'price_item_id' => $this->makeItem()->id,
            'tier' => 'mrp',
            'notes_en' => 'MRP note',
            'notes_ne' => 'एमआरपी',
        ]);

        $this->assertSame(['en' => 'MRP note', 'ne' => 'एमआरपी'], $tier->translations('notes'));
        $this->assertSame('एमआरपी', $tier->fresh()->notes_ne);
    }

    public function test_nullable_base_and_ko(): void
    {
        // notes is fully optional — a tier with no notes is valid.
        $tier = PriceItemTier::create([
            'price_item_id' => $this->makeItem()->id,
            'tier' => 'wholesale',
        ]);

        $this->assertNull($tier->fresh()->notes_en);
        $this->assertNull($tier->fresh()->notes_ne);

        $tier->setTranslations('notes', ['ko' => '도매'])->save();
        App::setLocale('ko');
        $this->assertSame('도매', $tier->fresh()->notes_ko);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'price_item_tiers'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['notes_en', 'notes_ne', 'notes_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $tier = PriceItemTier::create([
            'price_item_id' => $this->makeItem()->id,
            'tier' => 'stockist',
            'notes_en' => 'x',
        ]);
        $this->assertArrayNotHasKey('notes', $tier->fresh()->toArray());
    }
}
