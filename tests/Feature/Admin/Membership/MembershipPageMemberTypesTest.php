<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MembershipPage;
use App\Livewire\Admin\Membership\MemberTable;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Route as RouteFacade;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the Member Types dropdown wired into the tenant-admin Membership page,
 * the entry create/edit hosting routes, and the retirement of the old
 * Board/Founding tabs from that page.
 */
class MembershipPageMemberTypesTest extends TestCase
{
    use RefreshDatabase;

    private function curatedType(string $slug = 'leadership'): MemberType
    {
        return MemberType::create([
            'slug' => $slug,
            'name_en' => ucfirst($slug),
            'mode' => MemberType::MODE_CURATED,
            'is_active' => true,
            'order_index' => 10,
            'field_schema' => [
                [
                    'slug' => 'name_en',
                    'label_en' => 'Name',
                    'label_ne' => '',
                    'type' => 'text',
                    'required' => true,
                    'public_visible' => true,
                    'order' => 0,
                    'options' => null,
                ],
            ],
        ]);
    }

    private function registrationType(MembershipType $membershipType, string $slug = 'regular'): MemberType
    {
        return MemberType::create([
            'slug' => $slug,
            'name_en' => ucfirst($slug).' Members',
            'mode' => MemberType::MODE_REGISTRATION,
            'membership_type_id' => $membershipType->id,
            'is_active' => true,
            'order_index' => 20,
            'field_schema' => [],
        ]);
    }

    // ------------------------------------------------------------------
    // Dropdown + retired tabs
    // ------------------------------------------------------------------

    public function test_dropdown_lists_active_member_types(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $curated = $this->curatedType('leadership');
        $membershipType = MembershipType::factory()->create(['code_numeric' => '11', 'name_en' => 'Regular']);
        $registration = $this->registrationType($membershipType, 'regular');

        // An inactive type must NOT appear in the dropdown.
        $inactive = MemberType::create([
            'slug' => 'archived',
            'name_en' => 'Archived Type',
            'mode' => MemberType::MODE_CURATED,
            'is_active' => false,
            'order_index' => 30,
            'field_schema' => [],
        ]);

        Livewire::test(MembershipPage::class)
            ->assertSee($curated->name_en)
            ->assertSee($registration->name_en)
            ->assertDontSee('Archived Type');
    }

    public function test_board_and_founding_are_not_membership_page_tabs(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $page = Livewire::test(MembershipPage::class);

        // switchTab to a retired tab must be rejected (stays on default).
        $page->call('switchTab', 'board')->assertSet('tab', 'members');
        $page->call('switchTab', 'founding')->assertSet('tab', 'members');

        // The core tabs still switch.
        $page->call('switchTab', 'requests')->assertSet('tab', 'requests');
    }

    public function test_core_tabs_still_work(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        Livewire::test(MembershipPage::class)
            ->call('switchTab', 'members')->assertSet('tab', 'members')
            ->call('switchTab', 'requests')->assertSet('tab', 'requests')
            ->call('switchTab', 'types')->assertSet('tab', 'types')
            ->call('switchTab', 'registered')->assertSet('tab', 'registered');
    }

    // ------------------------------------------------------------------
    // Selecting a member type
    // ------------------------------------------------------------------

    public function test_selecting_curated_type_renders_its_entry_table(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage', 'member_types.manage_entries']);

        $curated = $this->curatedType('leadership');

        MemberTypeEntry::create([
            'member_type_id' => $curated->id,
            'values' => ['name_en' => 'Curated Person Alpha'],
            'order_index' => 10,
            'publish_status' => 'draft',
            'is_active' => true,
        ]);

        Livewire::test(MembershipPage::class)
            ->call('selectMemberType', $curated->id)
            ->assertSet('selectedMemberTypeId', $curated->id)
            ->assertSeeLivewire('admin.member-types.entry-table')
            ->assertSee('Curated Person Alpha');
    }

