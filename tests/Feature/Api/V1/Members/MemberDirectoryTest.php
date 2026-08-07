<?php

namespace Tests\Feature\Api\V1\Members;

use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_grouped_directory_payload(): void
    {
        $regularType = MembershipType::factory()->create([
            'name_en' => 'Regular',
            'code_numeric' => '11',
        ]);
        $lifetimeType = MembershipType::factory()->create([
            'name_en' => 'Lifetime',
            'code_numeric' => '22',
        ]);

        $regularCategory = MemberCategory::factory()->create([
            'slug' => 'regular',
            'name_en' => 'Regular Members',
        ]);
        $regularCategory->membershipTypes()->attach($regularType);

        $lifetimeCategory = MemberCategory::factory()->create([
            'slug' => 'lifetime',
            'name_en' => 'Lifetime Members',
        ]);
        $lifetimeCategory->membershipTypes()->attach($lifetimeType);

        Member::factory()
            ->for(User::factory()->create([
                'name' => 'Basantapur Spirits',
                'is_member' => true,
            ]))
            ->for($regularType, 'membershipType')
            ->create([
                'member_code' => '110250010',
                'is_active' => true,
            ]);

        Member::factory()
            ->for(User::factory()->create([
                'name' => 'Heritage Store',
                'is_member' => true,
            ]))
            ->for($lifetimeType, 'membershipType')
            ->create([
                'member_code' => '220250005',
                'is_active' => true,
            ]);

        $response = $this->getJson('/api/v1/members/directory?lang=en');

        $response->assertOk()
            ->assertJsonPath('meta.total_members', 2);

        $categories = collect($response->json('data.categories'));
        $this->assertTrue($categories->pluck('slug')->contains('regular'));
        $this->assertTrue($categories->pluck('slug')->contains('lifetime'));

        $regularEntry = $categories->firstWhere('slug', 'regular');
        $this->assertNotNull($regularEntry);
        $this->assertEquals('110250010', $regularEntry['membership_types'][0]['members'][0]['member_code']);
    }
}
