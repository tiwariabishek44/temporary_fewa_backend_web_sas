<?php

namespace Tests\Feature\Modules;

use App\Models\BusinessListingFieldDefinition;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class BusinessDirectoryInstallTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    public function test_install_seeds_default_field_definitions(): void
    {
        $tenant = $this->createTestTenant();

        app(ModuleStateService::class)
            ->setInstalled($tenant, 'business_directory', true);

        $tenant->run(function () {
            $this->assertSame(11, BusinessListingFieldDefinition::count());
            $this->assertDatabaseHas('business_listing_field_definitions', [
                'key' => 'owner_name',
                'is_required' => true,
            ]);
        });
    }

    public function test_uninstall_does_not_run_seeder_again(): void
    {
        $tenant = $this->createTestTenant();
        $service = app(ModuleStateService::class);

        $service->setInstalled($tenant, 'business_directory', true);
        // Drop one definition to verify uninstall does NOT re-seed.
        $tenant->run(fn () => BusinessListingFieldDefinition::query()->where('key', 'owner_name')->delete());

        $service->setInstalled($tenant, 'business_directory', false);

        $tenant->run(function () {
            $this->assertSame(13, BusinessListingFieldDefinition::count());
        });
    }
}
