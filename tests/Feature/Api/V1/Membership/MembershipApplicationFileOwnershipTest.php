<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\File;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * C1 + M1 over the MOBILE contract (POST /api/v1/membership/application).
 *
 * - Uploading via POST /api/v1/files stamps files.owner_user_id = sanctum user.
 * - Submitting another user's file id is rejected at submit (422).
 * - A file whose mime/size violates the field's options.accept / max_kb is
 *   rejected at submit (the server backstop mirrors the web upload guard).
 */
class MembershipApplicationFileOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    private function seedTypeWithFileField(array $options = []): array
    {
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'name_en' => 'Regular',
            'default_renewal_charge' => 0,
            'period_months' => 12,
        ]);

        $field = RegistrationField::create([
            'code' => 'applicant_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Applicant Photo',
            'options' => array_merge([
                'accept' => ['image/jpeg', 'image/png'],
                'max_kb' => 5120,
                'multiple' => false,
            ], $options),
            'order_index' => 1,
            'is_active' => true,
        ]);
        $field->update(['for_membership_type_ids' => [$type->id]]);

        return [$type, $field];
    }

    public function test_mobile_upload_stamps_owner_user_id(): void
    {
        [$type] = $this->seedTypeWithFileField();
        $user = User::factory()->create();

        $upload = $this->actingAs($user, 'sanctum')->postJson('/api/v1/files', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
            'collection' => 'registration_field',
            'scope' => 'private',
        ]);
        $upload->assertCreated();

        $fileId = $upload->json('data.file.id');
        $this->assertSame($user->id, File::query()->findOrFail($fileId)->owner_user_id);
    }

    public function test_mobile_submit_rejects_a_foreign_users_file_id(): void
    {
        [$type] = $this->seedTypeWithFileField();
        $victim = User::factory()->create();
        $attacker = User::factory()->create(['phone' => null, 'is_member' => false]);

        // Victim uploads a private file.
        $victimUpload = $this->actingAs($victim, 'sanctum')->postJson('/api/v1/files', [
            'file' => UploadedFile::fake()->image('victim.jpg'),
            'collection' => 'registration_field',
            'scope' => 'private',
        ]);
        $victimFileId = $victimUpload->json('data.file.id');

        // Attacker submits referencing the victim's file id.
        $submit = $this->actingAs($attacker, 'sanctum')->postJson('/api/v1/membership/application', [
            'membership_type_id' => $type->id,
            'accept_terms' => true,
            'phone' => '9800000125',
            'fields' => [
                'applicant_photo' => $victimFileId,
            ],
        ]);

        $submit->assertStatus(422);
    }

    public function test_mobile_submit_rejects_file_violating_field_accept(): void
    {
        // Field accepts images only.
        [$type] = $this->seedTypeWithFileField(['accept' => ['image/jpeg', 'image/png']]);
        $user = User::factory()->create(['phone' => null, 'is_member' => false]);

        // A PDF persisted directly as an owned registration_field file — the
        // generic /api/v1/files allowlist would let a PDF through, but the
        // per-field accept must reject it at submit.
        $pdf = File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/registration_field/'.Str::uuid().'.pdf',
            'original_name' => 'doc.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'scope' => 'private',
            'collection' => 'registration_field',
            'owner_user_id' => $user->id,
        ]);

        $submit = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/application', [
            'membership_type_id' => $type->id,
            'accept_terms' => true,
            'phone' => '9800000126',
            'fields' => [
                'applicant_photo' => $pdf->id,
            ],
        ]);

        $submit->assertStatus(422);
    }

    public function test_mobile_submit_rejects_file_exceeding_max_kb(): void
    {
        [$type] = $this->seedTypeWithFileField(['max_kb' => 100]);
        $user = User::factory()->create(['phone' => null, 'is_member' => false]);

        $tooBig = File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/registration_field/'.Str::uuid().'.jpg',
            'original_name' => 'big.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 250 * 1024,
            'scope' => 'private',
            'collection' => 'registration_field',
            'owner_user_id' => $user->id,
        ]);

        $submit = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/application', [
            'membership_type_id' => $type->id,
            'accept_terms' => true,
            'phone' => '9800000127',
            'fields' => [
                'applicant_photo' => $tooBig->id,
            ],
        ]);

        $submit->assertStatus(422);
    }

    public function test_mobile_owner_can_submit_their_own_file(): void
    {
        [$type, $field] = $this->seedTypeWithFileField();
        $user = User::factory()->create(['phone' => null, 'is_member' => false]);

        $upload = $this->actingAs($user, 'sanctum')->postJson('/api/v1/files', [
            'file' => UploadedFile::fake()->image('mine.jpg'),
            'collection' => 'registration_field',
            'scope' => 'private',
        ]);
        $fileId = $upload->json('data.file.id');

        $submit = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/application', [
            'membership_type_id' => $type->id,
            'accept_terms' => true,
            'phone' => '9800000128',
            'fields' => [
                'applicant_photo' => $fileId,
            ],
        ]);

        $submit->assertCreated();
    }
}
