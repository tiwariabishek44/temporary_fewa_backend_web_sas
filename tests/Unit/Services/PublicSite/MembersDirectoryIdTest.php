<?php

namespace Tests\Unit\Services\PublicSite;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\PublicSite\MembersDirectory;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembersDirectoryIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_group_members_carry_their_id(): void
    {
        Cache::flush();
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['is_active' => true, 'name' => 'Asha Sharma']);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => true,
        ]);

        $directory = app(MembersDirectory::class)->fullDirectory('en');
        $allMembers = collect($directory['membership_groups'])->flatMap(fn ($g) => $g['members']);

        $this->assertTrue($allMembers->contains(fn ($m) => ($m['id'] ?? null) === $member->id));
    }
}
