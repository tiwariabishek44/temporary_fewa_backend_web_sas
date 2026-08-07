<?php

namespace Tests\Feature\Api\V1\Me;

use App\Models\File;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class ProfileSignatureTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function memberUser(): User
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        return $user;
    }

    private function privateSignatureFile(string $role = 'president'): File
    {
        return File::factory()->create([
            'disk' => 'private',
            'path' => "id-cards/templates/1/{$role}_signature/sig_".Str::random(8).'.png',
            'scope' => 'private',
            'collection' => 'id_card_template_signature',
        ]);
    }

    // -----------------------------------------------------------------------
    // Tests
    // -----------------------------------------------------------------------

    public function test_member_payload_includes_signature_url_keys(): void
    {
        $user = $this->memberUser();
        Sanctum::actingAs($user);

        $r = $this->getJson('/api/v1/me/profile');

        $r->assertOk();
        $this->assertArrayHasKey('president_signature_url', $r->json('data.profile.member'));
        $this->assertArrayHasKey('secretary_signature_url', $r->json('data.profile.member'));
    }

    public function test_signature_urls_are_null_when_no_default_template(): void
    {
        // Ensure no default template exists
        IdCardTemplate::query()->where('is_default', true)->update(['is_default' => false]);

        $user = $this->memberUser();
        Sanctum::actingAs($user);

        $r = $this->getJson('/api/v1/me/profile');

        $r->assertOk();
        $this->assertNull($r->json('data.profile.member.president_signature_url'));
        $this->assertNull($r->json('data.profile.member.secretary_signature_url'));
    }

    public function test_signature_urls_are_null_when_template_has_no_signature_files(): void
    {
        IdCardTemplate::factory()->create(['is_default' => true]);

        $user = $this->memberUser();
        Sanctum::actingAs($user);

        $r = $this->getJson('/api/v1/me/profile');

        $r->assertOk();
        $this->assertNull($r->json('data.profile.member.president_signature_url'));
        $this->assertNull($r->json('data.profile.member.secretary_signature_url'));
    }

    public function test_president_signature_url_is_signed_url_when_set(): void
    {
        Storage::fake('private');

        $presFile = $this->privateSignatureFile('president');
        Storage::disk('private')->put($presFile->path, 'fake-image-data');

        IdCardTemplate::factory()->create([
            'is_default' => true,
            'president_signature_file_id' => $presFile->id,
        ]);

        $user = $this->memberUser();
        Sanctum::actingAs($user);

        $r = $this->getJson('/api/v1/me/profile');

        $r->assertOk();

        $presUrl = $r->json('data.profile.member.president_signature_url');
        $this->assertNotNull($presUrl);
        $this->assertStringContainsString('files/private', $presUrl);
        $this->assertStringContainsString('signature', $presUrl);

        // Secretary should still be null
        $this->assertNull($r->json('data.profile.member.secretary_signature_url'));
    }

    public function test_secretary_signature_url_is_signed_url_when_set(): void
    {
        Storage::fake('private');

        $secFile = $this->privateSignatureFile('secretary');
        Storage::disk('private')->put($secFile->path, 'fake-image-data');

        IdCardTemplate::factory()->create([
            'is_default' => true,
            'secretary_signature_file_id' => $secFile->id,
        ]);

        $user = $this->memberUser();
        Sanctum::actingAs($user);

        $r = $this->getJson('/api/v1/me/profile');

        $r->assertOk();

        $secUrl = $r->json('data.profile.member.secretary_signature_url');
        $this->assertNotNull($secUrl);
        $this->assertStringContainsString('files/private', $secUrl);

        $this->assertNull($r->json('data.profile.member.president_signature_url'));
    }

    public function test_both_signature_urls_when_both_are_set(): void
    {
        Storage::fake('private');

        $presFile = $this->privateSignatureFile('president');
        $secFile = $this->privateSignatureFile('secretary');
        Storage::disk('private')->put($presFile->path, 'fake-pres');
        Storage::disk('private')->put($secFile->path, 'fake-sec');

        IdCardTemplate::factory()->create([
            'is_default' => true,
            'president_signature_file_id' => $presFile->id,
            'secretary_signature_file_id' => $secFile->id,
        ]);

        $user = $this->memberUser();
        Sanctum::actingAs($user);

        $r = $this->getJson('/api/v1/me/profile');

        $r->assertOk();

        $this->assertNotNull($r->json('data.profile.member.president_signature_url'));
        $this->assertNotNull($r->json('data.profile.member.secretary_signature_url'));

        // The two URLs should be different (different paths)
        $this->assertNotEquals(
            $r->json('data.profile.member.president_signature_url'),
            $r->json('data.profile.member.secretary_signature_url'),
        );
    }

    public function test_non_member_user_has_null_member_payload(): void
    {
        $user = User::factory()->create(); // no Member row
        Sanctum::actingAs($user);

        $r = $this->getJson('/api/v1/me/profile');

        $r->assertOk();
        $this->assertNull($r->json('data.profile.member'));
    }
}
