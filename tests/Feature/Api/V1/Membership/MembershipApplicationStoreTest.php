<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\MembershipType;
use App\Models\User;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembershipApplicationStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_returns_422_when_phone_already_taken_by_another_user(): void
    {
        $existing = User::factory()->create(['phone' => '9867212492']);

        $applicant = User::factory()->create(['phone' => null]);

        $type = MembershipType::factory()->create([
            'is_active' => true,
            'name_en' => 'Regular',
            'default_renewal_charge' => 0,
            'period_months' => 12,
        ]);

        $response = $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/v1/membership/application', [
                'membership_type_id' => $type->id,
                'accept_terms' => true,
                'phone' => $existing->phone,
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.phone', fn ($messages) => is_array($messages) && count($messages) > 0);
    }

    public function test_allows_applicant_to_reapply_with_their_own_phone(): void
    {
        $applicant = User::factory()->create(['phone' => '9800000001']);

        $type = MembershipType::factory()->create([
            'is_active' => true,
            'name_en' => 'Regular',
            'default_renewal_charge' => 0,
            'period_months' => 12,
        ]);

        $response = $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/v1/membership/application', [
                'membership_type_id' => $type->id,
                'accept_terms' => true,
                'phone' => $applicant->phone,
            ]);

        // The own-phone case must NOT produce a phone uniqueness validation error,
        // regardless of whatever else the apply flow validates (documents, etc.).
        $this->assertNotEquals(500, $response->status(), 'apply must never 500 on duplicate phone');
        $this->assertNull(data_get($response->json(), 'error.details.phone'));
    }
}
