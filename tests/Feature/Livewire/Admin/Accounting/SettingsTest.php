<?php

namespace Tests\Feature\Livewire\Admin\Accounting;

use App\Livewire\Admin\Accounting\Settings as AccountingSettings;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Settings\Settings as SettingsFacade;
use Database\Seeders\AccountingPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithManage(): AdminUser
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $id = Permission::where('name', 'accounting.manage_categories')->value('id');
        $admin->permissions()->attach([$id]);

        return $admin;
    }

    public function test_renders_and_seeds_defaults(): void
    {
        $admin = $this->adminWithManage();

        Livewire::actingAs($admin, 'admin')
            ->test(AccountingSettings::class)
            ->assertOk()
            ->assertSet('fiscal_year_start_month', 7)
            ->assertSet('include_membership_income', true)
            ->assertSet('dashboard_chart_months', 12);
    }

    public function test_saves_settings_and_flushes_cache(): void
    {
        $admin = $this->adminWithManage();

        Livewire::actingAs($admin, 'admin')
            ->test(AccountingSettings::class)
            ->set('fiscal_year_start_month', 4)
            ->set('include_membership_income', false)
            ->set('dashboard_chart_months', 6)
            ->set('require_receipt_enabled', true)
            ->set('receipt_threshold_npr', 5000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('app_settings', ['key' => 'accounting.fiscal_year_start_month']);
        $this->assertSame(4, (int) SettingsFacade::get('accounting.fiscal_year_start_month'));
        $this->assertSame(false, (bool) SettingsFacade::get('accounting.include_membership_income'));
        $this->assertSame(6, (int) SettingsFacade::get('accounting.dashboard_chart_months'));
        $this->assertSame(5000, (int) SettingsFacade::get('accounting.receipt_threshold_npr'));
    }

    public function test_validates_fiscal_month_range(): void
    {
        $admin = $this->adminWithManage();

        Livewire::actingAs($admin, 'admin')
            ->test(AccountingSettings::class)
            ->set('fiscal_year_start_month', 13)
            ->call('save')
            ->assertHasErrors(['fiscal_year_start_month']);
    }

    public function test_validates_chart_months_allowed_values(): void
    {
        $admin = $this->adminWithManage();

        Livewire::actingAs($admin, 'admin')
            ->test(AccountingSettings::class)
            ->set('dashboard_chart_months', 99)
            ->call('save')
            ->assertHasErrors(['dashboard_chart_months']);
    }

    public function test_threshold_resets_to_zero_when_disabled(): void
    {
        $admin = $this->adminWithManage();

        // pre-existing high threshold
        AppSetting::query()->updateOrCreate(
            ['key' => 'accounting.receipt_threshold_npr'],
            ['value_int' => 10000]
        );
        SettingsFacade::flushCache();

        Livewire::actingAs($admin, 'admin')
            ->test(AccountingSettings::class)
            ->set('require_receipt_enabled', false)
            ->set('receipt_threshold_npr', 10000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(0, (int) SettingsFacade::get('accounting.receipt_threshold_npr'));
    }

    public function test_denied_without_permission(): void
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(AccountingSettings::class)
            ->assertForbidden();
    }
}
