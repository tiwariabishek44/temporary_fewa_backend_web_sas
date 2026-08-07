<?php

namespace Tests\Feature\Avatars;

use App\Livewire\Admin\Membership\MemberForm;
use App\Livewire\User\Profile\MemberHero;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\BoardMember;
use App\Models\File;
use App\Models\Member;
use App\Models\Permission;
use App\Models\User;
use App\Services\Mobile\HomeFeedService;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * A3 — Stop baking the beer/profile placeholder at the avatar chokepoints.
 *
 * When there is no real uploaded photo, the photo field returns `null` so the
 * client renders initials from the entity's name. Real uploaded photos are
 * always preserved.
 */
class InitialsFallbackTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------
    // Member::profilePhotoUrl()
    // -----------------------------------------------------------------------

    public function test_member_profile_photo_url_is_null_when_no_real_photo(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id'               => $user->id,
            'profile_photo_path'    => null,
            'profile_photo_file_id' => null,
        ]);

        $this->assertNull($member->profilePhotoUrl());
    }

    public function test_member_profile_photo_url_does_not_bake_default_placeholder(): void
    {
        // Even with the default-path AppSetting present, an unset member photo
        // must NOT resolve to the baked sample/placeholder image.
        $this->setSetting('media.profile_default_path', 'placeholders/samle-profile-picture.jpeg');

        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id'               => $user->id,
            'profile_photo_path'    => null,
            'profile_photo_file_id' => null,
        ]);

        $this->assertNull($member->profilePhotoUrl());
    }

    public function test_member_profile_photo_url_preserved_when_real_photo_path(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id'               => $user->id,
            'profile_photo_path'    => 'members/real-photo.jpg',
            'profile_photo_file_id' => null,
        ]);

        $url = $member->profilePhotoUrl();
        $this->assertIsString($url);
        $this->assertStringContainsString('members/real-photo.jpg', $url);
    }

    public function test_member_profile_photo_url_preserved_when_real_photo_file(): void
    {
        $file = File::query()->create([
            'disk' => 'private', 'path' => 'members/file.jpg', 'original_name' => 'file.jpg',
            'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'private', 'collection' => 'profile-photos',
        ]);
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id'               => $user->id,
            'profile_photo_path'    => null,
            'profile_photo_file_id' => $file->id,
        ]);

        $this->assertIsString($member->profilePhotoUrl());
    }

    // -----------------------------------------------------------------------
    // The two avatar-removal CHOKEPOINTS that used to bake the placeholder
    // path back into profile_photo_path. Both must leave it null so
    // profilePhotoUrl() (asserted above to already do the right thing for a
    // null path) actually returns null once removal runs.
    // -----------------------------------------------------------------------

    public function test_member_hero_remove_avatar_leaves_profile_photo_path_null(): void
    {
        $this->setSetting('media.profile_default_path', 'placeholders/samle-profile-picture.jpeg');

        $file = File::query()->create([
            'disk' => 'private', 'path' => 'members/file.jpg', 'original_name' => 'file.jpg',
            'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'private', 'collection' => 'profile_photo',
        ]);
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id'               => $user->id,
            'is_active'              => true,
            'profile_photo_path'    => null,
            'profile_photo_file_id' => $file->id,
        ]);

        $this->actingAs($user);

        Livewire::test(MemberHero::class, ['editable' => true])
            ->call('removeAvatar')
            ->assertHasNoErrors();

        $member->refresh();
        $this->assertNull($member->profile_photo_file_id);
        $this->assertNull($member->profile_photo_path);
        $this->assertNull($member->profilePhotoUrl());
    }

    public function test_admin_delete_profile_photo_leaves_profile_photo_path_null(): void
    {
        $this->setSetting('media.profile_default_path', 'placeholders/samle-profile-picture.jpeg');

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.members.manage'],
            ['display_name' => 'Manage members', 'group' => 'membership'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        $file = File::query()->create([
            'disk' => 'private', 'path' => 'members/file.jpg', 'original_name' => 'file.jpg',
            'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'private', 'collection' => 'profile_photo',
        ]);
        $member = Member::factory()->create([
            'profile_photo_path'    => null,
            'profile_photo_file_id' => $file->id,
        ]);

        $this->actingAs($admin, 'admin');

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('deleteProfilePhoto')
            ->assertHasNoErrors();

        $member->refresh();
        $this->assertNull($member->profile_photo_file_id);
        $this->assertNull($member->profile_photo_path);
        $this->assertNull($member->profilePhotoUrl());
    }

    // -----------------------------------------------------------------------
    // User::profilePhotoUrl()
    // -----------------------------------------------------------------------

    public function test_user_profile_photo_url_is_null_when_no_real_photo(): void
    {
        $this->setSetting('media.profile_default_path', 'placeholders/samle-profile-picture.jpeg');

        $user = User::factory()->create([
            'profile_photo_path'    => null,
            'profile_photo_file_id' => null,
        ]);

        $this->assertNull($user->profilePhotoUrl());
    }

    public function test_user_profile_photo_url_preserved_when_real_photo_path(): void
    {
        $user = User::factory()->create([
            'profile_photo_path'    => 'users/real.jpg',
            'profile_photo_file_id' => null,
        ]);

        $url = $user->profilePhotoUrl();
        $this->assertIsString($url);
        $this->assertStringContainsString('users/real.jpg', $url);
    }

    // -----------------------------------------------------------------------
    // HomeFeedService::buildBoardMembers() — no beer placeholder, name present
    // -----------------------------------------------------------------------

    public function test_home_feed_board_member_photo_url_null_without_photo(): void
    {
        $this->enableModule('board_members');

        BoardMember::factory()->create([
            'full_name_en'   => 'Ram Bahadur',
            'full_name_ne'   => 'राम बहादुर',
            'photo_path'     => null,
            'is_active'      => true,
            'publish_status' => 'published',
            'published_at'   => now(),
            'order_index'    => 1,
        ]);

        $rows = $this->callBuildBoardMembers('en');

        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]['photo_url']);
        $this->assertSame('Ram Bahadur', $rows[0]['full_name']);
    }

    public function test_home_feed_board_member_photo_url_preserved_with_photo(): void
    {
        Storage::fake('public');
        $this->enableModule('board_members');

        BoardMember::factory()->create([
            'full_name_en'   => 'Sita Devi',
            'photo_path'     => 'board/sita.jpg',
            'is_active'      => true,
            'publish_status' => 'published',
            'published_at'   => now(),
            'order_index'    => 1,
        ]);

        $rows = $this->callBuildBoardMembers('en');

        $this->assertIsString($rows[0]['photo_url']);
        $this->assertStringContainsString('board/sita.jpg', $rows[0]['photo_url']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function callBuildBoardMembers(string $locale): array
    {
        $service = app(HomeFeedService::class);
        $method = new ReflectionMethod($service, 'buildBoardMembers');
        $method->setAccessible(true);

        return $method->invoke($service, $locale) ?? [];
    }

    private function setSetting(string $key, string $value): void
    {
        AppSetting::query()->updateOrCreate(['key' => $key], ['value_string' => $value]);
        Settings::flushCache();
    }

    private function enableModule(string $key): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.' . $key],
            ['value_bool' => true],
        );
        Settings::flushCache();
    }
}
