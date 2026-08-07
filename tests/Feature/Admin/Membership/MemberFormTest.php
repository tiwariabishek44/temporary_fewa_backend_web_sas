<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberForm;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Permission;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_resolves_to_member_form_component(): void
    {
        $member = Member::factory()->create();

        $route = app('router')->getRoutes()->match(Request::create('/admin/members/'.$member->id, 'GET'));

        $this->assertSame('admin.members.show', $route->getName());
        $action = $route->getAction()['uses'] ?? null;
        $this->assertNotNull($action);
        $this->assertTrue(str_starts_with($action, MemberForm::class));
    }

    public function test_member_profile_updates_and_term_status_changes(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $primaryType = MembershipType::factory()->create(['code_numeric' => '11', 'name_en' => 'Regular', 'is_lifetime' => false]);
        $secondaryType = MembershipType::factory()->create(['code_numeric' => '22', 'name_en' => 'Lifetime', 'is_lifetime' => true]);

        $member = Member::factory()->create([
            'membership_type_id' => $primaryType->id,
            'member_code' => null,
            'is_lifetime' => false,
        ]);

        $membership = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $primaryType->id,
            'status' => 'active',
            'term_start' => now()->subMonths(2),
            'term_end' => now()->addMonths(10),
            'is_lifetime' => false,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $primaryType->id,
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->set('membershipTypeId', $secondaryType->id)
            ->set('memberCode', '220012345')
            ->set('isActive', false)
            ->set('termStatus', 'suspended')
            ->call('save')
            ->assertDispatched('notify', fn (string $event, array $payload) => ($payload['type'] ?? null) === 'success')
            ->assertRedirect(route('admin.membership.index', ['tab' => 'members']));

        $member->refresh();
        $this->assertSame($secondaryType->id, $member->membership_type_id);
        $this->assertSame('220012345', $member->member_code);
        $this->assertFalse($member->is_active);
        $this->assertTrue($member->is_lifetime);
        $this->assertSame('suspended', $membership->fresh()->status);
        $this->assertTrue($membership->fresh()->is_lifetime);
        $this->assertNull($membership->fresh()->term_end);
    }

    public function test_member_code_auto_generates_when_term_activated(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
        ]);

        $member = Member::factory()->create([
            'membership_type_id' => $membershipType->id,
            'member_code' => null,
        ]);

        $membership = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'pending',
            'term_start' => now()->subMonth(),
            'term_end' => now()->addYear(),
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->set('termStatus', 'active')
            ->call('save')
            ->assertDispatched('notify', fn (string $event, array $payload) => ($payload['type'] ?? null) === 'success');

        $member->refresh();
        $this->assertSame('active', $membership->fresh()->status);
        $this->assertNotNull($member->member_code);
        $this->assertSame('110000001', $member->member_code);
    }

    public function test_save_profile_photo_uploads_and_persists_on_member(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $member = Member::factory()->create();

        $photo = UploadedFile::fake()->image('avatar.jpg', 400, 400);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->set('profilePhotoUpload', $photo)
            ->call('saveProfilePhoto')
            ->assertHasNoErrors()
            ->assertDispatched('notify', fn (string $event, array $payload) => ($payload['type'] ?? null) === 'success');

        $member->refresh();
        $this->assertNotNull($member->profile_photo_file_id);
        $this->assertNull($member->profile_photo_path);

        $file = File::find($member->profile_photo_file_id);
        $this->assertNotNull($file);
        $this->assertSame('profile_photo', $file->collection);
        $this->assertSame('private', $file->disk);
        $this->assertSame($member->user_id, $file->owner_user_id);
    }

    public function test_save_profile_photo_rejects_non_square_image(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $member = Member::factory()->create();

        $photo = UploadedFile::fake()->image('wide.jpg', 800, 200);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->set('profilePhotoUpload', $photo)
            ->call('saveProfilePhoto')
            ->assertHasErrors(['profilePhotoUpload']);

        $this->assertNull($member->fresh()->profile_photo_file_id);
    }

    public function test_delete_profile_photo_clears_file_and_leaves_path_null_for_initials_fallback(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $file = File::factory()->create([
            'disk' => 'private',
            'collection' => 'profile_photo',
        ]);

        $member = Member::factory()->create([
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('deleteProfilePhoto')
            ->assertDispatched('notify', fn (string $event, array $payload) => ($payload['type'] ?? null) === 'success');

        $member->refresh();
        $this->assertNull($member->profile_photo_file_id);
        // A3: never bake the placeholder path — null lets profilePhotoUrl()
        // return null so client-side UI (incl. the id-card render) falls back
        // to initials/blank instead of the stock placeholder photo.
        $this->assertNull($member->profile_photo_path);
        $this->assertNull($member->profilePhotoUrl());
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'membership',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
