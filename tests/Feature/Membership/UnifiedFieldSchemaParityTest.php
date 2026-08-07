<?php

namespace Tests\Feature\Membership;

use App\Models\AdminUser;
use App\Models\File;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Membership\AdminOnboardService;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\RegistrationService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Settings\Settings;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS1 — the SINGLE-SOURCE-OF-TRUTH guarantee: the active registration-field set
 * for a membership type (including a `file` field) is identical across every
 * surface, and a request created through each surface stores the same
 * normalized rows + custom_field_values JSON.
 *
 * Surfaces under test:
 *   - Web wizard data    → RegistrationFieldService::activeFieldsForMembershipType
 *     (RegistrationWizard::selectType + MemberCreate::loadRegistrationFields both
 *      consume exactly this).
 *   - Admin manual-add   → the SAME service call (MemberCreate uses it).
 *   - Mobile API schema  → MembershipApplicationService::getApplicationSchema
 *     (the GET .../application/schema + profile/completion-schema payload).
 */
class UnifiedFieldSchemaParityTest extends TestCase
{
    use RefreshDatabase;

    private function seedTypeWithFileField(): array
    {
        $type = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
            'default_renewal_charge' => 0,
            'auto_approve' => true,
        ]);

        $text = RegistrationField::create([
            'code' => 'full_name',
            'field_type' => RegistrationField::TYPE_TEXT,
            'label_en' => 'Full Name',
            'label_ne' => 'पूरा नाम',
            'order_index' => 1,
            'is_active' => true,
        ]);
        $text->update(['for_membership_type_ids' => [$type->id]]);

        $file = RegistrationField::create([
            'code' => 'applicant_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Applicant Photo',
            'label_ne' => 'आवेदकको फोटो',
            'options' => [
                'accept' => ['image/jpeg', 'image/png'],
                'max_kb' => 5120,
                'multiple' => false,
            ],
            'order_index' => 2,
            'is_active' => true,
        ]);
        $file->update(['for_membership_type_ids' => [$type->id]]);

        return [$type, $text, $file];
    }

    private function storedFile(): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/registration_field/'.Str::uuid().'.jpg',
            'original_name' => 'id-photo.jpg',
            'mime_type' => 'image/jpeg',
            'scope' => 'private',
            'collection' => 'registration_field',
        ]);
    }

    public function test_same_active_field_set_across_wizard_admin_and_api_schema(): void
    {
        [$type] = $this->seedTypeWithFileField();

        // Web wizard + admin manual-add both consume this exact collection.
        $shared = app(RegistrationFieldService::class)
            ->activeFieldsForMembershipType($type->id)
            ->all();

        // Mobile API schema wraps the same source.
        $apiSchema = app(MembershipApplicationService::class)->getApplicationSchema($type->id);
        $apiFields = $apiSchema['fields'];

        // Same codes, types and order across all three surfaces.
        $sharedCodes = array_column($shared, 'code');
        $apiCodes = array_column($apiFields, 'code');
        $this->assertSame($sharedCodes, $apiCodes);
        $this->assertSame(['full_name', 'applicant_photo'], $sharedCodes);

        $sharedTypes = array_column($shared, 'field_type');
        $apiTypes = array_column($apiFields, 'field_type');
        $this->assertSame($sharedTypes, $apiTypes);
        $this->assertContains(RegistrationField::TYPE_FILE, $apiTypes);

        // The file field's settings (accept / max_kb / multiple) ride in options
        // and survive identically into the API schema for mobile to render.
        $apiFile = collect($apiFields)->firstWhere('code', 'applicant_photo');
        $sharedFile = collect($shared)->firstWhere('code', 'applicant_photo');
        $this->assertSame($sharedFile['options'], $apiFile['options']);
        $this->assertSame(['image/jpeg', 'image/png'], $apiFile['options']['accept']);
        $this->assertSame(5120, $apiFile['options']['max_kb']);
        $this->assertFalse($apiFile['options']['multiple']);

        // Each field carries the keys the contract promises.
        foreach ($apiFields as $f) {
            foreach (['id', 'code', 'field_type', 'label_en', 'label_ne', 'options', 'validation_rules', 'requirement', 'order_index'] as $key) {
                $this->assertArrayHasKey($key, $f, "API schema field missing key: {$key}");
            }
        }
    }

    public function test_file_answer_storage_is_uniform_across_self_service_and_admin_surfaces(): void
    {
        [$type, $textField, $fileField] = $this->seedTypeWithFileField();

        // --- Surface A: self-service (web wizard + mobile API share completeProfile) ---
        $userA = User::factory()->create(['is_member' => false]);
        $fileA = $this->storedFile();
        // Self-service uploads carry the uploading user (C1 IDOR fix).
        $fileA->update(['owner_user_id' => $userA->id]);
        $requestA = app(RegistrationService::class)->completeProfile(
            user: $userA,
            membershipTypeId: $type->id,
            fieldValues: ['full_name' => 'Asha', 'applicant_photo' => $fileA->id],
            documentData: [],
            acceptTerms: true,
            phone: '9800000011',
        );

        // --- Surface B: admin manual-add ---
        $fileB = $this->storedFile();
        $admin = AdminUser::factory()->create();
        $validatedB = app(RegistrationFieldService::class)->validateFieldValues(
            ['full_name' => 'Asha', 'applicant_photo' => $fileB->id],
            $type->id,
        );
        $memberB = app(AdminOnboardService::class)->onboard(
            userData: ['name' => 'Asha B', 'email' => 'ashab@example.com', 'phone' => '9800000022'],
            membershipTypeId: $type->id,
            termStatus: 'pending',
            termStart: null,
            documents: [],
            adminUser: $admin,
            fieldValues: $validatedB,
            skipDocuments: true,
        );
        $requestB = $memberB->user->membershipRequests()->latest()->first();

        // Normalized rows: each surface stored ONE file row keyed by the file field id.
        $rowA = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $requestA->id)
            ->where('registration_field_id', $fileField->id)
            ->firstOrFail();
        $rowB = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $requestB->id)
            ->where('registration_field_id', $fileField->id)
            ->firstOrFail();

        $this->assertSame((string) $fileA->id, $rowA->value);
        $this->assertSame((string) $fileB->id, $rowB->value);

        // custom_field_values JSON mirror carries the file id under the field code on BOTH.
        $this->assertSame($fileA->id, (int) $requestA->custom_field_values['applicant_photo']);
        $this->assertSame($fileB->id, (int) $requestB->fresh()->custom_field_values['applicant_photo']);

        // And the text field stored uniformly too (sanity: file didn't disturb the shape).
        $textRowA = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $requestA->id)
            ->where('registration_field_id', $textField->id)
            ->firstOrFail();
        $this->assertSame('Asha', $textRowA->value);
    }
}
