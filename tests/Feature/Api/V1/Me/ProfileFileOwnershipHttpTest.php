<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Me;

use App\Models\Domain;
use App\Models\File;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * End-to-end (HTTP) proof that PATCH /api/v1/me/profile refuses a file id that
 * is authoritatively owned by ANOTHER user (audit finding MEDIUM).
 *
 * The rejection is enforced in two layers — UpdateProfileRequest's ownership
 * closure (covered field-level by UpdateProfileRequestFileOwnershipTest) AND a
 * defense-in-depth owner check in ProfileController::update. This test exercises
 * the wired endpoint so a regression in EITHER layer surfaces as a 422, and
 * confirms a caller-owned file is still accepted.
 *
 * TENANCY: /api/v1/me/profile lives in routes/tenant-api.php, so it only
 * resolves on a request carrying a TENANT HOST — a bare-path request 404s before
 * reaching the controller (which is what this test used to do, proving nothing).
 * Mirrors RegisterPhoneNormalizationApiTest: a real tenant + host-matching
 * Domain, and every request built through url().
 *
 * Fixtures are created inside $tenant->run() ON PURPOSE — tenancy binds a
 * SEPARATE `tenant` PDO session for the request, while RefreshDatabase wraps the
 * test body's `mysql` session in an uncommitted transaction, so factory rows
 * would be invisible to the request. See UpdatePasswordApiTest for the full
 * rationale. (Those writes commit, so each test uses distinct emails.)
 */
class ProfileFileOwnershipHttpTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'meprofile.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('meprofile');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    private function url(string $path): string
    {
        return 'http://'.self::HOST.$path;
    }

    private function makePrivateFile(string $collection, ?int $ownerUserId): File
    {
        return File::factory()->create([
            'disk' => 'private',
            'path' => 'profile/'.$collection.'/'.Str::uuid()->toString().'.jpg',
            'scope' => 'private',
            'collection' => $collection,
            'owner_user_id' => $ownerUserId,
        ]);
    }

    public function test_update_rejects_banner_owned_by_another_user(): void
    {
        [$caller, $fileId] = $this->tenant->run(function () {
            $caller = User::factory()->create(['email' => 'banner-caller@example.com']);
            Member::factory()->create(['user_id' => $caller->id]);
            $victim = User::factory()->create(['email' => 'banner-victim@example.com']);

            return [$caller, $this->makePrivateFile('profile_banner', $victim->id)->id];
        });

        $response = $this->actingAs($caller, 'sanctum')->patchJson($this->url('/api/v1/me/profile'), [
            'profile_banner_file_id' => $fileId,
        ]);

        $response->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->tenant->run(function () use ($caller) {
            $this->assertNull(User::query()->findOrFail($caller->id)->profile_banner_file_id);
        });
    }

    public function test_update_rejects_photo_owned_by_another_user(): void
    {
        [$caller, $fileId] = $this->tenant->run(function () {
            $caller = User::factory()->create(['email' => 'photo-caller@example.com']);
            $victim = User::factory()->create(['email' => 'photo-victim@example.com']);

            return [$caller, $this->makePrivateFile('profile_photo', $victim->id)->id];
        });

        $response = $this->actingAs($caller, 'sanctum')->patchJson($this->url('/api/v1/me/profile'), [
            'profile_photo_file_id' => $fileId,
        ]);

        $response->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_update_accepts_banner_owned_by_the_caller(): void
    {
        [$caller, $fileId] = $this->tenant->run(function () {
            $caller = User::factory()->create(['email' => 'own-banner-caller@example.com']);
            Member::factory()->create(['user_id' => $caller->id]);

            return [$caller, $this->makePrivateFile('profile_banner', $caller->id)->id];
        });

        $response = $this->actingAs($caller, 'sanctum')->patchJson($this->url('/api/v1/me/profile'), [
            'profile_banner_file_id' => $fileId,
        ]);

        $response->assertOk()->assertJsonPath('data.profile.profile_banner_file_id', $fileId);

        $this->tenant->run(function () use ($caller, $fileId) {
            $this->assertSame($fileId, User::query()->findOrFail($caller->id)->profile_banner_file_id);
        });
    }
}
