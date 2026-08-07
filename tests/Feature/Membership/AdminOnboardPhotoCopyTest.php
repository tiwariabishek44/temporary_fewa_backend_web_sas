<?php

namespace Tests\Feature\Membership;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\Renderer;
use App\Services\Membership\AdminOnboardService;
use App\Support\Membership\AdminPhotoCopySetting;
use App\Support\Membership\ProfilePhotoCopier;
use App\Support\Settings\Settings;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS2 admin-parity — the admin manual-add path (AdminOnboardService::onboard)
 * copies the admin-uploaded applicant photo onto Member::profile_photo_file_id,
 * mirroring the public applicant path's unconditional copy-once-if-empty step
 * (see OnboardingProfilePhotoCopyTest), but gated behind the
 * AdminPhotoCopySetting per-tenant setting — default OFF, Rolpali seeded ON.
 *
 * Ownership for this path differs from the public path: MemberCreate's
 * updatedFieldFiles() uploads via FileUploader with no acting `web` session,
 * so the resulting files row has owner_user_id = NULL (see
 * RegistrationFieldService::ownedFileRule()'s C1 semantics for the admin
 * manual-add flow) — never the request's user_id, since that user doesn't
 * exist yet at upload time.
 */
class AdminOnboardPhotoCopyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        AppSetting::query()->where('key', AdminPhotoCopySetting::SETTING_KEY)->delete();
        Settings::flushCache();
    }

    private function adminUploadedPhoto(): File
    {
        // owner_user_id NULL — matches FileUploader's admin-manual-add stamp
        // (no `web` guard session at upload time).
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

    private function onboard(MembershipType $type, File $photo, int $suffix): Member
    {
        $admin = AdminUser::factory()->create();

        return app(AdminOnboardService::class)->onboard(
            userData: [
                'name' => 'Admin Created Member',
                'email' => "admin-created-{$suffix}@example.com",
                'phone' => "98000000{$suffix}",
            ],
            membershipTypeId: $type->id,
            termStatus: 'active',
            termStart: now()->toDateString(),
            documents: [],
            adminUser: $admin,
            fieldValues: ['applicant_photo' => $photo->id],
            skipDocuments: true,
        );
    }

    public function test_setting_on_copies_admin_uploaded_photo_to_member_profile(): void
    {
        AppSetting::updateValue(AdminPhotoCopySetting::SETTING_KEY, ['value_bool' => true]);
        Settings::flushCache();

        $type = MembershipType::factory()->create(['code_numeric' => '91', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->adminUploadedPhoto();

        $member = $this->onboard($type, $photo, 91)->fresh();

        // 1. The DB column.
        $this->assertSame($photo->id, $member->profile_photo_file_id);

        // 2. Member::profilePhotoUrl() — what the /you profile page and every
        // other member-facing surface read. `files.private` binds the file
        // path as a ROUTE segment ({path}), not a query param — decode it
        // back out of the URL path, and check `uid` in the query string.
        $profileUrl = $member->profilePhotoUrl();
        $this->assertNotNull($profileUrl);
        $this->assertStringContainsString($photo->path, $profileUrl);
        $profileQuery = [];
        parse_str((string) parse_url($profileUrl, PHP_URL_QUERY), $profileQuery);
        $this->assertSame((string) $member->user_id, $profileQuery['uid'] ?? null);

        // 3. The REAL (unmocked) IssueService payload builder — what feeds the
        // ID card renderer — must surface the exact same photo reference.
        $payload = app(IssueService::class)->buildPayloadForRecipient('member', $member->id);
        $this->assertNotNull($payload['photo_url'] ?? null);
        $this->assertStringContainsString($photo->path, $payload['photo_url']);

        // 4. The REAL Renderer, given that exact payload, must render a valid
        // ID card without choking on the populated photo_url (skipped if the
        // imagick extension isn't available locally, matching the existing
        // RendererProducesPngFromLayoutTest convention).
        if (! extension_loaded('imagick')) {
            $this->markTestSkipped('imagick missing');
        }

        config(['id-cards.renderer.driver' => 'imagick']);

        $template = IdCardTemplate::factory()->create([
            'layout_key' => 'horizontal-photo-left',
            'has_back' => false,
        ]);
        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'payload_json' => $payload,
        ]);

        $binaries = app(Renderer::class)->render($template, $issue, $payload);

        $this->assertNotEmpty($binaries['front']);
        $this->assertSame("\x89PNG", substr($binaries['front'], 0, 4));
    }

    public function test_setting_off_by_default_does_not_copy_photo(): void
    {
        // No AppSetting row written — every tenant except Rolpali stays here.
        $this->assertFalse(AdminPhotoCopySetting::isEnabled());

        $type = MembershipType::factory()->create(['code_numeric' => '92', 'period_months' => 12]);
        $this->photoField($type);
        $photo = $this->adminUploadedPhoto();

        $member = $this->onboard($type, $photo, 92)->fresh();

        $this->assertNull($member->profile_photo_file_id);
    }

    /**
     * AdminOnboardService::onboard() always INSERTS a brand-new user+member
     * row, so it can never itself be called a second time against a member
     * who already has a photo — there is no admin "re-onboard" flow. The
     * copy-once guard that protects against clobbering (e.g. a member's own
     * /you upload, or a future admin-panel edit/re-upload path reusing this
     * same shared step) lives in ProfilePhotoCopier::copy() itself and is
     * exactly what AdminOnboardService calls — so we exercise that guard
     * directly here, the same way OnboardingProfilePhotoCopyTest proves it
     * for the public path.
     */
    public function test_copy_does_not_overwrite_a_photo_the_member_already_has(): void
    {
        $type = MembershipType::factory()->create(['code_numeric' => '93', 'period_months' => 12]);
        $this->photoField($type);

        $adminUploadedPhoto = $this->adminUploadedPhoto();
        $memberChosenPhoto = $this->adminUploadedPhoto();

        $member = Member::factory()->create([
            'membership_type_id' => $type->id,
            'account_source' => Member::ACCOUNT_SOURCE_ADMIN_MANUAL,
            'profile_photo_file_id' => $memberChosenPhoto->id,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $type->id,
            'submitted_via' => 'admin_manual',
            'custom_field_values' => ['applicant_photo' => $adminUploadedPhoto->id],
        ]);

        $copied = ProfilePhotoCopier::copy($request, $member, null);

        $this->assertFalse($copied);
        $this->assertSame($memberChosenPhoto->id, $member->fresh()->profile_photo_file_id);
    }
}
