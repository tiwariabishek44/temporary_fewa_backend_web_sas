<?php

namespace Tests\Feature\Api\V1\Me;

use App\Models\File;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ProfileBannerUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->patchJson('/api/v1/me/profile', [
            'profile_banner_file_id' => 1,
        ]);

        $response->assertUnauthorized();
    }

    public function test_member_can_attach_a_profile_banner(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'profile/banners/'.Str::uuid()->toString().'.jpg',
            'original_name' => 'banner.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 65536,
            'scope' => 'private',
            'collection' => 'profile_banner',
        ]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'profile_banner_file_id' => $file->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.profile.profile_banner_file_id', $file->id);

        $user->refresh();
        $this->assertSame($file->id, $user->profile_banner_file_id);
        $this->assertNull($user->profile_banner_path);
    }

    public function test_registered_non_member_can_attach_a_profile_banner(): void
    {
        // Regression for the bug fixed in this change. A registered user who
        // hasn't been approved as a member (no Member row) must still be
        // able to upload + persist a banner.
        $user = User::factory()->create(['is_member' => false]);
        $this->assertNull($user->member);

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'profile/banners/'.Str::uuid()->toString().'.jpg',
            'original_name' => 'banner.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 65536,
            'scope' => 'private',
            'collection' => 'profile_banner',
        ]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'profile_banner_file_id' => $file->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.profile.profile_banner_file_id', $file->id)
            ->assertJsonPath('data.profile.member', null);

        // banner URL must be present (signed) — previously it was silently null
        $bannerUrl = $response->json('data.profile.profile_banner_url');
        $this->assertNotNull($bannerUrl);
        $this->assertStringContainsString('/files/private/', $bannerUrl);

        $user->refresh();
        $this->assertSame($file->id, $user->profile_banner_file_id);
        $this->assertNull($user->profile_banner_path);
    }

    public function test_remove_profile_banner_clears_both_columns(): void
    {
        $user = User::factory()->create();

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'profile/banners/'.Str::uuid()->toString().'.jpg',
            'original_name' => 'banner.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 65536,
            'scope' => 'private',
            'collection' => 'profile_banner',
        ]);

        $user->forceFill([
            'profile_banner_file_id' => $file->id,
            'profile_banner_path' => null,
        ])->save();

        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'remove_profile_banner' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.profile.profile_banner_file_id', null)
            ->assertJsonPath('data.profile.profile_banner_url', null);

        $user->refresh();
        $this->assertNull($user->profile_banner_file_id);
        $this->assertNull($user->profile_banner_path);
    }

    public function test_banner_url_appears_in_profile_response_and_resolves_to_signed_route(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/banners/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_banner',
        ]);
        Storage::disk('private')->put($file->path, 'banner-content');

        $user->forceFill([
            'profile_banner_file_id' => $file->id,
            'profile_banner_path' => null,
        ])->save();

        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile');

        $response->assertOk();
        $bannerUrl = $response->json('data.profile.profile_banner_url');

        $this->assertNotNull($bannerUrl);
        $this->assertStringContainsString('/files/private/', $bannerUrl);
        $this->assertStringContainsString('signature=', $bannerUrl);
        $this->assertStringContainsString((string) $user->id, $bannerUrl);
    }

    public function test_banner_url_is_null_when_no_banner_set(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile');

        $response->assertOk()
            ->assertJsonPath('data.profile.profile_banner_url', null)
            ->assertJsonPath('data.profile.profile_banner_file_id', null);
    }

    public function test_attaching_invalid_file_id_returns_validation_error(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'profile_banner_file_id' => 999999,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }
}
