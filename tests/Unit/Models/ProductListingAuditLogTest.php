<?php
// tests/Unit/Models/ProductListingAuditLogTest.php
namespace Tests\Unit\Models;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\ProductListingAuditLog;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductListingAuditLogTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_audit_row_persists_with_manual_created_at_and_json_meta(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->create();
        $log = ProductListingAuditLog::create([
            'product_listing_id' => $product->id,
            'action' => ProductListingAuditLog::ACTION_REJECTED,
            'meta_json' => ['reason' => 'blurry photo'],
            'created_at' => now(),
        ]);

        $this->assertSame('blurry photo', $log->fresh()->meta_json['reason']);
        $this->assertFalse($log->timestamps);
    }
}
