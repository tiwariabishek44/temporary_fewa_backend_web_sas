<?php

namespace Tests\Feature\Web;

use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberRequestStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_view_request_status(): void
    {
        $user = User::factory()->create([
            'email' => 'member@example.com',
            'password' => 'password',
            'is_member' => false,
        ]);

        $membershipType = MembershipType::factory()->create();

        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'submitted',
            'payment_status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('membership.request.show'))
            ->assertOk()
            ->assertSee($membershipRequest->name)
            ->assertSee(__('membership.status.submitted'));
    }
}
