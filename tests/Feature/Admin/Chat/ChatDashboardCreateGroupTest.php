<?php

namespace Tests\Feature\Admin\Chat;

use App\Livewire\Admin\Chat\ChatDashboard;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Chat;
use App\Models\ChatParticipant;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\User;
use App\Support\Settings\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Admin "Create group" flow on the chat dashboard. An admin with chats.manage
 * opens a modal, picks individual members (filterable by status + membership
 * type + location), and creates an admin-owned group via ChatService. The admin
 * becomes ROLE_OWNER; there is no max-member cap (product decision).
 */
class ChatDashboardCreateGroupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(array $permissions = ['chats.manage']): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(
            collect($permissions)
                ->map(fn ($name) => Permission::where('name', $name)->value('id'))
                ->filter()
        );

        return $admin;
    }

    private function member(array $userAttrs = [], array $memberAttrs = []): Member
    {
        $user = User::factory()->create($userAttrs);

        return Member::factory()->create(array_merge(['user_id' => $user->id], $memberAttrs));
    }

    private function disableGroups(): void
    {
        AppSetting::updateValue('chats.groups', ['value_bool' => false]);
        Settings::flushCache();
    }

    public function test_admin_can_open_modal_and_create_group_with_selected_members(): void
    {
        $admin = $this->admin();
        $m1 = $this->member(['name' => 'Alice Member']);
        $m2 = $this->member(['name' => 'Bob Member']);

        Livewire::actingAs($admin, 'admin')
            ->test(ChatDashboard::class)
            ->assertSet('showCreateModal', false)
            ->call('openCreateModal')
            ->assertSet('showCreateModal', true)
            ->set('groupName', 'Board Committee')
            ->set('groupDescription', 'Internal group')
            ->call('toggleParticipant', $m1->user_id)
            ->call('toggleParticipant', $m2->user_id)
            ->assertSet('selectedParticipantIds', [$m1->user_id, $m2->user_id])
            ->call('createGroup')
            ->assertHasNoErrors()
            ->assertRedirect();

        $chat = Chat::where('type', Chat::TYPE_GROUP)->firstOrFail();
        $this->assertSame('Board Committee', $chat->name);
        $this->assertSame('Internal group', $chat->description);

        // Admin is the owner.
        $this->assertDatabaseHas('chat_participants', [
            'chat_id' => $chat->id,
            'participant_type' => 'admin',
            'admin_user_id' => $admin->id,
            'role' => ChatParticipant::ROLE_OWNER,
        ]);

        // Both selected members joined as user participants.
        foreach ([$m1, $m2] as $member) {
            $this->assertDatabaseHas('chat_participants', [
                'chat_id' => $chat->id,
                'participant_type' => 'user',
                'user_id' => $member->user_id,
                'role' => ChatParticipant::ROLE_MEMBER,
            ]);
        }
    }

    public function test_validation_requires_name(): void
    {
        $admin = $this->admin();
        $m1 = $this->member();

        Livewire::actingAs($admin, 'admin')
            ->test(ChatDashboard::class)
            ->call('openCreateModal')
            ->set('groupName', '')
            ->call('toggleParticipant', $m1->user_id)
            ->call('createGroup')
            ->assertHasErrors(['groupName' => 'required']);

        $this->assertDatabaseCount('chats', 0);
    }

    public function test_validation_requires_at_least_one_participant(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin, 'admin')
            ->test(ChatDashboard::class)
            ->call('openCreateModal')
            ->set('groupName', 'No Members Group')
            ->call('createGroup')
            ->assertHasErrors(['selectedParticipantIds']);

        $this->assertDatabaseCount('chats', 0);
    }

    public function test_create_button_hidden_and_action_blocked_when_groups_disabled(): void
    {
        $this->disableGroups();
        $admin = $this->admin();
        $m1 = $this->member();

        $component = Livewire::actingAs($admin, 'admin')
            ->test(ChatDashboard::class)
            ->assertSet('groupsEnabled', false)
            ->assertDontSee(__('chat.create_group.button'));

        // Even if the action is invoked directly, no group is created.
        $component
            ->set('groupName', 'Sneaky Group')
            ->set('selectedParticipantIds', [$m1->user_id])
            ->call('createGroup');

        $this->assertDatabaseCount('chats', 0);
    }

    public function test_manage_permission_required_to_create_group(): void
    {
        $admin = $this->admin([]); // no permissions
        $m1 = $this->member();

        Livewire::actingAs($admin, 'admin')
            ->test(ChatDashboard::class)
            ->set('groupName', 'Group')
            ->set('selectedParticipantIds', [$m1->user_id])
            ->call('createGroup')
            ->assertForbidden();

        $this->assertDatabaseCount('chats', 0);
    }

    public function test_member_picker_filters_by_status(): void
    {
        $admin = $this->admin();
        $this->member(['name' => 'Active Alice'], ['is_active' => true]);
        $this->member(['name' => 'Inactive Ivan'], ['is_active' => false]);

        Livewire::actingAs($admin, 'admin')
            ->test(ChatDashboard::class)
            ->call('openCreateModal')
            ->assertSee('Active Alice')
            ->assertSee('Inactive Ivan')
            ->set('filterStatus', 'active')
            ->assertSee('Active Alice')
            ->assertDontSee('Inactive Ivan')
            ->set('filterStatus', 'inactive')
            ->assertSee('Inactive Ivan')
            ->assertDontSee('Active Alice');
    }

    public function test_member_picker_filters_by_membership_type(): void
    {
        $admin = $this->admin();
        $typeA = MembershipType::factory()->create();
        $typeB = MembershipType::factory()->create();
        $this->member(['name' => 'Type A Person'], ['membership_type_id' => $typeA->id]);
        $this->member(['name' => 'Type B Person'], ['membership_type_id' => $typeB->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(ChatDashboard::class)
            ->call('openCreateModal')
            ->assertSee('Type A Person')
            ->assertSee('Type B Person')
            ->set('filterMembershipType', (string) $typeA->id)
            ->assertSee('Type A Person')
            ->assertDontSee('Type B Person');
    }
}
