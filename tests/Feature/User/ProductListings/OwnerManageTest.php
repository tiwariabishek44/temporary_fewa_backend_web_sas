<?php
// tests/Feature/User/ProductListings/OwnerManageTest.php
namespace Tests\Feature\User\ProductListings;

use App\Livewire\User\ProductListings\Index;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class OwnerManageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_owner_creates_product_in_pending(): void
    {
        $owner = User::factory()->create();
        BusinessListing::factory()->create(['user_id' => $owner->id]);
        $this->actingAs($owner, 'web');

        Livewire::test(Index::class)
            ->call('openCreate')
            ->set('name', 'Handmade Mug')->set('price', 450)->set('is_available', true)
            ->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('product_listings', ['name' => 'Handmade Mug', 'status' => ProductListing::STATUS_PENDING]);
    }

    public function test_user_without_active_business_is_forbidden(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        Livewire::test(Index::class)->assertForbidden();
    }
}
