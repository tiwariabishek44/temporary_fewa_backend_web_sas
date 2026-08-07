<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CurrentTermTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_current_term_summary(): void
    {
        $membershipType = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);

        $user = User::factory()->create([
            'is_member' => true,
        ]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => false,
        ]);

        $term = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subMonths(6),
            'term_end' => now()->addMonths(6),
            'grace_expires_at' => now()->addMonths(6)->endOfDay()->addDays(7),
            'is_lifetime' => false,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/term/current');

        $response->assertOk()
            ->assertJsonPath('data.term.member_code', $member->fresh()->member_code)
            ->assertJsonPath('data.term.status', 'active')
            ->assertJsonPath('data.term.is_lifetime', false)
            ->assertJsonPath('data.term.invoices', []);
    }

    public function test_it_returns_null_when_no_membership(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/term/current');

        $response->assertOk()
            ->assertJsonPath('data.term', null);
    }

    public function test_lifetime_term_returns_flag_and_no_end_date(): void
    {
        $membershipType = MembershipType::factory()->create([
            'is_lifetime' => true,
            'period_months' => 0,
            'default_renewal_charge' => 0,
        ]);

        $user = User::factory()->create([
            'is_member' => true,
        ]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => true,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subYear(),
            'term_end' => null,
            'is_lifetime' => true,
            'grace_expires_at' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/term/current');

        $response->assertOk()
            ->assertJsonPath('data.term.is_lifetime', true)
            ->assertJsonPath('data.term.term_end', null)
            ->assertJsonPath('data.term.grace_expires_at', null)
            ->assertJsonPath('data.term.next_action', null);
    }
}
