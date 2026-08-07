<?php

namespace Tests\Feature\Membership;

use App\Livewire\Admin\Membership\RequestDetail;
use App\Livewire\User\Membership\SubmissionSummary;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\RegistrationField;
use App\Models\Role;
use App\Models\User;
use App\Services\Membership\RegistrationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS1 — the two DISPLAY surfaces for a `file` registration-field answer render a
 * preview/download link (via RegistrationFieldRenderer::fileLinks) rather than a
 * bare files.id:
 *   1. Admin RequestDetail (reviewer viewing a membership request).
 *   2. You-page SubmissionSummary (member viewing their own application).
 *
 * Both are exercised with Livewire::test() (the established pattern for these
 * components — see AdminMembershipRequestDetailTest + MembershipSubmissionSummaryTest).
 * We assert the response HTML carries the file's original_name AND a signed
 * `/files/private/` link, NOT the bare numeric files.id on its own.
 */
class RegistrationFileFieldDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /**
     * Seed a membership type + a `file` registration field + a files row
     * (collection registration_field) + a membership request whose field-value
     * row stores that files.id. Persisted via the real RegistrationService so the
     * request + field-value rows match production exactly.
     *
     * @return array{0: MembershipType, 1: RegistrationField, 2: File, 3: User, 4: MembershipRequest}
     */
    private function seedFileAnswer(): array
    {
        $type = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
            'name_ne' => 'नियमित',
            'is_active' => true,
            'default_renewal_charge' => 0,
        ]);

        $field = RegistrationField::create([
            'code' => 'applicant_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Applicant Photo',
            'label_ne' => 'आवेदकको फोटो',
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
            'original_name' => 'applicant-photo.jpg',
            'mime_type' => 'image/jpeg',
            'scope' => 'private',
            'collection' => 'registration_field',
            // Self-service uploads carry the uploading user (C1 IDOR fix);
            // mirror production so the submit ownership check passes.
            'owner_user_id' => $owner->id,
        ]);

        $request = app(RegistrationService::class)->completeProfile(
            user: $owner,
            membershipTypeId: $type->id,
            fieldValues: ['applicant_photo' => $file->id],
            documentData: [],
            acceptTerms: true,
            phone: '98000000'.random_int(10, 99),
        );

        return [$type, $field, $file, $owner, $request];
    }

    public function test_admin_request_detail_renders_file_answer_as_preview_download_link(): void
    {
        [, , $file, , $request] = $this->seedFileAnswer();

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.requests.review'],
            ['display_name' => 'Review membership requests', 'group' => 'membership'],
        );
        $admin->permissions()->attach($permission);

        $rendered = Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request->fresh()])
            ->assertOk()
            // The original filename is surfaced (not a bare id).
            ->assertSee($file->original_name);

        $html = $rendered->html();

        // A signed private-file link must be present (preview/download routes).
        $this->assertStringContainsString('/files/private/', $html);
        // The stored path is signed into the URL.
        $this->assertStringContainsString($file->path, $html);
    }

    public function test_submission_summary_renders_file_answer_as_link_for_the_owning_member(): void
    {
        [, , $file, $owner] = $this->seedFileAnswer();

        $this->actingAs($owner);

        $rendered = Livewire::test(SubmissionSummary::class)
            ->assertOk()
            ->assertSee($file->original_name);

        $html = $rendered->html();

        $this->assertStringContainsString('/files/private/', $html);
        $this->assertStringContainsString($file->path, $html);
    }
}
