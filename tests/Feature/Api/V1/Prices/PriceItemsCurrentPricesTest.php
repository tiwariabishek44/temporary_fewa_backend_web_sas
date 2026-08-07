<?php

namespace Tests\Feature\Api\V1\Prices;

use App\Http\Resources\PriceItemResource;
use App\Models\PriceCategory;
use App\Models\PriceItem;
use App\Models\PriceItemTier;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * A1 — Port price tiers so `current_prices` is resolved from `price_item_tiers`.
 *
 * The new SaaS `PriceItem` carries flat `price_*` columns (100% NULL in the
 * imported tenantlak DB). The real prices live in `price_item_tiers`:
 *
 *   price_item_tiers(
 *     id, price_item_id, tier ENUM('stockist','distributor','wholesale','retail','mrp'),
 *     amount_npr DECIMAL(12,2) NULL, effective_from DATE NULL, effective_to DATE NULL,
 *     is_active TINYINT(1) DEFAULT 1, notes_en TEXT, notes_ne TEXT, timestamps
 *   )
 *
 * These tests assert the ported resolver/relation produce float|null prices
 * from the tier rows, with the flat columns used only as a fallback.
 */
class PriceItemsCurrentPricesTest extends TestCase
{
    use RefreshDatabase;

    private function makeCategory(): PriceCategory
    {
        return PriceCategory::create([
            'name_en'   => 'Beer',
            'name_ne'   => 'बियर',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function makeItem(PriceCategory $category, array $attrs = []): PriceItem
    {
        return PriceItem::create(array_merge([
            'price_category_id' => $category->id,
            'name_en'           => 'Gorkha Strong Beer Can',
            'name_ne'           => 'गोर्खा स्ट्रङ बियर',
            'is_active'         => true,
            'sort_order'        => 0,
        ], $attrs));
    }

    // -----------------------------------------------------------------------
    // current_prices resolves from tier rows, untiered keys null
    // -----------------------------------------------------------------------

    public function test_current_prices_resolved_from_tiers(): void
    {
        $cat = $this->makeCategory();
        $item = $this->makeItem($cat);

        PriceItemTier::create([
            'price_item_id' => $item->id,
            'tier'          => 'distributor',
            'amount_npr'    => 3082.57,
            'is_active'     => true,
        ]);
        PriceItemTier::create([
            'price_item_id' => $item->id,
            'tier'          => 'mrp',
            'amount_npr'    => 4000.00,
            'is_active'     => true,
        ]);

        $item->load('category', 'tiers');
        $result = (new PriceItemResource($item))->toArray(Request::create('/api/v1/prices/items?lang=en'));

        $prices = $result['current_prices'];

        $this->assertIsFloat($prices['distributor']);
        $this->assertSame(3082.57, $prices['distributor']);
        $this->assertSame(4000.0, $prices['mrp']);

        // Untiered keys are null
        $this->assertNull($prices['stockist']);
        $this->assertNull($prices['wholesale']);
        $this->assertNull($prices['retail']);
    }

    // -----------------------------------------------------------------------
    // Item with no tiers and no flat columns → all-null current_prices
    // -----------------------------------------------------------------------

    public function test_item_with_no_tiers_returns_all_null(): void
    {
        $cat = $this->makeCategory();
        $item = $this->makeItem($cat);
        $item->load('category', 'tiers');

        $result = (new PriceItemResource($item))->toArray(Request::create('/api/v1/prices/items?lang=en'));
        $prices = $result['current_prices'];

        $this->assertNull($prices['stockist']);
        $this->assertNull($prices['distributor']);
        $this->assertNull($prices['wholesale']);
        $this->assertNull($prices['retail']);
        $this->assertNull($prices['mrp']);
    }

    // -----------------------------------------------------------------------
    // Inactive tier rows are ignored
    // -----------------------------------------------------------------------

    public function test_inactive_tier_ignored(): void
    {
        $cat = $this->makeCategory();
        $item = $this->makeItem($cat);

        PriceItemTier::create([
            'price_item_id' => $item->id,
            'tier'          => 'retail',
            'amount_npr'    => 999.00,
            'is_active'     => false,
        ]);

        $item->load('category', 'tiers');
        $result = (new PriceItemResource($item))->toArray(Request::create('/api/v1/prices/items?lang=en'));

        $this->assertNull($result['current_prices']['retail']);
    }

    // -----------------------------------------------------------------------
    // Effective-dating: a tier outside its window is ignored
    // -----------------------------------------------------------------------

    public function test_expired_tier_ignored(): void
    {
        $cat = $this->makeCategory();
        $item = $this->makeItem($cat);

        PriceItemTier::create([
            'price_item_id'  => $item->id,
            'tier'           => 'stockist',
            'amount_npr'     => 100.00,
            'is_active'      => true,
            'effective_from' => '2000-01-01',
            'effective_to'   => '2000-12-31',
        ]);

        $item->load('category', 'tiers');
        $result = (new PriceItemResource($item))->toArray(Request::create('/api/v1/prices/items?lang=en'));

        $this->assertNull($result['current_prices']['stockist']);
    }

    // -----------------------------------------------------------------------
    // Flat columns used as a fallback when there are no tier rows at all
    // -----------------------------------------------------------------------

    public function test_flat_columns_used_as_fallback_when_no_tiers(): void
    {
        $cat = $this->makeCategory();
        $item = $this->makeItem($cat, [
            'price_stockist' => 1100.50,
            'price_mrp'      => 1350.25,
        ]);
        $item->load('category', 'tiers');

        $result = (new PriceItemResource($item))->toArray(Request::create('/api/v1/prices/items?lang=en'));
        $prices = $result['current_prices'];

        $this->assertIsFloat($prices['stockist']);
        $this->assertSame(1100.5, $prices['stockist']);
        $this->assertSame(1350.25, $prices['mrp']);
        $this->assertNull($prices['distributor']);
    }

    // -----------------------------------------------------------------------
    // Tiers win over flat columns for the same tier key
    // -----------------------------------------------------------------------

    public function test_tier_value_wins_over_flat_column(): void
    {
        $cat = $this->makeCategory();
        $item = $this->makeItem($cat, [
            'price_stockist' => 100.00,
        ]);

        PriceItemTier::create([
            'price_item_id' => $item->id,
            'tier'          => 'stockist',
            'amount_npr'    => 555.55,
            'is_active'     => true,
        ]);

        $item->load('category', 'tiers');
        $result = (new PriceItemResource($item))->toArray(Request::create('/api/v1/prices/items?lang=en'));

        $this->assertSame(555.55, $result['current_prices']['stockist']);
    }
}
