<?php

namespace Tests\Feature\Membership;

use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Services\Registration\RegistrationFieldService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS2 — Field parity (Rolpali). Everything the old custom registration form
 * collected must be collectable at register through the unified field engine.
 *
 * Field DEFINITIONS for a real tenant (Rolpali) are tenant data — never
 * hardcoded here. This test SEEDS a representative type + field set that mirrors
 * the legacy intake and asserts the active field set the wizard/admin/API all
 * read (RegistrationFieldService::activeFieldsForMembershipType) exposes every
 * expected code, including a `file` field flagged as the applicant photo.
 *
 * Coverage of the four contact basics (full_name, contact_number, email,
 * current_address):
 *   - full_name / email / phone are the ACCOUNT step (RegistrationWizard
 *     accountRules) — always collected, independent of the custom field set.
 *   - current_address is a custom registration field (seeded below).
 */
class RegistrationFieldParityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The ten legacy registration fields + the applicant photo, mirroring the
     * Rolpali intake shape. Tenant rows are configured in prod; this is a
     * representative seed for the parity assertion.
     *
     * @return array{0: MembershipType, 1: array<int, string>}
     */
    private function seedRolpaliLikeType(): array
    {
        $type = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'General Member',
            'name_ne' => 'साधारण सदस्य',
            'is_active' => true,
        ]);

        // The 10 legacy registration fields (codes mirror the old custom form),
        // plus current_address as a contact basic, plus the applicant photo.
        $defs = [
            ['code' => 'current_address', 'type' => RegistrationField::TYPE_TEXT],
            ['code' => 'permanent_address', 'type' => RegistrationField::TYPE_TEXT],
            ['code' => 'date_of_birth', 'type' => RegistrationField::TYPE_DATE],
            ['code' => 'gender', 'type' => RegistrationField::TYPE_SELECT],
            ['code' => 'citizenship_number', 'type' => RegistrationField::TYPE_TEXT],
            ['code' => 'occupation', 'type' => RegistrationField::TYPE_TEXT],
            ['code' => 'qualification', 'type' => RegistrationField::TYPE_TEXT],
            ['code' => 'blood_group', 'type' => RegistrationField::TYPE_SELECT],
            ['code' => 'emergency_contact', 'type' => RegistrationField::TYPE_PHONE],
            ['code' => 'organization_location', 'type' => RegistrationField::TYPE_LOCATION],
        ];

        $order = 1;
        foreach ($defs as $def) {
            $field = RegistrationField::create([
                'code' => $def['code'],
                'field_type' => $def['type'],
                'label_en' => ucwords(str_replace('_', ' ', $def['code'])),
                'label_ne' => $def['code'].' (ने)',
                'options' => $def['type'] === RegistrationField::TYPE_SELECT
                    ? [['value' => 'a', 'label_en' => 'A', 'label_ne' => 'क'], ['value' => 'b', 'label_en' => 'B', 'label_ne' => 'ख']]
                    : ($def['type'] === RegistrationField::TYPE_LOCATION ? ['level' => RegistrationField::LOCATION_LEVEL_DISTRICT] : []),
                'order_index' => $order++,
                'is_active' => true,
            ]);
            $field->update(['for_membership_type_ids' => [$type->id]]);
        }

        // Applicant photo — a `file` field flagged to map onto the member profile.
        $photo = RegistrationField::create([
            'code' => 'applicant_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Applicant Photo',
            'label_ne' => 'आवेदकको फोटो',
            'options' => [
                'accept' => ['image/jpeg', 'image/png'],
                'max_kb' => 5120,
                'multiple' => false,
                'maps_to' => 'profile_photo',
            ],
            'order_index' => $order++,
            'is_active' => true,
        ]);
        $photo->update(['for_membership_type_ids' => [$type->id]]);

        $expectedCodes = array_merge(
            array_column($defs, 'code'),
            ['applicant_photo'],
        );

        return [$type, $expectedCodes];
    }

    public function test_active_field_set_for_type_includes_all_expected_codes(): void
    {
        [$type, $expectedCodes] = $this->seedRolpaliLikeType();

        $active = app(RegistrationFieldService::class)
            ->activeFieldsForMembershipType($type->id);

        $activeCodes = $active->pluck('code')->all();

        foreach ($expectedCodes as $code) {
            $this->assertContains($code, $activeCodes, "Expected registration field '{$code}' to be active for the type.");
        }

        // current_address (a contact basic) is collected via a custom field.
        $this->assertContains('current_address', $activeCodes);
    }

    public function test_active_field_set_includes_a_file_field_mapped_to_profile_photo(): void
    {
        [$type] = $this->seedRolpaliLikeType();

        $active = app(RegistrationFieldService::class)
            ->activeFieldsForMembershipType($type->id);

        $fileFields = $active->filter(fn (array $f) => $f['field_type'] === RegistrationField::TYPE_FILE);

        $this->assertNotEmpty($fileFields, 'A `file` registration field must be present in the active set.');

        $photo = $fileFields->firstWhere('code', 'applicant_photo');
        $this->assertNotNull($photo);
        $this->assertSame('profile_photo', $photo['options']['maps_to'] ?? null);
    }

    public function test_membership_type_is_selectable_for_registration(): void
    {
        [$type] = $this->seedRolpaliLikeType();

        $types = app(RegistrationFieldService::class)->membershipTypes();

        $this->assertTrue(
            $types->contains(fn (MembershipType $t) => $t->id === $type->id),
            'The seeded membership type must be selectable at registration.'
        );
    }
}
