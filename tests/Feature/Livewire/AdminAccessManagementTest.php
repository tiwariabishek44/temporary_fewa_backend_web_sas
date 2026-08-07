<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Admin\Access\RoleCreate;
use App\Livewire\Admin\Access\UserCreate;
use App\Livewire\Admin\Access\UserEdit;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAccessManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_requires_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.access.users.index'))
            ->assertForbidden();
    }

    public function test_superadmin_can_create_admin_user(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $superadmin->roles()->attach($role);

        Livewire::actingAs($superadmin, 'admin')
            ->test(UserCreate::class)
            ->set('name', 'Content Lead')
            ->set('username', 'contentlead')
            ->set('email', 'content@example.com')
            ->set('password', 'secret123')
            ->set('password_confirmation', 'secret123')
            ->set('is_active', true)
            ->set('selectedRole', $role->id)
            ->call('save')
            // UserCreate now returns to the users LIST. It emits BOTH a toast and
            // a `status` flash: the toast is destroyed by the `navigate: true`
            // body swap, so the flash rendered by user-table is what the admin
            // actually sees. Both are pinned to the exact message — an untyped
            // assertDispatched('notify') would still pass on toastError().
            ->assertDispatched('notify', type: 'success', message: __('access.users.created'))
            ->assertRedirect(route('admin.access.users.index'));

        $this->assertSame(__('access.users.created'), session('status'));

        $this->assertDatabaseHas('admin_users', [
            'username' => 'contentlead',
            'email' => 'content@example.com',
        ]);
    }

    public function test_cannot_remove_last_superadmin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $superadmin->roles()->attach($role);

        $otherRole = Role::query()->where('name', 'membership_officer')->firstOrFail();

        Livewire::actingAs($superadmin, 'admin')
            ->test(UserEdit::class, ['adminUser' => $superadmin])
            ->set('name', $superadmin->name)
            ->set('username', $superadmin->username)
            ->set('email', $superadmin->email)
            ->set('is_active', true)
            ->set('selectedRole', $otherRole->id)
            ->call('save');

        $this->assertTrue($superadmin->fresh()->roles->contains('name', 'superadmin'));
    }

    public function test_superadmin_can_update_user_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $superadmin->roles()->attach($role);

        $target = AdminUser::factory()->create([
            'name' => 'Finance Manager',
            'username' => 'finance',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(UserEdit::class, ['adminUser' => $target])
            ->set('selectedRole', $role->id)
            ->set('is_active', true)
            ->set('name', 'Finance Manager')
            ->set('username', 'finance')
            ->set('email', $target->email)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($target->fresh()->roles->contains('name', 'superadmin'));
    }

    public function test_superadmin_can_manage_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $superadmin->roles()->attach($role);

        $this->actingAs($superadmin, 'admin')
            ->get(route('admin.access.roles.index'))
            ->assertOk();

        $permissionId = Permission::query()->first()->id;

        Livewire::actingAs($superadmin, 'admin')
            ->test(RoleCreate::class)
            ->set('name', 'content_manager')
            ->set('display_name', 'Content Manager')
            ->set('selectedPermissions', [$permissionId])
            ->call('save')
            ->assertRedirect();

        $this->assertDatabaseHas('roles', ['name' => 'content_manager']);
    }

    public function test_permissions_page_requires_manage_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.access.permissions.index'))
            ->assertForbidden();
    }

    public function test_superadmin_can_view_permissions_page(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superadmin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $superadmin->roles()->attach($role);

        $this->actingAs($superadmin, 'admin')
            ->get(route('admin.access.permissions.index'))
            ->assertOk()
            ->assertSee('membership.requests.review');
    }
}
