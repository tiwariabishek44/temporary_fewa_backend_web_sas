<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\PrivateFileDownloadController;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Membership\RegistrationService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Media\FileUploader;
use Illuminate\Http\Testing\File as FakeFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * C1 (CRITICAL IDOR) + M1 (per-field accept/max_kb backstop) for the unified
 * custom-fields `file` type.
 *
 * The exploit (confirmed by the reviewer): a `file` registration-field answer
 * references a `files.id`. Before the fix, submit validation only did
 * `exists:files,id` (no ownership), so attacker A could submit
 * `fields.<fileField> = <victim B's file id>` — and because the download
 * resolver "owned" a file by whatever value-row referenced it FIRST, the
 * attacker's submit hijacked authz and let them download B's private upload
 * (while locking out the true owner).
 *
 * The fix: `files.owner_user_id` is stamped at self-service upload time; submit
 * validation rejects a foreign/unowned file id; the resolver reads
 * `files.owner_user_id` directly.
 */
class RegistrationFieldFileOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    private function membershipType(): MembershipType
    {
        return MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
            'default_renewal_charge' => 0,
        ]);
    }

    private function fileField(MembershipType $type, array $options = []): RegistrationField
    {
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

        return $field->fresh();
    }

    /** A `files` row as if uploaded by a given user (owner stamped). */
    private function ownedFile(?int $ownerUserId, array $attrs = []): File
    {
        return File::query()->create(array_merge([
            'disk' => 'private',
            'path' => 'uploads/registration_field/'.Str::uuid().'.jpg',
            'original_name' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
            'scope' => 'private',
            'collection' => 'registration_field',
            'owner_user_id' => $ownerUserId,
        ], $attrs));
    }

    private function authorizeFor(string $path): bool
    {
        $controller = new PrivateFileDownloadController;
        $method = new \ReflectionMethod($controller, 'authorizedForPath');
        $method->setAccessible(true);

        return (bool) $method->invoke($controller, Request::create('/files/private/'.$path), $path);
    }

    // ---- Stamping ----------------------------------------------------------

    public function test_web_file_uploader_stamps_owner_from_authenticated_user(): void
    {
        $user = User::factory()->create();
        Auth::guard('web')->setUser($user);

        $stored = app(FileUploader::class)->store(
            FakeFile::image('photo.jpg'),
            'registration_field',
            'private',
        );

        $this->assertSame($user->id, $stored->owner_user_id);
    }

    public function test_admin_upload_leaves_owner_null(): void
    {
        // No web user authenticated (admin guard only) -> owner stays null.
        $admin = AdminUser::factory()->create();
        Auth::guard('admin')->setUser($admin);

        $stored = app(FileUploader::class)->store(
            FakeFile::image('doc.jpg'),
            'registration_field',
            'private',
        );

        $this->assertNull($stored->owner_user_id);
    }

    // ---- C1: submit ownership enforcement (web service path) ---------------

    public function test_owner_may_submit_their_own_file(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $owner = User::factory()->create(['is_member' => false]);
        $file = $this->ownedFile($owner->id);

        $validated = app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $file->id], $type->id, $owner->id);

        $this->assertSame($file->id, (int) $validated['applicant_photo']);
    }

    public function test_attacker_submitting_a_foreign_file_id_is_rejected(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $victim = User::factory()->create(['is_member' => false]);
        $attacker = User::factory()->create(['is_member' => false]);
        $victimFile = $this->ownedFile($victim->id);

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $victimFile->id], $type->id, $attacker->id);
    }

    public function test_unowned_file_id_rejected_for_user_submit(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $attacker = User::factory()->create(['is_member' => false]);
        $orphanFile = $this->ownedFile(null); // admin/legacy upload, no owner

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $orphanFile->id], $type->id, $attacker->id);
    }

    public function test_multiple_file_field_rejects_array_containing_foreign_id(): void
    {
        $type = $this->membershipType();
        $this->fileField($type, ['multiple' => true]);

        $owner = User::factory()->create(['is_member' => false]);
        $victim = User::factory()->create(['is_member' => false]);
        $mine = $this->ownedFile($owner->id);
        $theirs = $this->ownedFile($victim->id);

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => [$mine->id, $theirs->id]], $type->id, $owner->id);
    }

    // ---- C1: admin manual-add (acting user null) ---------------------------

    public function test_admin_may_submit_a_null_owner_file(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $adminUpload = $this->ownedFile(null); // admin uploaded on behalf

        $validated = app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $adminUpload->id], $type->id, null);

        $this->assertSame($adminUpload->id, (int) $validated['applicant_photo']);
    }

    public function test_admin_cannot_submit_an_applicants_owned_file(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $applicant = User::factory()->create(['is_member' => false]);
        $applicantFile = $this->ownedFile($applicant->id);

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $applicantFile->id], $type->id, null);
    }

    // ---- C1: download resolver reads owner_user_id directly -----------------

    public function test_resolver_returns_true_owner_from_files_column(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $owner = User::factory()->create(['is_member' => false]);
        $path = 'uploads/registration_field/'.Str::uuid().'.jpg';
        Storage::disk('private')->put($path, 'bytes');
        $file = $this->ownedFile($owner->id, ['path' => $path]);

        // Owner can download.
        Auth::guard('web')->setUser($owner);
        $this->assertTrue($this->authorizeFor($path));
    }

    public function test_resolver_denies_non_owner_even_without_value_row(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $owner = User::factory()->create(['is_member' => false]);
        $stranger = User::factory()->create(['is_member' => false]);
        $path = 'uploads/registration_field/'.Str::uuid().'.jpg';
        Storage::disk('private')->put($path, 'bytes');
        $this->ownedFile($owner->id, ['path' => $path]);

        Auth::guard('web')->setUser($stranger);
        $this->assertFalse($this->authorizeFor($path));
    }

    public function test_reviewer_can_still_download(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $owner = User::factory()->create(['is_member' => false]);
        $path = 'uploads/registration_field/'.Str::uuid().'.jpg';
        Storage::disk('private')->put($path, 'bytes');
        $this->ownedFile($owner->id, ['path' => $path]);

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->create([
            'name' => 'membership.requests.review',
            'display_name' => 'Review membership requests',
            'group' => 'membership',
        ]);
        $admin->permissions()->attach($permission);
        Auth::guard('admin')->setUser($admin);

        $this->assertTrue($this->authorizeFor($path));
    }

    /**
     * The whole point of C1: a "submit first to hijack" no longer grants access.
     * Attacker references victim's file in their OWN request row, then tries to
     * download. With ownership read from files.owner_user_id, the attacker's row
     * is irrelevant — only the true owner (victim) authorizes.
     */
    public function test_submit_first_to_hijack_does_not_grant_access(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $victim = User::factory()->create(['is_member' => false]);
        $attacker = User::factory()->create(['is_member' => false]);

        $path = 'uploads/registration_field/'.Str::uuid().'.jpg';
        Storage::disk('private')->put($path, 'bytes');
        $victimFile = $this->ownedFile($victim->id, ['path' => $path]);

        // The victim legitimately submits referencing their own file, creating a
        // membership_request_field_values row that points at $victimFile.
        app(RegistrationService::class)->completeProfile(
            user: $victim,
            membershipTypeId: $type->id,
            fieldValues: ['applicant_photo' => $victimFile->id],
            documentData: [],
            acceptTerms: true,
            phone: '98000000'.random_int(10, 99),
        );

        // Now forge a value row that references the victim's file id under the
        // ATTACKER's membership request — the "submit first to hijack" payload.
        // Before C1 this would have made the resolver hand ownership to whichever
        // value row it found; now owner_user_id (= victim) is authoritative, so
        // the forged row is irrelevant and the attacker is denied.
        $attackerRequest = MembershipRequest::factory()->create([
            'user_id' => $attacker->id,
            'membership_type_id' => $type->id,
            'status' => 'pending',
        ]);

        MembershipRequestFieldValue::query()->create([
            'membership_request_id' => $attackerRequest->id,
            'registration_field_id' => RegistrationField::query()->where('code', 'applicant_photo')->value('id'),
            'value' => (string) $victimFile->id,
        ]);

        Auth::guard('web')->setUser($attacker);
        $this->assertFalse($this->authorizeFor($path), 'attacker must not download victim file even after referencing it');
    }

    // ---- M1: per-field accept / max_kb backstop ----------------------------

    public function test_submit_rejects_file_whose_mime_violates_accept(): void
    {
        $type = $this->membershipType();
        // Field accepts only images.
        $this->fileField($type, ['accept' => ['image/jpeg', 'image/png']]);

        $owner = User::factory()->create(['is_member' => false]);
        // But the uploaded file is a PDF (bypassed the generic mobile allowlist).
        $pdf = $this->ownedFile($owner->id, [
            'mime_type' => 'application/pdf',
            'original_name' => 'doc.pdf',
        ]);

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $pdf->id], $type->id, $owner->id);
    }

    public function test_submit_rejects_file_exceeding_max_kb(): void
    {
        $type = $this->membershipType();
        $this->fileField($type, ['max_kb' => 100]); // 100 KB cap

        $owner = User::factory()->create(['is_member' => false]);
        $tooBig = $this->ownedFile($owner->id, [
            'size' => 200 * 1024, // 200 KB
        ]);

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $tooBig->id], $type->id, $owner->id);
    }

    public function test_submit_accepts_file_within_accept_and_max_kb(): void
    {
        $type = $this->membershipType();
        $this->fileField($type, ['accept' => ['image/jpeg'], 'max_kb' => 100]);

        $owner = User::factory()->create(['is_member' => false]);
        $ok = $this->ownedFile($owner->id, [
            'mime_type' => 'image/jpeg',
            'size' => 50 * 1024,
        ]);

        $validated = app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $ok->id], $type->id, $owner->id);

        $this->assertSame($ok->id, (int) $validated['applicant_photo']);
    }
}
