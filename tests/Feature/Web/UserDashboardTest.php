<?php

namespace Tests\Feature\Web;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class UserDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_sees_membership_summary(): void
    {
        $membershipType = MembershipType::factory()->create([
            'name_en' => 'Regular',
            'code_numeric' => '11',
        ]);

        /** @var User $user */
        $user = User::factory()->create([
            'is_member' => true,
        ]);

        /** @var Member $member */
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'member_code' => '110012345',
            'is_active' => true,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'term_start' => now()->subMonth(),
            'term_end' => now()->addMonth(),
            'status' => 'active',
        ]);

        $this->actingAs($user, 'web');

        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('110012345');
        $response->assertSee($membershipType->name_en);
        $response->assertSeeText(__('membership.status.active'));
    }

    public function test_non_member_sees_request_call_to_action(): void
    {
        $membershipType = MembershipType::factory()->create([
            'name_en' => 'Regular',
            'code_numeric' => '11',
        ]);

        /** @var User $user */
        $user = User::factory()->create([
            'is_member' => false,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'submitted',
            'payment_status' => 'pending',
        ]);

        $this->actingAs($user, 'web');

        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertSeeText(__('membership.dashboard.no_membership.title'));
        $response->assertSeeText(__('membership.payment_status.pending'));
    }
}
