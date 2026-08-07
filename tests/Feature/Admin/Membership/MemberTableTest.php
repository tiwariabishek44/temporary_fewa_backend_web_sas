<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberTable;
use App\Models\AdminUser;
use App\Models\DocumentType;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_resolves_to_member_table_component(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/admin/members', 'GET'));

        $this->assertSame('admin.members.index', $route->getName());
        $action = $route->getAction()['uses'] ?? null;
        $this->assertNotNull($action);
        $this->assertTrue(str_starts_with($action, MemberTable::class));
    }

    public function test_members_list_renders_basic_fields(): void
    {
        $admin = $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
        ]);

        $user = User::factory()->create(['name' => 'Everest Spirits']);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'member_code' => '110012345',
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subMonths(6),
            'term_end' => now()->addMonths(6),
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $membershipType->id,
            'phone' => '+977-1-5555555',
            'email' => 'store@example.com',
        ]);

        Livewire::test(MemberTable::class)
            ->assertSee('Everest Spirits')
            ->assertSee('110012345');
    }

    public function test_missing_document_filter_returns_only_gaps(): void
    {
        $admin = $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $membershipType = MembershipType::factory()->create(['code_numeric' => '11']);
        $documentType = DocumentType::factory()->create([
            'code' => 'gst',
            'name_en' => 'Business Certificate',
            'name_ne' => 'व्यवसाय प्रमाण पत्र',
        ]);

        $documentType->update(['for_membership_type_ids' => [$membershipType->id]]);

        $userWithDocs = User::factory()->create(['name' => 'With Docs']);
        $memberWithDocs = Member::factory()->create([
            'user_id' => $userWithDocs->id,
            'membership_type_id' => $membershipType->id,
            'member_code' => '110012346',
        ]);

        $requestWithDocs = MembershipRequest::factory()->create([
            'user_id' => $memberWithDocs->user_id,
            'membership_type_id' => $membershipType->id,
        ]);

        MembershipRequestDocument::query()->create([
            'membership_request_id' => $requestWithDocs->id,
            'document_type_id' => $documentType->id,
            'filepath' => 'docs/cert.pdf',
            'status' => 'approved',
        ]);

        $userMissingDocs = User::factory()->create(['name' => 'Missing Docs']);
        $memberMissingDocs = Member::factory()->create([
            'user_id' => $userMissingDocs->id,
            'membership_type_id' => $membershipType->id,
            'member_code' => '110012347',
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $memberMissingDocs->user_id,
            'membership_type_id' => $membershipType->id,
        ]);

        Livewire::test(MemberTable::class)
            ->set('missingDocs', true)
            ->assertSee('Missing Docs')
            ->assertDontSee('With Docs');
    }

    public function test_export_returns_streamed_response(): void
    {
        $admin = $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $membershipType = MembershipType::factory()->create(['code_numeric' => '11']);
        Member::factory()->create(['membership_type_id' => $membershipType->id]);

        Livewire::test(MemberTable::class)
            ->call('export')
            ->assertFileDownloaded();
    }

    public function test_board_members_are_visible(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $boardType = MembershipType::factory()->create(['code_numeric' => '33', 'name_en' => 'Board']);
        $boardUser = User::factory()->create(['name' => 'Board Member Example']);

        Member::factory()->create([
            'user_id' => $boardUser->id,
            'membership_type_id' => $boardType->id,
            'member_code' => null,
        ]);

        Livewire::test(MemberTable::class)
            ->assertSee('Board Member Example')
            ->assertSee('Board');
    }

    public function test_cursor_navigation_and_filters_work(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $type = MembershipType::factory()->create(['code_numeric' => '11']);

        Member::factory()->count(12)->create([
            'membership_type_id' => $type->id,
        ]);

        $component = Livewire::test(MemberTable::class)
            ->set('membershipType', $type->id)
            ->set('status', 'pending');

        $nextCursor = $component->viewData('nextCursor');

        $this->assertNotNull($nextCursor);

        $component->call('goToCursor', $nextCursor)
            ->assertSet('cursor', $nextCursor);
    }

    public function test_account_status_filter_renders_inactive_members(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $type = MembershipType::factory()->create(['code_numeric' => '11']);

        $activeMember = Member::factory()->create([
            'membership_type_id' => $type->id,
            'is_active' => true,
            'member_code' => '110010001',
        ]);

        $inactiveMember = Member::factory()->create([
            'membership_type_id' => $type->id,
            'is_active' => false,
            'member_code' => '110010002',
        ]);

        Livewire::test(MemberTable::class)
            ->set('accountStatus', 'inactive')
            ->assertSee($inactiveMember->user?->name)
            ->assertDontSee($activeMember->user?->name);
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
