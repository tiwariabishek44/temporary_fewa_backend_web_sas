<?php

namespace Tests\Unit\Services\NcdaBusinessDirectory;

use App\Models\NcdaBusinessListingFieldDefinition;
use App\Services\NcdaBusinessDirectory\SeedDefaultFieldDefinitions;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class SeedDefaultFieldDefinitionsTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_seeds_9_default_definitions(): void
    {
        $tenant = $this->createTestTenant();
        tenancy()->initialize($tenant);

        app(SeedDefaultFieldDefinitions::class)->run();

        $this->assertSame(9, NcdaBusinessListingFieldDefinition::count());
        $this->assertDatabaseHas('ncda_business_listing_field_definitions', [
            'key' => 'owner_name',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => true,
        ]);
        $this->assertDatabaseHas('ncda_business_listing_field_definitions', [
            'key' => 'facebook',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_URL,
        ]);

        // Banner/profile are first-class columns, not EAV fields — they must
        // not be seeded as field definitions.
        $this->assertDatabaseMissing('ncda_business_listing_field_definitions', ['key' => 'banner_image']);
        $this->assertDatabaseMissing('ncda_business_listing_field_definitions', ['key' => 'profile_image']);
        $this->assertDatabaseMissing('ncda_business_listing_field_definitions', ['key' => 'details_ne']);

        // RETIRED 2026-07-14: the free-text address and details fields are gone.
        // The business address is the required province/district/local_level
        // cascade (first-class FK columns), not an EAV text field. Re-adding
        // either key here would put the duplicate address back on the form.
        $this->assertDatabaseMissing('ncda_business_listing_field_definitions', ['key' => 'details_en']);
        $this->assertDatabaseMissing('ncda_business_listing_field_definitions', ['key' => 'address_line']);
    }

    public function test_is_idempotent(): void
    {
        $tenant = $this->createTestTenant();
        tenancy()->initialize($tenant);

        app(SeedDefaultFieldDefinitions::class)->run();
        app(SeedDefaultFieldDefinitions::class)->run();

        $this->assertSame(9, NcdaBusinessListingFieldDefinition::count());
    }
}
