<?php
// tests/Unit/Models/ProductListingTest.php
namespace Tests\Unit\Models;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductListingTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_status_helpers_and_active_scope(): void
    {
        $business = BusinessListing::factory()->create();

        $pending = ProductListing::factory()->for($business)->pending()->create();
        $active = ProductListing::factory()->for($business)->active()->create();

        $this->assertTrue($pending->isPending());
        $this->assertTrue($active->isActive());
        $this->assertSame(1, ProductListing::query()->active()->count());
        $this->assertSame($business->id, $active->businessListing->id);
    }
}
