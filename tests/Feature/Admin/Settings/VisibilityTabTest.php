<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\Visibility;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Settings\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class VisibilityTabTest extends TestCase
{
    use RefreshTwoDatabases;

    private function setScope(string $key, string $value): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value_string' => $value, 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    private function adminWith(array $permissions): AdminUser
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        foreach ($permissions as $name) {
            $permissionId = Permission::where('name', $name)->value('id');
            $admin->permissions()->attach($permissionId);
        }

        return $admin;
    }

    public function test_renders_and_loads_current_values(): void
    {
        $this->setScope('recall.audience_scope', 'members_only');
        $this->setScope('business_directory.audience_scope', 'registered');

        $admin = $this->adminWith(['setting.visibility.edit']);

        Livewire::actingAs($admin, 'admin')
            ->test(Visibility::class)
            ->assertSet('recallScope', 'members_only')
            ->assertSet('businessDirectoryScope', 'registered');
    }

    public function test_save_persists_both_values(): void
    {
        $admin = $this->adminWith(['setting.visibility.edit']);

        Livewire::actingAs($admin, 'admin')
            ->test(Visibility::class)
            ->set('recallScope', 'members_only')
            ->set('businessDirectoryScope', 'members_only')
            ->call('save')
            ->assertHasNoErrors();

        Settings::flushCache();
        $this->assertSame('members_only', Settings::get('recall.audience_scope'));
        $this->assertSame('members_only', Settings::get('business_directory.audience_scope'));
    }

    public function test_admin_without_permission_cannot_save(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(Visibility::class)
            ->set('recallScope', 'members_only')
            ->call('save')
            ->assertForbidden();
    }
}
