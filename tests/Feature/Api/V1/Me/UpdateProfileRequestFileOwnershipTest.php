<?php

namespace Tests\Feature\Api\V1\Me;

use App\Http\Requests\Api\V1\Me\UpdateProfileRequest;
use App\Models\File;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Write-path defense-in-depth for the profile file-id claim vector.
 *
 * PATCH /api/v1/me/profile lets a caller submit profile_photo_file_id /
 * profile_banner_file_id. The `exists:files,id` rule alone doesn't check
 * ownership, so UpdateProfileRequest adds a closure that rejects a file
 * authoritatively owned by a DIFFERENT user — while staying null-safe for
 * legacy/unstamped ids so it never rejects a legitimate older-build id.
 *
 * The tenant-scoped /api/v1/* route 404s in the local harness (see
 * feedback_tenant_api_tests_404_locally), so we exercise the FormRequest's
 * validation rules directly against the tenant DB rather than over HTTP.
 */
class UpdateProfileRequestFileOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private function validate(User $caller, array $data): \Illuminate\Contracts\Validation\Validator
    {
        $request = UpdateProfileRequest::create('/api/v1/me/profile', 'PATCH', $data);
        $request->setUserResolver(fn () => $caller);

        return Validator::make($data, $request->rules());
    }

    private function makeBanner(?int $ownerUserId): File
    {
        return File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_banner/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_banner',
            'owner_user_id' => $ownerUserId,
        ]);
    }

    public function test_rejects_banner_file_owned_by_another_user(): void
    {
        $caller = User::factory()->create();
        $victim = User::factory()->create();
        $file = $this->makeBanner($victim->id);

        $validator = $this->validate($caller, ['profile_banner_file_id' => $file->id]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('profile_banner_file_id', $validator->errors()->toArray());
    }

    public function test_allows_banner_file_owned_by_the_caller(): void
    {
        $caller = User::factory()->create();
        $file = $this->makeBanner($caller->id);

        $validator = $this->validate($caller, ['profile_banner_file_id' => $file->id]);

        $this->assertFalse($validator->fails(), (string) $validator->errors());
    }

    public function test_allows_null_owner_legacy_banner_file(): void
    {
        // Null-safe: an unstamped legacy id from an older app build must NOT be
        // rejected on the write path (the download path fails closed on it
        // anyway, so accepting the pointer is harmless).
        $caller = User::factory()->create();
        $file = $this->makeBanner(null);

        $validator = $this->validate($caller, ['profile_banner_file_id' => $file->id]);

        $this->assertFalse($validator->fails(), (string) $validator->errors());
    }

    public function test_rejects_photo_file_owned_by_another_user(): void
    {
        $caller = User::factory()->create();
        $victim = User::factory()->create();
        $file = File::factory()->create([
            'disk' => 'private',
            'path' => 'uploads/profile_photo/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'owner_user_id' => $victim->id,
        ]);

        $validator = $this->validate($caller, ['profile_photo_file_id' => $file->id]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('profile_photo_file_id', $validator->errors()->toArray());
    }
}
