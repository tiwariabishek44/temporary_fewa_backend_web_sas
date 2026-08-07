<?php

namespace Tests\Feature\PriceList\Api;

use App\Http\Controllers\Api\V1\Prices\PriceItemController;
use App\Http\Resources\PriceItemResource;
use App\Models\PriceCategory;
use App\Models\PriceItem;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for PriceItemResource and PriceItemController.
 *
 * Tenant API routes return 404 in test without full tenant context (known
 * limitation). Tests run at the Resource + controller level directly.
 */
class PriceItemApiTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function makeActiveCategory(array $attrs = []): PriceCategory
    {
        return PriceCategory::create(array_merge([
            'name_en'   => 'Whisky',
            'name_ne'   => 'ह्विस्की',
            'is_active' => true,
            'sort_order' => 1,
        ], $attrs));
    }

    private function makeItem(PriceCategory $category, array $attrs = []): PriceItem
    {
        return PriceItem::create(array_merge([
            'price_category_id' => $category->id,
            'name_en'           => 'Old Durbar',
            'name_ne'           => 'ओल्ड दरबार',
            'brand'             => 'Khukuri',
            'pack_size'         => '750ml',
            'price_stockist'    => 1100.00,
            'price_distributor' => 1150.00,
            'price_wholesale'   => 1200.00,
            'price_retail'      => 1250.00,
            'price_mrp'         => 1350.00,
            'is_active'         => true,
            'sort_order'        => 0,
        ], $attrs));
    }

    // -----------------------------------------------------------------------
    // Envelope: data.items + flat meta
    // -----------------------------------------------------------------------

    public function test_index_returns_data_items_and_flat_cursor_meta(): void
    {
        $cat = $this->makeActiveCategory();
        $this->makeItem($cat);

        $request = Request::create('/api/v1/prices/items?lang=en');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $this->assertNull($data['error']);
        $this->assertArrayHasKey('items', $data['data']);
        $this->assertIsArray($data['data']['items']);

        // Flat meta — NOT meta.cursors.*
        $this->assertArrayHasKey('next_cursor', $data['meta']);
        $this->assertArrayHasKey('prev_cursor', $data['meta']);
        $this->assertArrayHasKey('page_size', $data['meta']);
        $this->assertArrayNotHasKey('cursors', $data['meta']);
        $this->assertSame(12, $data['meta']['page_size']);
    }

    // -----------------------------------------------------------------------
    // Item shape
    // -----------------------------------------------------------------------

    public function test_item_shape_has_required_keys(): void
    {
        $cat = $this->makeActiveCategory();
        $this->makeItem($cat);

        $request = Request::create('/api/v1/prices/items?lang=en');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $item = $data['data']['items'][0];

        $this->assertArrayHasKey('id', $item);
        $this->assertArrayHasKey('name', $item);
        $this->assertArrayHasKey('brand', $item);
        $this->assertArrayHasKey('pack_size', $item);
        $this->assertArrayHasKey('category', $item);
        $this->assertArrayHasKey('current_prices', $item);
        $this->assertArrayHasKey('last_updated', $item);

        // Category nested shape
        $this->assertIsArray($item['category']);
        $this->assertArrayHasKey('id', $item['category']);
        $this->assertArrayHasKey('name', $item['category']);

        // current_prices nested shape
        $this->assertArrayHasKey('stockist', $item['current_prices']);
        $this->assertArrayHasKey('distributor', $item['current_prices']);
        $this->assertArrayHasKey('wholesale', $item['current_prices']);
        $this->assertArrayHasKey('retail', $item['current_prices']);
        $this->assertArrayHasKey('mrp', $item['current_prices']);
    }

    // -----------------------------------------------------------------------
    // Float assertion — CRITICAL: MySQL decimal → PDO string → must be (float)
    // -----------------------------------------------------------------------

    public function test_prices_are_floats_not_strings(): void
    {
        $cat = $this->makeActiveCategory();
        // Use fractional prices to force float JSON encoding (whole numbers encode as int)
        $this->makeItem($cat, [
            'price_stockist'    => 1100.50,
            'price_distributor' => 1150.25,
            'price_wholesale'   => 1200.75,
            'price_retail'      => 1250.50,
            'price_mrp'         => 1350.25,
        ]);

        $request = Request::create('/api/v1/prices/items?lang=en');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $prices = $data['data']['items'][0]['current_prices'];

        // Fractional values guarantee PHP float type after json_decode
        $this->assertIsFloat($prices['stockist']);
        $this->assertIsFloat($prices['distributor']);
        $this->assertIsFloat($prices['wholesale']);
        $this->assertIsFloat($prices['retail']);
        $this->assertIsFloat($prices['mrp']);

        $this->assertSame(1100.5, $prices['stockist']);
        $this->assertSame(1350.25, $prices['mrp']);

        // Verify the resource (float) cast: raw model has decimal:2 string, resource casts to float
        $item = \App\Models\PriceItem::first();
        $item->load('category');
        $req = Request::create('/api/v1/prices/items?lang=en');
        $result = (new \App\Http\Resources\PriceItemResource($item))->toArray($req);
        $this->assertIsFloat($result['current_prices']['stockist']);
        $this->assertIsFloat($result['current_prices']['mrp']);
    }

    // -----------------------------------------------------------------------
    // Null prices stay null (not "0.00" or 0.0)
    // -----------------------------------------------------------------------

    public function test_null_prices_remain_null(): void
    {
        $cat = $this->makeActiveCategory();
        $this->makeItem($cat, [
            'price_stockist'    => null,
            'price_distributor' => null,
            'price_wholesale'   => null,
            'price_retail'      => null,
            'price_mrp'         => null,
        ]);

        $request = Request::create('/api/v1/prices/items?lang=en');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $prices = $data['data']['items'][0]['current_prices'];

        $this->assertNull($prices['stockist']);
        $this->assertNull($prices['distributor']);
        $this->assertNull($prices['wholesale']);
        $this->assertNull($prices['retail']);
        $this->assertNull($prices['mrp']);
    }

    // -----------------------------------------------------------------------
    // category_id filter
    // -----------------------------------------------------------------------

    public function test_category_id_filter(): void
    {
        $cat1 = $this->makeActiveCategory(['name_en' => 'Whisky', 'sort_order' => 1]);
        $cat2 = $this->makeActiveCategory(['name_en' => 'Rum', 'sort_order' => 2]);

        $this->makeItem($cat1, ['name_en' => 'Whisky Item']);
        $this->makeItem($cat2, ['name_en' => 'Rum Item']);

        $request = Request::create('/api/v1/prices/items?lang=en&category_id='.$cat1->id);
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $items = $data['data']['items'];

        $this->assertCount(1, $items);
        $this->assertSame('Whisky Item', $items[0]['name']);
    }

    // -----------------------------------------------------------------------
    // q search filter (name_en, name_ne, brand)
    // -----------------------------------------------------------------------

    public function test_q_filter_matches_name_en(): void
    {
        $cat = $this->makeActiveCategory();
        $this->makeItem($cat, ['name_en' => 'Old Durbar Reserve']);
        $this->makeItem($cat, ['name_en' => 'Khukuri Rum']);

        $request = Request::create('/api/v1/prices/items?lang=en&q=Durbar');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $items = $data['data']['items'];

        $this->assertCount(1, $items);
        $this->assertSame('Old Durbar Reserve', $items[0]['name']);
    }

    public function test_q_filter_matches_brand(): void
    {
        $cat = $this->makeActiveCategory();
        $this->makeItem($cat, ['name_en' => 'Item A', 'brand' => 'Khukuri']);
        $this->makeItem($cat, ['name_en' => 'Item B', 'brand' => 'Gorkha']);

        $request = Request::create('/api/v1/prices/items?lang=en&q=Khukuri');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $items = $data['data']['items'];

        $this->assertCount(1, $items);
        $this->assertSame('Item A', $items[0]['name']);
    }

    // -----------------------------------------------------------------------
    // Inactive items excluded
    // -----------------------------------------------------------------------

    public function test_inactive_items_excluded_from_index(): void
    {
        $cat = $this->makeActiveCategory();
        $this->makeItem($cat, ['name_en' => 'Active Item', 'is_active' => true]);
        $this->makeItem($cat, ['name_en' => 'Inactive Item', 'is_active' => false]);

        $request = Request::create('/api/v1/prices/items?lang=en');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $items = $data['data']['items'];

        $this->assertCount(1, $items);
        $this->assertSame('Active Item', $items[0]['name']);
    }

    // -----------------------------------------------------------------------
    // Items with inactive category excluded
    // -----------------------------------------------------------------------

    public function test_items_with_inactive_category_excluded(): void
    {
        $activecat  = $this->makeActiveCategory(['name_en' => 'Active Cat', 'is_active' => true]);
        $inactiveCat = $this->makeActiveCategory(['name_en' => 'Inactive Cat', 'is_active' => false]);

        $this->makeItem($activecat, ['name_en' => 'Visible Item']);
        $this->makeItem($inactiveCat, ['name_en' => 'Hidden Item']);

        $request = Request::create('/api/v1/prices/items?lang=en');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $items = $data['data']['items'];

        $this->assertCount(1, $items);
        $this->assertSame('Visible Item', $items[0]['name']);
    }

    // -----------------------------------------------------------------------
    // Cursor pagination — page_size param
    // -----------------------------------------------------------------------

    public function test_page_size_limits_results(): void
    {
        $cat = $this->makeActiveCategory();
        for ($i = 1; $i <= 5; $i++) {
            $this->makeItem($cat, ['name_en' => "Item {$i}", 'sort_order' => $i]);
        }

        $request = Request::create('/api/v1/prices/items?lang=en&page_size=2');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $this->assertCount(2, $data['data']['items']);
        $this->assertSame(2, $data['meta']['page_size']);
        $this->assertNotNull($data['meta']['next_cursor']);
    }

    // -----------------------------------------------------------------------
    // Locale: lang=ne localizes name
    // -----------------------------------------------------------------------

    public function test_lang_ne_localizes_item_name(): void
    {
        $cat = $this->makeActiveCategory(['name_ne' => 'ह्विस्की']);
        $this->makeItem($cat, ['name_en' => 'Whisky', 'name_ne' => 'ह्विस्की आइटम']);

        $request = Request::create('/api/v1/prices/items?lang=ne');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $item = $data['data']['items'][0];

        $this->assertSame('ह्विस्की आइटम', $item['name']);
        $this->assertSame('ह्विस्की', $item['category']['name']);
    }

    // -----------------------------------------------------------------------
    // Resource: last_updated is ISO8601 string
    // -----------------------------------------------------------------------

    public function test_last_updated_is_iso8601_string(): void
    {
        $cat = $this->makeActiveCategory();
        $this->makeItem($cat);

        $request = Request::create('/api/v1/prices/items?lang=en');
        $controller = new PriceItemController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);
        $lastUpdated = $data['data']['items'][0]['last_updated'];

        $this->assertIsString($lastUpdated);
        // ISO 8601 format: contains T separator and timezone
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $lastUpdated);
    }

    // -----------------------------------------------------------------------
    // PriceItemResource direct shape test
    // -----------------------------------------------------------------------

    public function test_item_resource_direct_shape(): void
    {
        $cat = $this->makeActiveCategory(['name_en' => 'Rum', 'name_ne' => 'रम']);
        $item = $this->makeItem($cat, [
            'name_en'           => 'Khukuri Rum',
            'name_ne'           => 'खुकुरी रम',
            'brand'             => 'Khukuri',
            'pack_size'         => '750ml',
            'price_stockist'    => 850.00,
            'price_distributor' => 900.00,
            'price_wholesale'   => 950.00,
            'price_retail'      => 990.00,
            'price_mrp'         => 1050.00,
        ]);
        $item->load('category');

        $request = Request::create('/api/v1/prices/items?lang=en');
        $result = (new PriceItemResource($item))->toArray($request);

        $this->assertSame($item->id, $result['id']);
        $this->assertSame('Khukuri Rum', $result['name']);
        $this->assertSame('Khukuri', $result['brand']);
        $this->assertSame('750ml', $result['pack_size']);
        $this->assertIsArray($result['category']);
        $this->assertSame('Rum', $result['category']['name']);
        $this->assertIsFloat($result['current_prices']['stockist']);
        $this->assertSame(850.0, $result['current_prices']['stockist']);
        $this->assertSame(1050.0, $result['current_prices']['mrp']);
    }
}
