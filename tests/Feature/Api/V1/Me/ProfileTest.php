<?php

namespace Tests\Feature\Api\V1\Me;

use App\Models\District;
use App\Models\File;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\Province;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_fetch_profile(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile');

        $response->assertOk()
            ->assertJsonPath('data.profile.id', $user->id);
    }

    public function test_profile_exposes_member_address_labels_localised(): void
    {
        $province = Province::query()->create([
            'name_en' => 'Bagmati',
            'name_ne' => 'बागमती',
            'is_active' => true,
        ]);
        $district = District::query()->create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'name_ne' => 'काठमाडौं',
            'is_active' => true,
        ]);
        $localLevel = LocalLevel::query()->create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'name_ne' => 'काठमाडौं महानगरपालिका',
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        Member::factory()->create([
            'user_id' => $user->id,
            'province_id' => $province->id,
            'district_id' => $district->id,
            'local_level_id' => $localLevel->id,
        ]);

        // Default locale (en).
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile')
            ->assertOk()
            ->assertJsonPath('data.profile.member.province', 'Bagmati')
            ->assertJsonPath('data.profile.member.district', 'Kathmandu')
            ->assertJsonPath('data.profile.member.local_level', 'Kathmandu Metropolitan City');

        // ?lang=ne returns Nepali labels.
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile?lang=ne')
            ->assertOk()
            ->assertJsonPath('data.profile.member.province', 'बागमती')
            ->assertJsonPath('data.profile.member.district', 'काठमाडौं')
            ->assertJsonPath('data.profile.member.local_level', 'काठमाडौं महानगरपालिका');
    }

    public function test_profile_address_labels_are_null_when_member_has_no_geo(): void
    {
        $user = User::factory()->create();
        Member::factory()->create([
            'user_id' => $user->id,
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile')
            ->assertOk()
            ->assertJsonPath('data.profile.member.province', null)
            ->assertJsonPath('data.profile.member.district', null)
            ->assertJsonPath('data.profile.member.local_level', null);
    }

    public function test_member_can_toggle_chat_push_preference(): void
    {
        $user = User::factory()->create(['push_notifications_chat_enabled' => true]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'push_notifications_chat_enabled' => false,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.profile.push_notifications_chat_enabled', false);

        $this->assertFalse($user->fresh()->push_notifications_chat_enabled);
    }

    public function test_member_can_update_profile(): void
    {
        $user = User::factory()->create([
            'preferred_locale' => 'en',
        ]);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'testing/avatar.png',
            'original_name' => 'avatar.png',
            'mime_type' => 'image/png',
            'size' => 12345,
            'scope' => 'private',
        ]);

        $payload = [
            'name' => 'Updated Name',
            'phone' => '+977-1-4444444',
            'preferred_locale' => 'ne',
            'profile_photo_file_id' => $file->id,
        ];

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', $payload);

        $response->assertOk();

        $user->refresh();
        $member->refresh();

        $this->assertSame('Updated Name', $user->name);
        $this->assertSame('ne', $user->preferred_locale);
        $this->assertSame($file->id, $member->profile_photo_file_id);
    }

    public function test_profile_photo_url_returns_signed_route_and_allows_download(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/photos/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
        ]);
        Storage::disk('private')->put($file->path, 'profile-content');

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile');

        $response->assertOk();
        $photoUrl = $response->json('data.profile.profile_photo_url');

        $this->assertNotNull($photoUrl);
        $this->assertStringContainsString('/files/private/', $photoUrl);
        $this->assertStringContainsString('signature=', $photoUrl);
        $this->assertStringContainsString((string) $member->user_id, $photoUrl);

        $this->actingAs($user, 'web');

        $this->get($photoUrl)->assertOk();
    }

    public function test_member_can_change_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Secret123!'),
        ]);

        $payload = [
            'current_password' => 'Secret123!',
            'new_password' => 'NewSecret123!',
            'new_password_confirmation' => 'NewSecret123!',
        ];

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/password', $payload);

        $response->assertOk();

        $this->assertTrue(Hash::check('NewSecret123!', $user->fresh()->password));
    }
}
