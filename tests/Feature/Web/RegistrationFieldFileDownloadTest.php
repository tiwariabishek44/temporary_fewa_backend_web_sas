<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\PrivateFileDownloadController;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Membership\RegistrationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS1 — a `file` registration-field answer is served by the existing private-file
 * controller, authorized by walking value → owning request → owning user: the
 * owning member + reviewing admin may view; a stranger may not.
 *
 * The full HTTP round-trip for files.private 404s in this worktree's test env
 * (tenant-scoped route + faked-storage host mismatch — a pre-existing
 * limitation shared by every profile_photo/payment_slip download test in
 * PrivateFileDownloadTest), so we assert the authorization DECISION directly via
 * the controller's authorizedForPath(), exactly as that file does.
 */
class RegistrationFieldFileDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
    }

    private function authorizeFor(string $path): bool
    {
        $controller = new PrivateFileDownloadController;
        $method = new \ReflectionMethod($controller, 'authorizedForPath');
        $method->setAccessible(true);

        return (bool) $method->invoke($controller, Request::create('/files/private/'.$path), $path);
    }

    private function seedFileAnswer(): array
    {
        $type = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
            'default_renewal_charge' => 0,
        ]);

        $field = RegistrationField::create([
            'code' => 'applicant_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Applicant Photo',
            'options' => ['accept' => ['image/jpeg'], 'max_kb' => 5120, 'multiple' => false],
            'order_index' => 1,
            'is_active' => true,
        ]);
        $field->update(['for_membership_type_ids' => [$type->id]]);

        $owner = User::factory()->create(['is_member' => false]);

        $path = 'uploads/registration_field/'.Str::uuid().'.jpg';
        Storage::disk('private')->put($path, 'fake-bytes');

        $file = File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'scope' => 'private',
            'collection' => 'registration_field',
            // Self-service uploads now carry the uploading user (C1 IDOR fix);
            // mirror production so the ownership check at submit passes.
            'owner_user_id' => $owner->id,
        ]);

        // Persist via the real shared path so the field-value row + ownership
        // walk match production exactly.
        app(RegistrationService::class)->completeProfile(
            user: $owner,
            membershipTypeId: $type->id,
            fieldValues: ['applicant_photo' => $file->id],
            documentData: [],
            acceptTerms: true,
            phone: '98000000'.random_int(10, 99),
        );

        return [$type, $field, $file, $owner, $path];
    }

    public function test_owning_member_can_download_their_registration_file(): void
    {
        [, , , $owner, $path] = $this->seedFileAnswer();

        Auth::guard('web')->setUser($owner);

        $this->assertTrue($this->authorizeFor($path));
    }

    public function test_reviewing_admin_can_download_an_applicant_registration_file(): void
    {
        [, , , , $path] = $this->seedFileAnswer();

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

    public function test_stranger_cannot_download_someone_elses_registration_file(): void
    {
        [, , , , $path] = $this->seedFileAnswer();

        $stranger = User::factory()->create();
        Auth::guard('web')->setUser($stranger);

        $this->assertFalse($this->authorizeFor($path));
    }

    public function test_anonymous_cannot_download_registration_file(): void
    {
        [, , , , $path] = $this->seedFileAnswer();

        $this->assertFalse($this->authorizeFor($path));
    }
}
