<?php
// tests/Unit/Policies/ProductListingPolicyTest.php
namespace Tests\Unit\Policies;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\User;
use App\Policies\ProductListingPolicy;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductListingPolicyTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_only_business_owner_can_update_and_delete(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $business = BusinessListing::factory()->create(['user_id' => $owner->id]);
        $product = ProductListing::factory()->for($business)->active()->create();

        $policy = new ProductListingPolicy();
        $this->assertTrue($policy->update($owner, $product));
        $this->assertTrue($policy->delete($owner, $product));
        $this->assertFalse($policy->update($other, $product));
        $this->assertFalse($policy->delete($other, $product));
    }
}
