<?php

namespace Tests\Feature\NcdaBusinessDirectory;

use App\Models\BusinessCategory;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\Province;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class MigrateCommandTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    /**
     * FK-safe (child → parent) list of the source + fork tables. $tenant->run()
     * purges/reconnects the tenant connection, so writes made inside it escape
     * the RefreshTwoDatabases transaction and would otherwise leak across tests.
     */
    private const TENANT_TABLES = [
        'ncda_business_directory_audit_logs',
        'ncda_business_listing_field_values',
        'ncda_business_listings',
        'ncda_business_listing_field_definitions',
        'ncda_business_categories',
        'business_directory_audit_logs',
        'business_listing_field_values',
        'business_listings',
        'business_listing_field_definitions',
        'business_categories',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    private function cleanTenantTables(): void
    {
        foreach (self::TENANT_TABLES as $table) {
            DB::table($table)->delete();
        }
    }

    public function test_copies_rows_id_for_id_and_is_idempotent(): void
    {
        Storage::fake('public');
        $tenant = $this->createTestTenant('ncda');

        // Source rows must be created INSIDE tenant context so the command's own
        // $tenant->run() (a later run on the same tenancy connection) sees them.
        $ids = $tenant->run(function (): array {
            $this->cleanTenantTables();

            $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
            $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
            LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);
            $cat = BusinessCategory::factory()->create();
            $listing = BusinessListing::factory()->create(['category_id' => $cat->id]);

            // Source (original module) image, stored under the shared
            // business-directory/<id> subpath the two modules used to reuse.
            $bannerPath = "business-directory/{$listing->id}/banner.jpg";
            Storage::disk('public')->put($bannerPath, 'fake-banner-bytes');
            $listing->update(['banner_path' => $bannerPath]);

            return [
                'catId' => $cat->id, 'catSlug' => $cat->slug,
                'listingId' => $listing->id, 'listingSlug' => $listing->slug,
                'bannerPath' => $bannerPath,
            ];
        });

        $this->artisan('ncda:business-directory:migrate', ['--tenant' => 'ncda'])->assertExitCode(0);
        $this->artisan('ncda:business-directory:migrate', ['--tenant' => 'ncda'])->assertExitCode(0); // idempotent

        $newBannerPath = "ncda-business-directory/{$ids['listingId']}/banner.jpg";

        $tenant->run(function () use ($ids, $newBannerPath): void {
            $this->assertDatabaseHas('ncda_business_categories', ['id' => $ids['catId'], 'slug' => $ids['catSlug']]);
            $this->assertDatabaseHas('ncda_business_listings', ['id' => $ids['listingId'], 'slug' => $ids['listingSlug'], 'category_id' => $ids['catId']]);
            $this->assertSame(1, NcdaBusinessCategory::count());
            $this->assertSame(1, NcdaBusinessListing::count());

            // Image isolation: the fork's row now points at its own subpath,
            // the file was copied there, and the original file (rollback
            // safety net) was left untouched — copy, not move.
            $this->assertDatabaseHas('ncda_business_listings', [
                'id' => $ids['listingId'],
                'banner_path' => $newBannerPath,
            ]);
            $this->assertTrue(Storage::disk('public')->exists($newBannerPath), 'fork copy should exist under its own subpath');
            $this->assertTrue(Storage::disk('public')->exists($ids['bannerPath']), 'original file must survive for rollback');
        });
    }

    public function test_dry_run_writes_nothing(): void
    {
        $tenant = $this->createTestTenant('ncda');

        $listingId = $tenant->run(function (): int {
            $this->cleanTenantTables();

            $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
            $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
            LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);
            $cat = BusinessCategory::factory()->create();

            return BusinessListing::factory()->create(['category_id' => $cat->id])->id;
        });

        $this->artisan('ncda:business-directory:migrate', ['--tenant' => 'ncda', '--dry-run' => true])->assertExitCode(0);

        $tenant->run(function () use ($listingId): void {
            $this->assertDatabaseMissing('ncda_business_listings', ['id' => $listingId]);
            $this->assertSame(0, NcdaBusinessListing::count());
        });
    }

    public function test_refuses_non_ncda_tenant(): void
    {
        $this->createTestTenant('othertenant');

        $this->artisan('ncda:business-directory:migrate', ['--tenant' => 'othertenant'])->assertExitCode(1);
    }
}
