<?php

namespace Tests\Feature\PriceList\Api;

use App\Http\Controllers\Api\V1\Prices\PriceCategoryController;
use App\Http\Resources\PriceCategoryResource;
use App\Models\PriceCategory;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for PriceCategoryResource and PriceCategoryController.
 *
 * Tenant API routes return 404 in test without full tenant context (known
 * limitation — reference_tenant_api_tests_404_locally.md). We test at the
 * Resource + controller level directly.
 */
class PriceCategoryApiTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function makeCategory(array $attrs = []): PriceCategory
    {
        return PriceCategory::create(array_merge([
            'name_en'    => 'Test Category',
            'name_ne'    => 'परीक्षण श्रेणी',
            'is_active'  => true,
            'sort_order' => 0,
        ], $attrs));
    }

    // -----------------------------------------------------------------------
    // Bare list: data is a plain array, not data.items
    // -----------------------------------------------------------------------

    public function test_index_returns_bare_list_in_data(): void
    {
        $this->makeCategory(['name_en' => 'Whisky', 'sort_order' => 1]);
        $this->makeCategory(['name_en' => 'Rum', 'sort_order' => 2]);

        $request = Request::create('/api/v1/prices/categories?lang=en');
        $controller = new PriceCategoryController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $this->assertNull($data['error']);
        // data must be a plain array (bare list), not an object with 'items' key
        $this->assertIsArray($data['data']);
        $this->assertArrayNotHasKey('items', $data['data']);
        $this->assertCount(2, $data['data']);
        $this->assertArrayHasKey('id', $data['data'][0]);
        $this->assertArrayHasKey('name', $data['data'][0]);
    }

    // -----------------------------------------------------------------------
    // only_active filter
    // -----------------------------------------------------------------------

    public function test_index_returns_only_active_by_default(): void
    {
        $this->makeCategory(['name_en' => 'Active', 'is_active' => true]);
        $this->makeCategory(['name_en' => 'Inactive', 'is_active' => false]);

        $request = Request::create('/api/v1/prices/categories?lang=en');
        $controller = new PriceCategoryController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $this->assertCount(1, $data['data']);
        $this->assertSame('Active', $data['data'][0]['name']);
    }

    public function test_index_with_only_active_false_returns_all(): void
    {
        $this->makeCategory(['name_en' => 'Active', 'is_active' => true]);
        $this->makeCategory(['name_en' => 'Inactive', 'is_active' => false]);

        $request = Request::create('/api/v1/prices/categories?lang=en&only_active=0');
        $controller = new PriceCategoryController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $this->assertCount(2, $data['data']);
    }

    // -----------------------------------------------------------------------
    // Nepali locale localizes the name field
    // -----------------------------------------------------------------------

    public function test_lang_ne_localizes_name(): void
    {
        $this->makeCategory(['name_en' => 'Whisky', 'name_ne' => 'ह्विस्की']);

        $request = Request::create('/api/v1/prices/categories?lang=ne');
        $controller = new PriceCategoryController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $this->assertSame('ह्विस्की', $data['data'][0]['name']);
        $this->assertSame('Whisky', $data['data'][0]['name_en']);
        $this->assertSame('ह्विस्की', $data['data'][0]['name_ne']);
    }

    // -----------------------------------------------------------------------
    // Category resource shape
    // -----------------------------------------------------------------------

    public function test_category_resource_shape(): void
    {
        $cat = $this->makeCategory([
            'name_en'    => 'Beer',
            'name_ne'    => 'बियर',
            'sort_order' => 3,
        ]);

        $request = Request::create('/api/v1/prices/categories?lang=en');
        $result = (new PriceCategoryResource($cat))->toArray($request);

        $this->assertArrayHasKey('id', $result);
        $this->assertArrayHasKey('name', $result);
        $this->assertArrayHasKey('name_en', $result);
        $this->assertArrayHasKey('name_ne', $result);
        $this->assertSame($cat->id, $result['id']);
        $this->assertSame('Beer', $result['name']);
        $this->assertSame('Beer', $result['name_en']);
        $this->assertSame('बियर', $result['name_ne']);
    }

    // -----------------------------------------------------------------------
    // Ordering: sort_order asc then id asc
    // -----------------------------------------------------------------------

    public function test_index_returns_categories_ordered_by_sort_order(): void
    {
        $this->makeCategory(['name_en' => 'C', 'sort_order' => 3]);
        $this->makeCategory(['name_en' => 'A', 'sort_order' => 1]);
        $this->makeCategory(['name_en' => 'B', 'sort_order' => 2]);

        $request = Request::create('/api/v1/prices/categories?lang=en');
        $controller = new PriceCategoryController;
        $response = $controller->index($request);

        $data = json_decode($response->getContent(), true);

        $names = array_column($data['data'], 'name');
        $this->assertSame(['A', 'B', 'C'], $names);
    }
}
