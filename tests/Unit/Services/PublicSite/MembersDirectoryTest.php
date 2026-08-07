<?php

namespace Tests\Unit\Services\PublicSite;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\PublicSite\MembersDirectory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MembersDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_directory_includes_photo_url_and_style_token(): void
    {
        Cache::flush();

        $membershipType = MembershipType::factory()->create([
            'order_index' => 2,
            'name_en' => 'Premium',
        ]);

        $user = User::factory()->create([
            'name' => 'Kiran Shrestha',
            'is_member' => true,
        ]);

        Member::factory()
            ->for($membershipType, 'membershipType')
            ->for($user, 'user')
            ->create([
                'profile_photo_file_id' => null,
                'profile_photo_path' => 'custom/profile.jpg',
            ]);

        /** @var MembersDirectory $service */
        $service = app(MembersDirectory::class);

        $directory = $service->fullDirectory('en');

        // Board + founding highlights are now provided dynamically via
        // curatedSections() (configurable member types); fullDirectory() now
        // only carries the registered-member groups.
        $this->assertArrayHasKey('membership_groups', $directory);
        $this->assertArrayNotHasKey('board', $directory);
        $this->assertArrayNotHasKey('founders', $directory);

        $groups = $directory['membership_groups'];
        $this->assertNotEmpty($groups);

        $firstGroup = $groups[0];

        $this->assertSame('brand-accent', $firstGroup['style_token']);
        $this->assertSame(20, $firstGroup['per_page']);
        $this->assertArrayHasKey('member_count', $firstGroup);
        $this->assertArrayHasKey('page_name', $firstGroup);

        $member = $firstGroup['members']->first();

        $this->assertIsArray($member);
        $this->assertArrayHasKey('photo_url', $member);
        $this->assertArrayHasKey('has_custom_photo', $member);
        $this->assertTrue($member['has_custom_photo']);
        $this->assertNotEmpty($member['photo_url']);
    }
}
