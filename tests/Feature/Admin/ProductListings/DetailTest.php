<?php
// tests/Feature/Admin/ProductListings/DetailTest.php
namespace Tests\Feature\Admin\ProductListings;

use App\Livewire\Admin\ProductListings\Detail;
use App\Models\AdminUser;
use App\Models\BusinessListing;
use App\Models\Permission;
use App\Models\ProductListing;
use App\Models\ProductListingAuditLog;
use App\Services\ProductListings\ProductListingService;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class DetailTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_approve_transitions_pending_to_active(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->pending()->create();
        $admin = $this->actingAsAdminWithPermissions(['product_listings.view', 'product_listings.moderate']);

        Livewire::test(Detail::class, [$product->id])->call('approve');

        $fresh = $product->fresh();
        $this->assertSame(ProductListing::STATUS_ACTIVE, $fresh->status);
        $this->assertSame($admin->id, $fresh->approved_by);
        $this->assertDatabaseHas('product_listing_audit_logs', [
            'product_listing_id' => $product->id, 'action' => ProductListingAuditLog::ACTION_APPROVED, 'actor_admin_id' => $admin->id,
        ]);
    }

    public function test_reject_requires_reason(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->pending()->create();
        $this->actingAsAdminWithPermissions(['product_listings.view', 'product_listings.moderate']);

        Livewire::test(Detail::class, [$product->id])->set('rejectReason', '')->call('reject')
            ->assertHasErrors(['rejectReason' => 'required']);
        $this->assertSame(ProductListing::STATUS_PENDING, $product->fresh()->status);

        Livewire::test(Detail::class, [$product->id])->set('rejectReason', 'Blurry photo.')->call('reject')
            ->assertHasNoErrors()->assertSet('rejectReason', '');
        $this->assertSame(ProductListing::STATUS_REJECTED, $product->fresh()->status);
    }

    public function test_admin_without_moderate_cannot_approve(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->pending()->create();
        $this->actingAsAdminWithPermissions(['product_listings.view']);

        $component = new Detail();
        $component->mount($product);
        try {
            $component->approve(app(ProductListingService::class));
            $this->fail('Expected 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(ProductListing::STATUS_PENDING, $product->fresh()->status);
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'product_listings'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
