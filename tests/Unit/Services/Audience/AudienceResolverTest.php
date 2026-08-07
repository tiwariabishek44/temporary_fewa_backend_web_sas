<?php

namespace Tests\Unit\Services\Audience;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Audience\AudienceResolver;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AudienceResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_returns_all_active_members(): void
    {
        // Active member — should be included.
        $u1 = User::factory()->create(['is_active' => true, 'is_member' => true]);
        Member::factory()->create(['user_id' => $u1->id, 'is_active' => true]);

        // Inactive user with a member row — excluded (is_active = false).
        $u2 = User::factory()->create(['is_active' => false, 'is_member' => true]);
        Member::factory()->create(['user_id' => $u2->id, 'is_active' => true]);

        // Active but not a member — excluded (is_member = false).
        $u3 = User::factory()->create(['is_active' => true, 'is_member' => false]);

        $resolver = app(AudienceResolver::class);
        $ids = $resolver->resolveUserIds(['broadcast' => true]);

        $this->assertTrue($ids->contains($u1->id));
        $this->assertFalse($ids->contains($u2->id));
        $this->assertFalse($ids->contains($u3->id));
        $this->assertSame(1, $resolver->count(['broadcast' => true]));
        $this->assertTrue($resolver->includes(['broadcast' => true], $u1->id));
        $this->assertFalse($resolver->includes(['broadcast' => true], $u2->id));
        $this->assertFalse($resolver->includes(['broadcast' => true], $u3->id));
    }

    public function test_specific_user_ids_filter(): void
    {
        $u1 = User::factory()->create(['is_active' => true]);
        Member::factory()->create(['user_id' => $u1->id]);
        $u2 = User::factory()->create(['is_active' => true]);
        Member::factory()->create(['user_id' => $u2->id]);

        $resolver = app(AudienceResolver::class);
        $this->assertTrue($resolver->includes(['user_ids' => [$u1->id]], $u1->id));
        $this->assertFalse($resolver->includes(['user_ids' => [$u1->id]], $u2->id));
        $this->assertSame(1, $resolver->count(['user_ids' => [$u1->id]]));
    }

    public function test_membership_type_filter(): void
    {
        $typeA = MembershipType::factory()->create();
        $typeB = MembershipType::factory()->create();

        $userA = User::factory()->create(['is_active' => true]);
        Member::factory()->create(['user_id' => $userA->id, 'membership_type_id' => $typeA->id]);

        $userB = User::factory()->create(['is_active' => true]);
        Member::factory()->create(['user_id' => $userB->id, 'membership_type_id' => $typeB->id]);

        $resolver = app(AudienceResolver::class);
        $ids = $resolver->resolveUserIds(['membership_type_ids' => [$typeA->id]]);

        $this->assertTrue($ids->contains($userA->id));
        $this->assertFalse($ids->contains($userB->id));
    }

    public function test_inactive_users_are_never_included(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);

        $resolver = app(AudienceResolver::class);
        $this->assertFalse($resolver->includes(['user_ids' => [$inactive->id]], $inactive->id));
    }

    public function test_admins_excluded_by_default_but_included_with_flag(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'is_admin' => true]);

        $resolver = app(AudienceResolver::class);
        $this->assertFalse($resolver->includes(['user_ids' => [$admin->id]], $admin->id));
        $this->assertTrue($resolver->includes(['user_ids' => [$admin->id], 'include_admins' => true], $admin->id));
    }
}
