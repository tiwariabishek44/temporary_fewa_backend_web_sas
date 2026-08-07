<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembershipTermHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_membership_term_history(): void
    {
        $user = User::factory()->create();
        $type = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 5000,
        ]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => false,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => now()->subYear(),
            'term_end' => now()->subDay(),
            'is_lifetime' => false,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'pending',
            'term_start' => now(),
            'term_end' => now()->addYear(),
            'is_lifetime' => false,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/terms');

        $response->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.is_lifetime', false);
    }

    public function test_renewal_eligibility_and_preview(): void
    {
        $user = User::factory()->create();
        $type = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 6000,
        ]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => false,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => now()->subMonths(8),
            'term_end' => now()->addMonths(4),
            'is_lifetime' => false,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
        ]);

        $eligibility = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/membership/renewal/eligibility');

        $eligibility->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.is_lifetime', false);

        $preview = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/membership/renewal/preview');

        $preview->assertOk()
            ->assertJsonPath('data.is_lifetime', false)
            ->assertJsonPath('data.preview.amount_npr', 6000);

        $lifetimeType = MembershipType::factory()->create([
            'is_lifetime' => true,
            'period_months' => 0,
            'default_renewal_charge' => 0,
        ]);

        $lifetimeUser = User::factory()->create(['is_member' => true]);

        $lifetimeMember = Member::factory()->create([
            'user_id' => $lifetimeUser->id,
            'membership_type_id' => $lifetimeType->id,
            'is_lifetime' => true,
        ]);

        Membership::factory()->create([
            'member_id' => $lifetimeMember->id,
            'membership_type_id' => $lifetimeType->id,
            'status' => 'active',
            'term_start' => now()->subYear(),
            'term_end' => null,
            'is_lifetime' => true,
            'grace_expires_at' => null,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $lifetimeUser->id,
            'membership_type_id' => $lifetimeType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        $lifetimeEligibility = $this->actingAs($lifetimeUser, 'sanctum')
            ->getJson('/api/v1/membership/renewal/eligibility');

        $lifetimeEligibility->assertOk()
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.is_lifetime', true)
            ->assertJsonPath('data.reason', __('Lifetime memberships do not require renewal.'));

        $lifetimePreview = $this->actingAs($lifetimeUser, 'sanctum')
            ->getJson('/api/v1/membership/renewal/preview');

        $lifetimePreview->assertOk()
            ->assertJsonPath('data.is_lifetime', true)
            ->assertJsonPath('data.preview', null);
    }
}
