<?php

namespace Tests\Feature\Api\V1\Members;

use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_displays_member_detail_by_code(): void
    {
        $type = MembershipType::factory()->create([
            'name_en' => 'Regular',
            'name_ne' => 'नियमित',
            'code_numeric' => '11',
        ]);

        $category = MemberCategory::factory()->create([
            'slug' => 'regular',
            'name_en' => 'Regular Members',
            'name_ne' => 'नियमित सदस्य',
        ]);
        $category->membershipTypes()->attach($type);

        $user = User::factory()->create([
            'name' => 'Himalayan Spirits',
            'is_member' => true,
        ]);

        Member::factory()
            ->for($user)
            ->for($type, 'membershipType')
            ->create([
                'member_code' => '110250099',
                'is_active' => true,
            ]);

        $response = $this->getJson('/api/v1/members/110250099?include_all_locales=1');

        $response->assertOk()
            ->assertJsonPath('data.member.member_code', '110250099')
            ->assertJsonPath('data.member.user_id', $user->id)
            ->assertJsonPath('data.member.membership_type.name', 'Regular')
            ->assertJsonPath('data.member.membership_type.name_ne', 'नियमित');
    }

    public function test_it_returns_not_found_for_inactive_member(): void
    {
        $type = MembershipType::factory()->create();

        $user = User::factory()->create([
            'is_member' => true,
        ]);

        Member::factory()
            ->for($user)
            ->for($type, 'membershipType')
            ->create([
                'member_code' => '110250888',
                'is_active' => true,
                'suspended_at' => Carbon::now(),
            ]);

        $response = $this->getJson('/api/v1/members/110250888');

        $response->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }
}
