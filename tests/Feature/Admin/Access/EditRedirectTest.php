<?php

namespace Tests\Feature\Admin\Access;

use App\Livewire\Admin\Access\RoleEdit;
use App\Livewire\Admin\Access\UserEdit;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The role and user EDIT forms must return to their respective lists after a
 * successful save (they previously flashed + re-hydrated, stranding the admin).
 * Mirrors the redirect behaviour of their Create siblings.
 */
class EditRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_edit_save_redirects_to_roles_index(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = AdminUser::factory()->create(['is_active' => true]);
        $superadmin->roles()->attach(Role::query()->where('name', 'superadmin')->firstOrFail());

        $role = Role::query()->create(['name' => 'content_editor', 'display_name' => 'Content Editor']);
        $permissionId = Permission::query()->value('id');

        Livewire::actingAs($superadmin, 'admin')
            ->test(RoleEdit::class, ['role' => $role])
            ->set('display_name', 'Lead Content Editor')
            ->set('selectedPermissions', [$permissionId])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.access.roles.index'));

        $this->assertSame('Lead Content Editor', $role->fresh()->display_name);
    }

    public function test_user_edit_save_redirects_to_users_index(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = AdminUser::factory()->create(['is_active' => true]);
        $superadmin->roles()->attach(Role::query()->where('name', 'superadmin')->firstOrFail());

        $target = AdminUser::factory()->create([
            'name' => 'Finance Manager',
            'username' => 'finance',
            'is_active' => true,
        ]);

        $role = Role::query()->where('name', 'membership_officer')->firstOrFail();

        Livewire::actingAs($superadmin, 'admin')
            ->test(UserEdit::class, ['adminUser' => $target])
            ->set('name', 'Finance Manager')
            ->set('username', 'finance')
            ->set('email', $target->email)
            ->set('is_active', true)
            ->set('selectedRole', $role->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.access.users.index'));

        $this->assertTrue($target->fresh()->roles->contains('id', $role->id));
    }
}
