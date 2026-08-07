<?php

namespace Tests\Feature\Api;

use App\Models\AppSetting;
use App\Models\DocumentType;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\User;
use App\Support\Settings\Settings;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MembershipSeed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(['key' => 'auth.otp_channel'], ['value_string' => 'email']);
        AppSetting::query()->updateOrCreate(['key' => 'features.enable_sms'], ['value_bool' => false]);
        Settings::flushCache();
    }

    public function test_registration_api_creates_account(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Api Member',
            'email' => 'api-member@example.com',
            'phone' => '9812345678',
            'password' => 'secret123',
        ]);

        $response->assertCreated();
        $response
            ->assertJsonPath('data.user.name', 'Api Member')
            ->assertJsonPath('data.user.email', 'api-member@example.com')
            ->assertJsonPath('data.user.phone', '9812345678')
            ->assertJsonPath('data.user.is_member', false)
            ->assertJsonPath('data.user.profile_completed', false)
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email', 'is_member', 'profile_completed', 'preferred_locale'],
                    'token',
                    'token_type',
                ],
            ]);
        $this->assertDatabaseHas('users', [
            'email' => 'api-member@example.com',
            'phone' => '9812345678',
            'is_member' => false,
        ]);
    }

    public function test_registration_api_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Duplicate',
            'email' => 'taken@example.com',
            'phone' => '9812345679',
            'password' => 'secret123',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonPath('error.details.email.0', fn ($v) => str_contains($v, 'already been taken'));
    }

    public function test_registration_api_requires_phone(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'No Phone',
            'email' => 'no-phone@example.com',
            'password' => 'secret123',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonStructure(['error' => ['details' => ['phone']]]);
        $this->assertDatabaseMissing('users', ['email' => 'no-phone@example.com']);
    }

    public function test_registration_api_rejects_duplicate_phone(): void
    {
        User::factory()->create(['phone' => '9800000022']);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Dup Phone',
            'email' => 'dup-phone@example.com',
            'phone' => '9800000022',
            'password' => 'secret123',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonStructure(['error' => ['details' => ['phone']]]);
        $this->assertDatabaseMissing('users', ['email' => 'dup-phone@example.com']);
    }

    public function test_member_can_retrieve_request_status_and_upload_document(): void
    {
        $this->seed([DocumentTypeSeeder::class, MembershipSeed::class]);
        Storage::fake('private');

        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create([
            'code' => '77',
            'period_months' => 12,
            'default_renewal_charge' => 1000,
        ]);

        DocumentType::query()->each(fn ($d) => $d->update([
            'for_membership_type_ids' => array_unique([...($d->for_membership_type_ids ?? []), $membershipType->id]),
        ]));
        RegistrationField::query()->each(fn ($f) => $f->update([
            'for_membership_type_ids' => array_unique([...($f->for_membership_type_ids ?? []), $membershipType->id]),
        ]));
        $documentType = DocumentType::first();

        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/members/requests/current')
            ->assertOk()
            ->assertJsonPath('data.request.id', $membershipRequest->id);

        $file = UploadedFile::fake()->create('citizenship.pdf', 500, 'application/pdf');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/members/requests/documents', [
                'document_type_code' => $documentType->code,
                'file' => $file,
            ])->assertOk()
            ->assertJsonPath('data.document.code', $documentType->code);

        $this->assertDatabaseHas('membership_request_documents', [
            'membership_request_id' => $membershipRequest->id,
            'document_type_id' => $documentType->id,
        ]);
    }

    public function test_locale_preference_endpoint(): void
    {
        $this->seed([DocumentTypeSeeder::class, MembershipSeed::class]);
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/me/preferences/locale', ['locale' => 'ne'])
            ->assertOk()
            ->assertJsonPath('data.preferred_locale', 'ne');
    }

    public function test_requirements_endpoint_returns_configured_documents(): void
    {
        $this->seed([DocumentTypeSeeder::class, MembershipSeed::class]);
        $membershipType = MembershipType::firstOrFail();

        $response = $this->getJson('/api/v1/membership/documents/requirements?membership_type_id='.$membershipType->id.'&lang=en');

        $response->assertOk()
            ->assertJsonPath('data.membership_type_id', $membershipType->id)
            ->assertJson(fn ($json) => $json->has('data.documents')
                ->whereType('data.documents', 'array')
                ->etc());
    }
}
