<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class EligibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant API routes are domain-restricted; bypass tenancy guards so
        // route + controller logic can be tested in isolation.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $this->getJson('/api/v1/adr/eligibility')->assertStatus(401);
    }

    public function test_eligible_member_with_dda_license(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id, 'dda_license_no' => 'DDA-XYZ']);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.pharmacy.dda_license_no', 'DDA-XYZ');
    }

    public function test_inactive_member_returns_eligible_false_with_reason(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adr/eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.reason_code', 'MEMBERSHIP_INACTIVE');
    }
}
