<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\DateCalendarSettings;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Settings\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class DateCalendarSettingsTest extends TestCase
{
    use RefreshTwoDatabases;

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

    public function test_mounts_with_current_settings_values(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(DateCalendarSettings::class)
            ->assertSet('defaultCalendar', DateFieldCalendarConfig::fromSettings()->defaultCalendar)
            ->assertSet('bothRenderMode', DateFieldCalendarConfig::fromSettings()->bothRenderMode);
    }

    public function test_admin_can_save_valid_values_and_they_persist(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(DateCalendarSettings::class)
            ->set('defaultCalendar', 'bs')
            ->set('bothRenderMode', 'side_by_side')
            ->call('save')
            ->assertHasNoErrors();

        Settings::flushCache();

        $config = DateFieldCalendarConfig::fromSettings();
        $this->assertSame('bs', $config->defaultCalendar);
        $this->assertSame('side_by_side', $config->bothRenderMode);
    }

    public function test_invalid_default_calendar_is_rejected(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(DateCalendarSettings::class)
            ->set('defaultCalendar', 'invalid_system')
            ->set('bothRenderMode', 'toggle')
            ->call('save')
            ->assertHasErrors(['defaultCalendar']);
    }

    public function test_invalid_both_render_mode_is_rejected(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(DateCalendarSettings::class)
            ->set('defaultCalendar', 'ad')
            ->set('bothRenderMode', 'invalid_mode')
            ->call('save')
            ->assertHasErrors(['bothRenderMode']);
    }

    public function test_admin_without_permission_cannot_save(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(DateCalendarSettings::class)
            ->assertForbidden();
    }

    public function test_admin_without_permission_cannot_mount(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(DateCalendarSettings::class)
            ->assertForbidden();
    }
}
