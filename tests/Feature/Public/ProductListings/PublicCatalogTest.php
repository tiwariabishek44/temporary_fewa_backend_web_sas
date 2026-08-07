<?php
// tests/Feature/Public/ProductListings/PublicCatalogTest.php
namespace Tests\Feature\Public\ProductListings;

use App\Livewire\Public\ProductListings\Index;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class PublicCatalogTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();
    }

    public function test_catalog_shows_only_active_products(): void
    {
        $business = BusinessListing::factory()->create();
        ProductListing::factory()->for($business)->active()->create(['name' => 'Visible Widget']);
        ProductListing::factory()->for($business)->pending()->create(['name' => 'Hidden Widget']);

        Livewire::test(Index::class)->assertSee('Visible Widget')->assertDontSee('Hidden Widget');
    }

    public function test_catalog_404_when_public_disabled(): void
    {
        ProductListingSettings::setPublicEnabled(false);
        Livewire::test(Index::class)->assertStatus(404);
    }
}
