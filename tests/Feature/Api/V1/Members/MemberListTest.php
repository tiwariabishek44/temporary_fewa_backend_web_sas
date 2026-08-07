<?php

namespace Tests\Feature\Api\V1\Members;

use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberListTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_members_with_shareable_fields(): void
    {
        $type = MembershipType::factory()->create([
            'name_en' => 'Regular',
            'name_ne' => 'नियमित',
            'code_numeric' => '11',
            'order_index' => 1,
        ]);

        $category = MemberCategory::factory()->create([
            'slug' => 'regular-members',
            'name_en' => 'Regular Members',
            'name_ne' => 'नियमित सदस्य',
        ]);
        $category->membershipTypes()->attach($type);

        $user = User::factory()->create([
            'name' => 'Kumari Spirits',
            'is_member' => true,
        ]);

        Member::factory()
            ->for($user)
            ->for($type, 'membershipType')
            ->create([
                'member_code' => '110250001',
                'is_active' => true,
                'suspended_at' => null,
                'is_lifetime' => false,
            ]);

        $response = $this->getJson('/api/v1/members?lang=ne&include_all_locales=1&page_size=10');

        $response->assertOk()
            ->assertJsonPath('meta.page_size', 10)
            ->assertJsonPath('data.items.0.member_code', '110250001')
            ->assertJsonPath('data.items.0.user_id', $user->id)
            ->assertJsonPath('data.items.0.name', 'Kumari Spirits')
            ->assertJsonPath('data.items.0.membership_type.name', 'नियमित')
            ->assertJsonPath('data.items.0.membership_type.name_en', 'Regular')
            ->assertJsonPath('data.items.0.categories.0.slug', 'regular-members');
    }

    public function test_it_filters_members_by_category_and_query(): void
    {
        $regularType = MembershipType::factory()->create([
            'name_en' => 'Regular',
            'code_numeric' => '11',
            'order_index' => 1,
        ]);

        $lifetimeType = MembershipType::factory()->create([
            'name_en' => 'Lifetime',
            'code_numeric' => '22',
            'order_index' => 2,
        ]);

        $regularCategory = MemberCategory::factory()->create([
            'slug' => 'regular',
            'name_en' => 'Regular',
        ]);
        $regularCategory->membershipTypes()->attach($regularType);

        $lifetimeCategory = MemberCategory::factory()->create([
            'slug' => 'lifetime',
            'name_en' => 'Lifetime',
        ]);
        $lifetimeCategory->membershipTypes()->attach($lifetimeType);

        Member::factory()
            ->for(User::factory()->create([
                'name' => 'Valley Distillers',
                'is_member' => true,
            ]))
            ->for($regularType, 'membershipType')
            ->create([
                'member_code' => '110250002',
                'is_active' => true,
                'suspended_at' => null,
            ]);

        Member::factory()
            ->for(User::factory()->create([
                'name' => 'Everest House',
                'is_member' => true,
            ]))
            ->for($lifetimeType, 'membershipType')
            ->create([
                'member_code' => '220250001',
                'is_active' => true,
                'suspended_at' => null,
            ]);

        $response = $this->getJson(sprintf(
            '/api/v1/members?category_id=%d&q=Valley',
            $regularCategory->id
        ));

        $response->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.member_code', '110250002')
            ->assertJsonMissingPath('data.items.1');
    }
}