    public function test_selecting_registration_type_renders_member_list_filtered_by_membership_type(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $regularType = MembershipType::factory()->create(['code_numeric' => '11', 'name_en' => 'Regular']);
        $otherType = MembershipType::factory()->create(['code_numeric' => '22', 'name_en' => 'Associate']);

        $registration = $this->registrationType($regularType, 'regular');

        $inUser = User::factory()->create(['name' => 'Member In Regular']);
        Member::factory()->create([
            'user_id' => $inUser->id,
            'membership_type_id' => $regularType->id,
            'member_code' => '110010001',
        ]);

        $outUser = User::factory()->create(['name' => 'Member In Associate']);
        Member::factory()->create([
            'user_id' => $outUser->id,
            'membership_type_id' => $otherType->id,
            'member_code' => '220010002',
        ]);

        Livewire::test(MembershipPage::class)
            ->call('selectMemberType', $registration->id)
            ->assertSet('selectedMemberTypeId', $registration->id)
            ->assertSeeLivewire('admin.membership.member-table');

        // The hosted MemberTable is filtered to the registration type's
        // membership_type_id.
        Livewire::test(MemberTable::class, ['membershipType' => $regularType->id])
            ->assertSee('Member In Regular')
            ->assertDontSee('Member In Associate');
    }

    public function test_clearing_selection_returns_to_core_tabs(): void
    {
        $this->actingAsAdminWithPermissions(['membership.members.manage', 'member_types.manage_entries']);

        $curated = $this->curatedType('leadership');

        Livewire::test(MembershipPage::class)
            ->call('selectMemberType', $curated->id)
            ->assertSet('selectedMemberTypeId', $curated->id)
            ->call('clearMemberType')
            ->assertSet('selectedMemberTypeId', null)
            ->assertSet('tab', 'members');
    }

    // ------------------------------------------------------------------
    // Entry create/edit routes
    //
    // Tenant-web routes 404 in isolated HTTP feature tests because they sit
    // behind InitializeTenancyByDomainOrSubdomain and require live tenant
    // context (see project memory: "Tenant-API feature tests 404 locally").
    // We therefore assert registration + permission gating at the route
    // definition level, and verify the hosting views mount EntryForm by
    // rendering them directly.
    // ------------------------------------------------------------------

    public function test_entry_create_route_is_registered_and_permission_gated(): void
    {
        $route = RouteFacade::getRoutes()->getByName('admin.member-types.entries.create');

        $this->assertNotNull($route, 'admin.member-types.entries.create route is not registered');
        $this->assertSame('admin/member-types/{memberType}/entries/create', $route->uri());
        $this->assertContains(
            'admin.permission:member_types.manage_entries',
            $route->gatherMiddleware(),
            'create route must be gated by member_types.manage_entries'
        );
    }

    public function test_entry_edit_route_is_registered_and_permission_gated(): void
    {
        $route = RouteFacade::getRoutes()->getByName('admin.member-types.entries.edit');

        $this->assertNotNull($route, 'admin.member-types.entries.edit route is not registered');
        $this->assertSame('admin/member-types/{memberType}/entries/{entry}/edit', $route->uri());
        $this->assertContains(
            'admin.permission:member_types.manage_entries',
            $route->gatherMiddleware(),
            'edit route must be gated by member_types.manage_entries'
        );
    }

    public function test_create_hosting_view_renders_entry_form(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $type = $this->curatedType('leadership');

        $html = view('admin.member-types.entries.create', ['memberType' => $type])->render();

        $this->assertStringContainsString('wire:', $html);
        $this->assertStringContainsString('member-types', $html);
    }

    public function test_edit_hosting_view_renders_entry_form(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $type = $this->curatedType('leadership');
        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['name_en' => 'Editable Person'],
            'order_index' => 10,
            'publish_status' => 'draft',
            'is_active' => true,
        ]);

        $html = view('admin.member-types.entries.edit', ['memberType' => $type, 'entry' => $entry])->render();

        $this->assertStringContainsString('wire:', $html);
        $this->assertStringContainsString('member-types', $html);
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
