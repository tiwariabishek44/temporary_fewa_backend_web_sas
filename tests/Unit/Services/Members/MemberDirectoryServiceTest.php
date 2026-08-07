<?php

namespace Tests\Unit\Services\Members;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Members\MemberDirectoryService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberDirectoryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_transform_member_exposes_linked_user_id(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $type = MembershipType::factory()->create(['is_active' => true]);

        $member = Member::factory()
            ->for($user)
            ->for($type, 'membershipType')
            ->create(['is_active' => true]);

        $payload = app(MemberDirectoryService::class)->transformMember($member, 'en');

        $this->assertArrayHasKey('user_id', $payload);
        $this->assertSame($user->id, $payload['user_id']);
    }
}
