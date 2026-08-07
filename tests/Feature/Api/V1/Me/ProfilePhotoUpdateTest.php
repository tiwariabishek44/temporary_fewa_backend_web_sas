<?php

namespace Tests\Feature\Api\V1\Me;

use App\Models\File;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ProfilePhotoUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->patchJson('/api/v1/me/profile', [
            'profile_photo_file_id' => 1,
        ]);

        $response->assertUnauthorized();
    }

    public function test_member_can_attach_a_profile_photo(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $file = $this->makePhotoFile();

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'profile_photo_file_id' => $file->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.profile.member.profile_photo_file_id', $file->id);

        $member->refresh();
        $this->assertSame($file->id, $member->profile_photo_file_id);
        $this->assertNull($member->profile_photo_path);
    }

    public function test_registered_non_member_can_attach_a_profile_photo(): void
    {
        // Regression for the silent-failure bug: a registered user without a
        // Member row used to PATCH /api/v1/me/profile with profile_photo_file_id
        // and receive a 200 — but the write was wrapped in `if ($member)` and
        // silently dropped, leaving the API to echo back the placeholder URL.
        // Mirrors test_registered_non_member_can_attach_a_profile_banner.
        $user = User::factory()->create(['is_member' => false]);
        $this->assertNull($user->member);

        $file = $this->makePhotoFile();

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'profile_photo_file_id' => $file->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.profile.member', null);

        $photoUrl = $response->json('data.profile.profile_photo_url');
        $this->assertNotNull($photoUrl);
        $this->assertStringContainsString('/files/private/', $photoUrl, 'photo URL must be a signed private-file URL, not the placeholder');
        $this->assertStringContainsString('signature=', $photoUrl);

        $user->refresh();
        $this->assertSame($file->id, $user->profile_photo_file_id);
        $this->assertNull($user->profile_photo_path);
    }

    public function test_remove_profile_photo_clears_user_columns_for_non_member(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $file = $this->makePhotoFile();

        $user->forceFill([
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ])->save();

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'remove_profile_photo' => true,
        ]);

        $response->assertOk();

        $user->refresh();
        $this->assertNull($user->profile_photo_file_id);
        $this->assertNull($user->profile_photo_path);
    }

    public function test_photo_url_resolves_to_signed_route_for_non_member(): void
    {
        Storage::fake('private');

        $user = User::factory()->create(['is_member' => false]);
        $file = $this->makePhotoFile();
        Storage::disk('private')->put($file->path, 'photo-content');

        $user->forceFill([
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ])->save();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile');

        $response->assertOk();
        $photoUrl = $response->json('data.profile.profile_photo_url');

        $this->assertNotNull($photoUrl);
        $this->assertStringContainsString('/files/private/', $photoUrl);
        $this->assertStringContainsString('signature=', $photoUrl);
        $this->assertStringContainsString('uid='.$user->id, $photoUrl);
    }

    public function test_attaching_invalid_file_id_returns_validation_error(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/profile', [
            'profile_photo_file_id' => 999999,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    private function makePhotoFile(): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'original_name' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 65536,
            'scope' => 'private',
            'collection' => 'profile_photo',
        ]);
    }
}
