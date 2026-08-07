<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS1 — the MOBILE contract for a `file` registration field, end to end:
 *   1. GET .../application/schema returns the file field (incl. options).
 *   2. POST /api/v1/files (collection=registration_field) returns a file id.
 *   3. POST /api/v1/membership/application with that id as the field answer
 *      stores it exactly like every other field.
 */
class MembershipApplicationFileFieldTest extends TestCase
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

    private function seedTypeWithFileField(): array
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
            'label_ne' => 'आवेदकको फोटो',
            'options' => ['accept' => ['image/jpeg', 'image/png'], 'max_kb' => 5120, 'multiple' => false],
            'order_index' => 1,
            'is_active' => true,
        ]);
        $field->update(['for_membership_type_ids' => [$type->id]]);

        return [$type, $field];
    }

    public function test_schema_endpoint_returns_the_file_field_with_options(): void
    {
        [$type, $field] = $this->seedTypeWithFileField();
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/membership/application/schema?membership_type_id='.$type->id);

        $response->assertOk();

        $fields = $response->json('data.fields');
        $fileField = collect($fields)->firstWhere('code', 'applicant_photo');

        $this->assertNotNull($fileField, 'schema must include the file field');
        $this->assertSame('file', $fileField['field_type']);
        $this->assertSame(['image/jpeg', 'image/png'], $fileField['options']['accept']);
        $this->assertSame(5120, $fileField['options']['max_kb']);
        $this->assertFalse($fileField['options']['multiple']);
    }

    public function test_upload_then_submit_stores_the_file_id_as_the_field_answer(): void
    {
        [$type, $field] = $this->seedTypeWithFileField();
        $user = User::factory()->create(['phone' => null, 'is_member' => false]);

        // 1) Upload the file (collection registration_field).
        $upload = $this->actingAs($user, 'sanctum')->postJson('/api/v1/files', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
            'collection' => 'registration_field',
            'scope' => 'private',
        ]);
        $upload->assertCreated();
        $fileId = $upload->json('data.file.id');
        $this->assertIsInt($fileId);
        $this->assertSame('registration_field', $upload->json('data.file.collection'));

        // 2) Submit the application referencing the uploaded file id.
        $submit = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/application', [
            'membership_type_id' => $type->id,
            'accept_terms' => true,
            'phone' => '9800000123',
            'fields' => [
                'applicant_photo' => $fileId,
            ],
        ]);
        $submit->assertCreated();
        $requestId = $submit->json('data.membership_request.id');

        // 3) Stored uniformly: a normalized row holds the file id.
        $row = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $requestId)
            ->where('registration_field_id', $field->id)
            ->firstOrFail();

        $this->assertSame((string) $fileId, $row->value);
    }

    public function test_submit_rejects_a_nonexistent_file_id(): void
    {
        [$type] = $this->seedTypeWithFileField();
        $user = User::factory()->create(['phone' => null, 'is_member' => false]);

        $submit = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/application', [
            'membership_type_id' => $type->id,
            'accept_terms' => true,
            'phone' => '9800000124',
            'fields' => [
                'applicant_photo' => 987654,
            ],
        ]);

        $submit->assertStatus(422);
    }
}
