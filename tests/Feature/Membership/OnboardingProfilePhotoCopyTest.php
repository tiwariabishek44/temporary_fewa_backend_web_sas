<?php

namespace Tests\Feature\Membership;

use App\Models\AdminUser;
use App\Models\File;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Services\Membership\MembershipOnboardingService;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS2 — Applicant photo carries through to the member profile.
 *
 * An applicant photo is collected at registration as a `file` registration
 * field flagged with options.maps_to = 'profile_photo'. On approval/onboarding
 * the answer (a files.id) is COPIED onto Member.profile_photo_file_id so the
 * photo appears on the member's profile / ID card.
 *
 * The "which file field is the photo" decision is tenant data — there is no
 * hardcoded field code. The marker is options.maps_to so a tenant can name the
 * field whatever they like (applicant_photo, photo, …) and still have it map.
 */
class OnboardingProfilePhotoCopyTest extends TestCase
{
    use RefreshDatabase;

    private function photoFile(?int $ownerUserId = null): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/registration_field/'.Str::uuid().'.jpg',
            'original_name' => 'applicant.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 123456,
            'scope' => 'private',
            'collection' => 'registration_field',
            'owner_user_id' => $ownerUserId,
        ]);
    }

    private function photoField(MembershipType $type): RegistrationField
    {
        $field = RegistrationField::create([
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
            'order_index' => 1,
            'is_active' => true,
        ]);

        $field->update(['for_membership_type_ids' => [$type->id]]);

        return $field->fresh();
    }

    private function approvedRequestWithPhoto(MembershipType $type, RegistrationField $field, File $photo): MembershipRequest
    {
        /** @var MembershipRequest $request */
        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
            'custom_field_values' => ['applicant_photo' => $photo->id],
        ]);

        MembershipRequestFieldValue::query()->create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $field->id,
            'value' => (string) $photo->id,
        ]);

        return $request;
    }

    public function test_onboarding_copies_applicant_photo_to_member_profile_photo_file_id(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '11', 'period_months' => 12]);
        $field = $this->photoField($type);
        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);
        $photo = $this->photoFile($request->user_id);
        $request->update(['custom_field_values' => ['applicant_photo' => $photo->id]]);
        MembershipRequestFieldValue::query()->create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $field->id,
            'value' => (string) $photo->id,
        ]);

        $membership = app(MembershipOnboardingService::class)
            ->handle($request->fresh(), AdminUser::factory()->create());

        /** @var Member $member */
        $member = $membership->member->fresh();

        $this->assertSame($photo->id, $member->profile_photo_file_id);
    }

    public function test_no_profile_photo_field_leaves_member_photo_null(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '22', 'period_months' => 12]);

        // A file field WITHOUT maps_to=profile_photo must NOT be copied.
        $field = RegistrationField::create([
            'code' => 'some_doc',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Some Document',
            'options' => ['multiple' => false],
            'order_index' => 1,
            'is_active' => true,
        ]);
        $field->update(['for_membership_type_ids' => [$type->id]]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);
        $file = $this->photoFile($request->user_id);
        $request->update(['custom_field_values' => ['some_doc' => $file->id]]);
        MembershipRequestFieldValue::query()->create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $field->id,
            'value' => (string) $file->id,
        ]);

        $membership = app(MembershipOnboardingService::class)
            ->handle($request->fresh(), AdminUser::factory()->create());

        $this->assertNull($membership->member->fresh()->profile_photo_file_id);
    }

    public function test_copy_does_not_overwrite_a_member_photo_already_set(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '33', 'period_months' => 12]);
        $field = $this->photoField($type);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);
        $photo = $this->photoFile($request->user_id);
        $request->update(['custom_field_values' => ['applicant_photo' => $photo->id]]);
        MembershipRequestFieldValue::query()->create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $field->id,
            'value' => (string) $photo->id,
        ]);

        // Member already exists with a photo (e.g. user uploaded one on their profile).
        $existing = $this->photoFile($request->user_id);
        Member::query()->create([
            'user_id' => $request->user_id,
            'profile_photo_file_id' => $existing->id,
        ]);

        $membership = app(MembershipOnboardingService::class)
            ->handle($request->fresh(), AdminUser::factory()->create());

        // The existing, member-chosen photo wins; the applicant photo does not clobber it.
        $this->assertSame($existing->id, $membership->member->fresh()->profile_photo_file_id);
    }

    public function test_copy_is_idempotent_on_rerun(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '44', 'period_months' => 12]);
        $field = $this->photoField($type);
        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);
        $photo = $this->photoFile($request->user_id);
        $request->update(['custom_field_values' => ['applicant_photo' => $photo->id]]);
        MembershipRequestFieldValue::query()->create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $field->id,
            'value' => (string) $photo->id,
        ]);

        $service = app(MembershipOnboardingService::class);
        $admin = AdminUser::factory()->create();

        $service->handle($request->fresh(), $admin);
        $membership = $service->handle($request->fresh(), $admin);

        $this->assertSame($photo->id, $membership->member->fresh()->profile_photo_file_id);
    }
}
