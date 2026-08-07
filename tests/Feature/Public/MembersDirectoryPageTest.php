<?php

namespace Tests\Feature\Public;

use App\Models\BoardMember;
use App\Models\File;
use App\Models\FoundingMember;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembersDirectoryPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_page_renders_profile_photos_and_styled_cards(): void
    {
        $typeWithPhoto = MembershipType::factory()->create([
            'order_index' => 0,
            'name_en' => 'Regular',
        ]);

        $typeWithoutPhoto = MembershipType::factory()->create([
            'order_index' => 1,
            'name_en' => 'Associate',
        ]);

        BoardMember::factory()->create([
            'full_name_en' => 'Sujan Shrestha',
            'role_title_en' => 'President',
            'photo_path' => 'board/members/president.jpg',
            'publish_status' => 'published',
            'is_active' => true,
            'published_at' => now(),
        ]);

        FoundingMember::factory()->create([
            'full_name_en' => 'Hari Gurung',
            'bio_en' => 'Founding chairperson of the association.',
            'photo_path' => null,
            'publish_status' => 'published',
            'is_active' => true,
            'order_index' => 1,
            'published_at' => now(),
        ]);

        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/photos/test-profile.jpg',
            'scope' => 'private',
            'collection' => 'profile',
        ]);

        $memberWithPhotoUser = User::factory()->create([
            'name' => 'Anita Rana',
            'is_member' => true,
        ]);

        Member::factory()
            ->for($typeWithPhoto, 'membershipType')
            ->for($memberWithPhotoUser, 'user')
            ->create([
                'profile_photo_file_id' => $file->id,
                'profile_photo_path' => null,
            ]);

        Member::factory()
            ->count(21)
            ->for($typeWithPhoto, 'membershipType')
            ->create([
                'profile_photo_file_id' => null,
                'profile_photo_path' => null,
            ]);

        $memberWithoutPhotoUser = User::factory()->create([
            'name' => 'Bikash Lama',
            'is_member' => true,
        ]);

        Member::factory()
            ->for($typeWithoutPhoto, 'membershipType')
            ->for($memberWithoutPhotoUser, 'user')
            ->create([
                'profile_photo_file_id' => null,
                'profile_photo_path' => null,
            ]);

        $response = $this->get('/members');

        $response->assertOk();
        $response->assertSee('board/members/president.jpg', false);
        $response->assertSee('Founding Members', false);
        $response->assertSee('aspect-square w-full overflow-hidden', false);
        $response->assertSee('page_'.$typeWithPhoto->id.'=2', false);
        $response->assertSee('alt="Anita Rana"', false);
        $response->assertSee('profile/photos/test-profile.jpg', false);
        $response->assertDontSee('alt="Bikash Lama"', false);
        $response->assertSee('aria-hidden="true" class="font-semibold text-lg"', false);
    }
}
