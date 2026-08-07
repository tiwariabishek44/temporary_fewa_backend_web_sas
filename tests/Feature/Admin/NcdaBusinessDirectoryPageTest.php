<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\NcdaBusinessDirectory\NcdaBusinessDirectoryPage;
use App\Models\AdminUser;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Permission;
use App\Models\Province;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * NcdaBusinessDirectoryPage tabbed host component.
 *
 * Verifies tabs `listings`, `categories`, `fields`, `settings`, permission
 * gates, and that the child components are mounted by key per tab.
 * Deliberate deviation #2 (see plan): unlike the original module, this
 * fork does NOT host settings/fields on the shared global SettingsPage —
 * this page hosts all four tabs itself.
 */
class NcdaBusinessDirectoryPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // Reference fixtures required by NcdaBusinessListing FK lookups.
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_default_tab_is_listings(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.view']);

        Livewire::test(NcdaBusinessDirectoryPage::class)
            ->assertSet('tab', 'listings');
    }

    public function test_switch_tab_to_categories(): void
    {
        $this->actingAsAdminWithPermissions([
            'ncda_business_directory.view',
            'ncda_business_directory.categories.view',
        ]);

        Livewire::test(NcdaBusinessDirectoryPage::class)
            ->call('switchTab', 'categories')
            ->assertSet('tab', 'categories');
    }

    public function test_invalid_tab_is_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.view']);

        Livewire::test(NcdaBusinessDirectoryPage::class)
            ->call('switchTab', 'nonexistent')
            ->assertSet('tab', 'listings');
    }

    public function test_listings_tab_renders_index_child(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.view']);

        Livewire::test(NcdaBusinessDirectoryPage::class)
            ->assertSet('tab', 'listings')
            ->assertSeeHtml('ncda-bd-listings');
    }

    public function test_categories_tab_renders_categories_index_child(): void
    {
        $this->actingAsAdminWithPermissions([
            'ncda_business_directory.view',
            'ncda_business_directory.categories.view',
        ]);

        // Use initial render with tab=categories so the parent's wire:snapshot
        // (which contains the children key-map) is embedded in the HTML.
        // Subsequent renders only emit the re-rendered HTML without the parent
        // snapshot, so key assertions must use the initial render path.
        Livewire::test(NcdaBusinessDirectoryPage::class, ['tab' => 'categories'])
            ->assertSet('tab', 'categories')
            ->assertSeeHtml('ncda-bd-categories');
    }

    public function test_fields_tab_renders_fields_config_child(): void
    {
        // Deviation #2: the fork mounts FieldsConfig as its own `fields` tab
        // panel instead of hosting it on the shared global SettingsPage.
        $this->actingAsAdminWithPermissions([
            'ncda_business_directory.view',
            'ncda_business_directory.fields.manage',
        ]);

        Livewire::test(NcdaBusinessDirectoryPage::class, ['tab' => 'fields'])
            ->assertSet('tab', 'fields')
            ->assertSeeHtml('ncda-bd-fields');
    }

    public function test_settings_tab_renders_settings_child(): void
    {
        // Deviation #2: the fork mounts Settings as its own `settings` tab
        // panel instead of hosting it on the shared global SettingsPage.
        $this->actingAsAdminWithPermissions([
            'ncda_business_directory.view',
            'ncda_business_directory.settings.manage',
        ]);

        Livewire::test(NcdaBusinessDirectoryPage::class, ['tab' => 'settings'])
            ->assertSet('tab', 'settings')
            ->assertSeeHtml('ncda-bd-settings');
    }

    public function test_admin_without_any_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new NcdaBusinessDirectoryPage;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_categories_permission_gates_tab_visibility(): void
    {
        // Admin with only listings permission — categories tab should not be in allowedTabs
        $this->actingAsAdminWithPermissions(['ncda_business_directory.view']);

        Livewire::test(NcdaBusinessDirectoryPage::class)
            ->call('switchTab', 'categories')
            // Should not switch because categories not in allowed tabs for this admin
            ->assertSet('tab', 'listings');
    }

    public function test_fields_permission_gates_tab_visibility(): void
    {
        // Admin without fields.manage — fields tab should not be reachable.
        $this->actingAsAdminWithPermissions(['ncda_business_directory.view']);

        Livewire::test(NcdaBusinessDirectoryPage::class)
            ->call('switchTab', 'fields')
            ->assertSet('tab', 'listings');
    }

    public function test_settings_permission_gates_tab_visibility(): void
    {
        // Admin without settings.manage — settings tab should not be reachable.
        $this->actingAsAdminWithPermissions(['ncda_business_directory.view']);

        Livewire::test(NcdaBusinessDirectoryPage::class)
            ->call('switchTab', 'settings')
            ->assertSet('tab', 'listings');
    }

    public function test_mount_with_tab_query_param_initialises_correct_tab(): void
    {
        $this->actingAsAdminWithPermissions([
            'ncda_business_directory.view',
            'ncda_business_directory.categories.view',
        ]);

        Livewire::test(NcdaBusinessDirectoryPage::class, ['tab' => 'categories'])
            ->assertSet('tab', 'categories');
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
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'ncda_business_directory',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
