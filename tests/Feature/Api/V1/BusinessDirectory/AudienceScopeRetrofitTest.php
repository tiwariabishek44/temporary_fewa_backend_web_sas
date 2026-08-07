<?php

namespace Tests\Feature\Api\V1\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\Member;
use App\Models\User;
use App\Support\Settings\Settings;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class AudienceScopeRetrofitTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Seed minimal location data required by BusinessListingFactory
        $province = \App\Models\Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = \App\Models\District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        \App\Models\LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    private function setScope(string $value): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'business_directory.audience_scope'],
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
        BusinessListing::factory()->count(3)->create();
        $this->setScope('members_only');

        Sanctum::actingAs($this->nonMember());

        $response = $this->getJson('/api/v1/businesses');
        $response->assertOk();
        $this->assertSame([], $response->json('data.items'));
    }

    public function test_index_returns_listings_for_member_when_scope_members_only(): void
    {
        BusinessListing::factory()->count(3)->create();
        $this->setScope('members_only');

        Sanctum::actingAs($this->activeMember());

        $this->getJson('/api/v1/businesses')->assertOk()->assertJsonCount(3, 'data.items');
    }

    public function test_show_403_for_non_member_when_scope_members_only(): void
    {
        $listing = BusinessListing::factory()->create();
        $this->setScope('members_only');

        Sanctum::actingAs($this->nonMember());

        $this->getJson("/api/v1/businesses/{$listing->id}")->assertForbidden();
    }
}
