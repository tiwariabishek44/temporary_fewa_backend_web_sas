<?php

namespace Tests\Unit\Services\ProductListings;

use App\Events\ProductListingApproved;
use App\Events\ProductListingRejected;
use App\Models\AdminUser;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\ProductListingAuditLog;
use App\Services\ProductListings\ProductListingService;
use App\Services\ProductListings\ProductListingSettings;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductListingServiceTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_submit_creates_pending_and_logs_and_dispatches(): void
    {
        Event::fake([ProductListingApproved::class]);
        $business = BusinessListing::factory()->create();

        $product = app(ProductListingService::class)->submit($business, [
            'name' => 'Test Widget', 'price' => 199.0, 'is_negotiable' => false, 'is_available' => true,
        ]);

        $this->assertSame(ProductListing::STATUS_PENDING, $product->status);
        $this->assertDatabaseHas('product_listing_audit_logs', [
            'product_listing_id' => $product->id, 'action' => ProductListingAuditLog::ACTION_SUBMITTED,
        ]);
        Event::assertNotDispatched(ProductListingApproved::class);
    }

    public function test_submit_auto_approves_when_setting_on(): void
    {
        ProductListingSettings::setAutoApprove(true);
        $business = BusinessListing::factory()->create();

        $product = app(ProductListingService::class)->submit($business, [
            'name' => 'Auto Widget', 'is_negotiable' => false, 'is_available' => true,
        ]);

        $this->assertSame(ProductListing::STATUS_ACTIVE, $product->status);
        $this->assertDatabaseHas('product_listing_audit_logs', [
            'product_listing_id' => $product->id, 'action' => ProductListingAuditLog::ACTION_APPROVED,
        ]);
    }

    public function test_approve_then_reject_transitions_and_logs(): void
    {
        Event::fake([ProductListingRejected::class]);
        $admin = AdminUser::factory()->create();
        $product = ProductListing::factory()->for(BusinessListing::factory())->pending()->create();

        $svc = app(ProductListingService::class);
        $approved = $svc->approve($product, $admin);
        $this->assertSame(ProductListing::STATUS_ACTIVE, $approved->status);
        $this->assertSame($admin->id, $approved->approved_by);

        $rejected = $svc->reject($product->fresh(), $admin, 'blurry photo');
        $this->assertSame(ProductListing::STATUS_REJECTED, $rejected->status);
        $this->assertSame('blurry photo', $rejected->reject_reason);
        Event::assertDispatched(ProductListingRejected::class);
    }

    public function test_update_by_owner_keeps_active_listing_live_and_logs_member_edit(): void
    {
        $business = BusinessListing::factory()->create();
        $product = ProductListing::factory()->for($business)->active()->create();

        $updated = app(ProductListingService::class)->updateByOwner($product, [
            'name' => 'Edited Widget', 'is_negotiable' => false, 'is_available' => true,
        ]);

        $this->assertSame(ProductListing::STATUS_ACTIVE, $updated->status);
        $this->assertSame('Edited Widget', $updated->name);
        $this->assertDatabaseHas('product_listing_audit_logs', [
            'product_listing_id' => $product->id, 'action' => ProductListingAuditLog::ACTION_MEMBER_EDITED,
        ]);
    }

    public function test_update_by_owner_resubmits_rejected_listing_to_pending(): void
    {
        $business = BusinessListing::factory()->create();
        $product = ProductListing::factory()->for($business)->state([
            'status' => ProductListing::STATUS_REJECTED,
            'reject_reason' => 'too dark',
        ])->create();

        $updated = app(ProductListingService::class)->updateByOwner($product, [
            'name' => 'Brighter Widget', 'is_negotiable' => false, 'is_available' => true,
        ]);

        $this->assertSame(ProductListing::STATUS_PENDING, $updated->status);
        $this->assertNull($updated->reject_reason);
        $this->assertDatabaseHas('product_listing_audit_logs', [
            'product_listing_id' => $product->id, 'action' => ProductListingAuditLog::ACTION_SUBMITTED,
        ]);
    }
}
