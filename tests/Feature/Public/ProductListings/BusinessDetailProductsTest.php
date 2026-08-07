<?php

namespace Tests\Feature\Public\ProductListings;

use App\Http\Controllers\Web\PublicBusinessShowController;
use App\Http\Middleware\EnsureTenantNotSuspended;
use App\Http\Middleware\InitializeTenancyForWebRequests;
use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that the business directory detail page surfaces active products
 * for the business when the product_listings module is enabled, and excludes
 * non-active (e.g. pending) products.
 */
class BusinessDetailProductsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();

        // Bypass tenancy domain guards — same pattern as PublicBusinessShowTest.
        $this->withoutMiddleware([
            InitializeTenancyForWebRequests::class,
            EnsureTenantNotSuspended::class,
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);
    }

    private function enableProductListingsModule(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.product_listings'],
            ['value_bool' => true],
        );
        Settings::flushCache();
    }

    public function test_active_product_appears_in_view_data_when_module_enabled(): void
    {
        $this->enableProductListingsModule();

        $business = BusinessListing::factory()->create();
        $active = ProductListing::factory()->for($business, 'businessListing')->active()->create(['name' => 'Active Widget']);

        $view = (new PublicBusinessShowController())->__invoke($business);
        $products = $view->getData()['products'];

        $this->assertTrue(
            $products->contains('id', $active->id),
            'Active product should appear in the products view variable',
        );
    }

    public function test_pending_product_is_excluded_from_view_data(): void
    {
        $this->enableProductListingsModule();

        $business = BusinessListing::factory()->create();
        ProductListing::factory()->for($business, 'businessListing')->pending()->create(['name' => 'Pending Widget']);

        $view = (new PublicBusinessShowController())->__invoke($business);
        $products = $view->getData()['products'];

        $this->assertTrue(
            $products->isEmpty(),
            'Pending product must not appear in the products view variable',
        );
    }
}
