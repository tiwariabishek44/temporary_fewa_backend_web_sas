<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\PublicRemovalRequestController;
use App\Livewire\Admin\Settings\ConfigurationSettings;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Models\RemovalRequest;
use App\Support\Settings\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemovalToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_page_aborts_404_when_account_toggle_off(): void
    {
        AppSetting::updateValue('removal.account_enabled', ['value_bool' => false]);
        Settings::flushCache();

        $this->expectException(NotFoundHttpException::class);

        (new PublicRemovalRequestController)->show(RemovalRequest::TYPE_ACCOUNT);
    }

    public function test_data_page_aborts_404_when_master_toggle_off(): void
    {
        AppSetting::updateValue('removal.requests_enabled', ['value_bool' => false]);
        Settings::flushCache();

        $this->expectException(NotFoundHttpException::class);

        (new PublicRemovalRequestController)->show(RemovalRequest::TYPE_DATA);
    }

    public function test_account_page_shows_when_toggles_on(): void
    {
        // Defaults are true; show() should not abort.
        $view = (new PublicRemovalRequestController)->show(RemovalRequest::TYPE_ACCOUNT);
        $this->assertSame('public.account-deletion', $view->name());
    }

    public function test_configuration_settings_persists_removal_toggles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(
            collect(['settings.manage'])
                ->map(fn ($name) => Permission::where('name', $name)->value('id'))
                ->filter()
        );

        Livewire::actingAs($admin, 'admin')
            ->test(ConfigurationSettings::class)
            ->set('removalAccountEnabled', false)
            ->set('removalNotifyEmail', 'alerts@example.com')
            ->call('save')
            ->assertHasNoErrors();

        Settings::flushCache();

        $this->assertFalse((bool) Settings::get('removal.account_enabled', true));
        $this->assertSame('alerts@example.com', Settings::get('removal.notify_email'));
    }

    public function test_configuration_settings_rejects_invalid_notify_email(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(
            collect(['settings.manage'])
                ->map(fn ($name) => Permission::where('name', $name)->value('id'))
                ->filter()
        );

        Livewire::actingAs($admin, 'admin')
            ->test(ConfigurationSettings::class)
            ->set('removalNotifyEmail', 'not-an-email')
            ->call('save')
            ->assertHasErrors('removalNotifyEmail');
    }
}
