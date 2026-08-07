<?php

namespace Tests\Feature\Api\V1\NcdaBusinessDirectory;

use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\NcdaBusinessListingFieldValue;
use App\Models\Province;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Fork of AudienceScopeRetrofitTest (BusinessDirectory) covering
 * `ncda_business_directory.audience_scope` gating on the NCDA fork routes.
 *
 * `ncda_business_directory` is a tenant-exclusive module (manifest
 * `only_tenants => ['ncda']`) — unlike the source `business_directory`
 * module, the gate returns false in central context (no tenant), so this
 * suite must run inside an initialized `ncda`-slug tenant with the module
 * mirror explicitly enabled — the source test needs neither.
 */
class AudienceScopeRetrofitTest extends TestCase
{
    use CreatesTenant, RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Initialize a real 'ncda'-slug tenant so Settings::isModuleEnabled()'s
        // only_tenants allowlist check (tenant()->slug === 'ncda') passes.
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $tenant = $this->createTestTenant('ncda');
        tenancy()->initialize($tenant);

        // DatabaseTenancyBootstrapper reconnects the tenant ('mysql') connection
        // when tenancy()->initialize() runs, which drops it out of
        // RefreshDatabase's transaction wrapper — rows written on it survive
        // across test methods within this file (same constraint documented in
        // SectorGateMiddlewareTest). Clear the tables this suite asserts counts
        // against before seeding fresh fixtures.
        NcdaBusinessListingFieldValue::query()->delete();
        NcdaBusinessListing::query()->delete();
        NcdaBusinessListingFieldDefinition::query()->delete();
        NcdaBusinessCategory::query()->delete();
        AppSetting::query()->whereIn('key', [
            'modules.ncda_business_directory',
            'ncda_business_directory',
            'ncda_business_directory.audience_scope',
        ])->delete();

        AppSetting::create([
            'key' => 'modules.ncda_business_directory',
            'value_bool' => true,
        ]);
        Settings::flushCache();

        // Seed minimal location data required by NcdaBusinessListingFactory
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function setScope(string $value): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'ncda_business_directory.audience_scope'],
            ['value_string' => $value, 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    private function nonMember(): User
    {
        return User::factory()->create(['is_member' => false]);
    }

    private function activeMember(): User
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->for($user)->create(['is_active' => true, 'suspended_at' => null]);

        return $user;
    }

    public function test_index_returns_empty_for_non_member_when_scope_members_only(): void
    {
        NcdaBusinessListing::factory()->count(3)->create();
        $this->setScope('members_only');

        Sanctum::actingAs($this->nonMember());

        $response = $this->getJson('/api/v1/directory');
        $response->assertOk();
        $this->assertSame([], $response->json('data.items'));
    }

    public function test_index_returns_listings_for_member_when_scope_members_only(): void
    {
        NcdaBusinessListing::factory()->count(3)->create();
        $this->setScope('members_only');

        Sanctum::actingAs($this->activeMember());

        $this->getJson('/api/v1/directory')->assertOk()->assertJsonCount(3, 'data.items');
    }

    public function test_show_403_for_non_member_when_scope_members_only(): void
    {
        $listing = NcdaBusinessListing::factory()->create();
        $this->setScope('members_only');

        Sanctum::actingAs($this->nonMember());

        $this->getJson("/api/v1/directory/{$listing->id}")->assertForbidden();
    }
}
