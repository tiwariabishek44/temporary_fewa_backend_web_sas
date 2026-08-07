<?php

namespace Tests\Feature\Membership;

use App\Models\File;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Membership\AdminPhotoBackfill;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The one-time backfill for Rolpali's EXISTING admin-created members whose
 * applicant photo was captured but never copied onto profile_photo_file_id
 * (AdminOnboardService::onboard() didn't run the copy step before this fix).
 *
 * Mirrors the fail-closed-on-ambiguity posture of
 * 2026_07_14_100000_backfill_owner_user_id_on_profile_photo_files and the
 * Rolpali-identity-gate test structure of RolpaliContactFieldRemovalTest.
 */
class AdminPhotoBackfillTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $id, ?string $slug = null): Tenant
    {
        $tenant = new Tenant;
        $tenant->id = $id;
        $tenant->slug = $slug ?? $id;

        return $tenant;
    }

    private function nullOwnerFile(): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/registration_field/'.Str::uuid().'.jpg',
            'original_name' => 'applicant.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 123456,
            'scope' => 'private',
            'collection' => 'registration_field',
            'owner_user_id' => null,
        ]);
    }

    private function photoField(MembershipType $type): RegistrationField
    {
        $field = RegistrationField::create([
            'code' => 'applicant_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Applicant Photo',
            'options' => [
                'accept' => ['image/jpeg', 'image/png'],
                'max_kb' => 5120,
                'multiple' => false,
                'maps_to' => 'profile_photo',
            ],
            'order_index' => 1,
            'is_active' => true,
        ]);

        $field->update(['for_membership_type_ids' => [$type->id]]);

        return $field->fresh();
    }

    private function adminCreatedMemberWithPhotoAnswer(MembershipType $type, File $photo): Member
    {
        $member = Member::factory()->create([
            'membership_type_id' => $type->id,
            'account_source' => Member::ACCOUNT_SOURCE_ADMIN_MANUAL,
            'profile_photo_file_id' => null,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $type->id,
            'submitted_via' => 'admin_manual',
            'custom_field_values' => ['applicant_photo' => $photo->id],
        ]);

        return $member;
    }

    public function test_it_backfills_the_sole_unambiguous_candidate_for_rolpali(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '95', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->nullOwnerFile();
        $member = $this->adminCreatedMemberWithPhotoAnswer($type, $photo);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(1, $changed);
        $this->assertSame($photo->id, $member->fresh()->profile_photo_file_id);
    }

    public function test_it_no_ops_for_a_non_rolpali_tenant_and_leaves_data_untouched(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '96', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->nullOwnerFile();
        $member = $this->adminCreatedMemberWithPhotoAnswer($type, $photo);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('ncda'));

        $this->assertSame(0, $changed);
        $this->assertNull($member->fresh()->profile_photo_file_id);
    }

    public function test_it_no_ops_for_a_null_tenant(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '97', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->nullOwnerFile();
        $member = $this->adminCreatedMemberWithPhotoAnswer($type, $photo);

        $this->assertSame(0, AdminPhotoBackfill::backfillForTenant(null));
        $this->assertNull($member->fresh()->profile_photo_file_id);
    }

    public function test_it_never_touches_a_member_who_already_has_a_photo(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '98', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->nullOwnerFile();
        $existing = $this->nullOwnerFile();

        $member = Member::factory()->create([
            'membership_type_id' => $type->id,
            'account_source' => Member::ACCOUNT_SOURCE_ADMIN_MANUAL,
            'profile_photo_file_id' => $existing->id,
        ]);
        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $type->id,
            'submitted_via' => 'admin_manual',
            'custom_field_values' => ['applicant_photo' => $photo->id],
        ]);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertSame($existing->id, $member->fresh()->profile_photo_file_id);
    }

    public function test_it_ignores_non_admin_manual_members(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '99', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->nullOwnerFile();

        $member = Member::factory()->create([
            'membership_type_id' => $type->id,
            'account_source' => Member::ACCOUNT_SOURCE_SELF_SERVICE,
            'profile_photo_file_id' => null,
        ]);
        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $type->id,
            'submitted_via' => 'self_service',
            'custom_field_values' => ['applicant_photo' => $photo->id],
        ]);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertNull($member->fresh()->profile_photo_file_id);
    }

    public function test_it_skips_a_member_with_multiple_disagreeing_candidates(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '100', 'period_months' => 12]);
        $this->photoField($type);
        $photoA = $this->nullOwnerFile();
        $photoB = $this->nullOwnerFile();

        $member = Member::factory()->create([
            'membership_type_id' => $type->id,
            'account_source' => Member::ACCOUNT_SOURCE_ADMIN_MANUAL,
            'profile_photo_file_id' => null,
        ]);
        // Two membership_requests for the same user (e.g. an initial admin
        // create + a later renewal request) referencing DIFFERENT photos —
        // ambiguous, must fail closed.
        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $type->id,
            'submitted_via' => 'admin_manual',
            'custom_field_values' => ['applicant_photo' => $photoA->id],
        ]);
        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $type->id,
            'submitted_via' => 'admin_manual',
            'custom_field_values' => ['applicant_photo' => $photoB->id],
        ]);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertNull($member->fresh()->profile_photo_file_id);
    }

    public function test_it_skips_a_candidate_file_whose_owner_is_not_null(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '101', 'period_months' => 12]);
        $this->photoField($type);

        $someOtherUser = User::factory()->create();
        $notAdminUploaded = File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/registration_field/'.Str::uuid().'.jpg',
            'original_name' => 'applicant.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 123456,
            'scope' => 'private',
            'collection' => 'registration_field',
            'owner_user_id' => $someOtherUser->id,
        ]);

        $member = $this->adminCreatedMemberWithPhotoAnswer($type, $notAdminUploaded);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertNull($member->fresh()->profile_photo_file_id);
    }

    public function test_it_skips_a_candidate_file_already_claimed_by_another_member(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '102', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->nullOwnerFile();

        // Another member already claims this exact file id.
        Member::factory()->create([
            'membership_type_id' => $type->id,
            'profile_photo_file_id' => $photo->id,
        ]);

        $member = $this->adminCreatedMemberWithPhotoAnswer($type, $photo);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertNull($member->fresh()->profile_photo_file_id);
    }

    public function test_it_skips_a_candidate_file_already_claimed_by_a_user(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '103', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->nullOwnerFile();

        $claimingUser = User::factory()->create(['profile_photo_file_id' => $photo->id]);

        $member = $this->adminCreatedMemberWithPhotoAnswer($type, $photo);
        $this->assertNotSame($claimingUser->id, $member->user_id);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertNull($member->fresh()->profile_photo_file_id);
    }

    public function test_it_is_idempotent(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '104', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->nullOwnerFile();
        $member = $this->adminCreatedMemberWithPhotoAnswer($type, $photo);

        $this->assertSame(1, AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa')));
        // Second run: member already has a photo — no candidates left to touch.
        $this->assertSame(0, AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa')));

        $this->assertSame($photo->id, $member->fresh()->profile_photo_file_id);
    }

    public function test_it_leaves_a_member_with_no_captured_photo_answer_untouched(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '105', 'period_months' => 12]);
        $this->photoField($type);

        $member = Member::factory()->create([
            'membership_type_id' => $type->id,
            'account_source' => Member::ACCOUNT_SOURCE_ADMIN_MANUAL,
            'profile_photo_file_id' => null,
        ]);
        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $type->id,
            'submitted_via' => 'admin_manual',
            'custom_field_values' => [],
        ]);

        $changed = AdminPhotoBackfill::backfillForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertNull($member->fresh()->profile_photo_file_id);
    }
}
