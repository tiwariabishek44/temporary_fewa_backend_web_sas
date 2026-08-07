<?php

namespace Tests\Unit\Models;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberPublicScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_member_with_user_is_publicly_listed(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['is_active' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => true,
        ]);

        $this->assertTrue(Member::publiclyListed()->whereKey($member->id)->exists());
    }

    public function test_inactive_member_is_not_publicly_listed(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['is_active' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => false,
        ]);

        $this->assertFalse(Member::publiclyListed()->whereKey($member->id)->exists());
    }
}
