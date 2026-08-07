<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Cms\CmsPage;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression guard for the /admin/cms/pages 500.
 *
 * The page used to default to a "menu" tab that mounted the legacy
 * MenuManager. MenuManager reads the legacy flat menu format ($s['key']),
 * but the current MenuBuilder persists cms.menu_config in the node format
 * ({id, type, ...} with no 'key'). Loading the page with a node-format
 * config therefore threw "Undefined array key key" and 500'd.
 *
 * The fix retires MenuManager: the menu tab is removed, menu editing lives
 * on the standalone MenuBuilder page, and CmsPage defaults to the home tab.
 */
class CmsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        $this->actingAsAdminWithPermission('cms.home.manage');
    }

    public function test_mount_defaults_to_home_tab_not_menu(): void
    {
        $this->seedNodeFormatMenuConfig();

        $component = new CmsPage;
        $component->mount(null);

        $this->assertSame('home', $component->tab, 'CmsPage must not default to the retired "menu" tab.');
    }

    public function test_menu_tab_param_is_rejected(): void
    {
        $this->seedNodeFormatMenuConfig();

        $component = new CmsPage;
        $component->mount('menu');

        $this->assertSame('home', $component->tab, 'The retired "menu" tab must not be selectable via the {tab} param.');
    }

    public function test_switch_tab_to_menu_is_ignored(): void
    {
        $component = new CmsPage;
        $component->mount('home');
        $component->switchTab('menu');

        $this->assertSame('home', $component->tab, 'switchTab("menu") must be a no-op now that the tab is retired.');
    }

    public function test_cms_page_renders_without_error_with_node_format_menu_config(): void
    {
        // The full-page render is the real reproduction: the old default
        // mounted MenuManager and 500'd on this exact config shape.
        $this->seedNodeFormatMenuConfig();

        Livewire::test(CmsPage::class)
            ->assertOk()
            ->assertSet('tab', 'home');
    }

    private function seedNodeFormatMenuConfig(): void
    {
        // Exactly the shape MenuBuilder persists — the shape that crashed MenuManager.
        AppSetting::updateValue('cms.menu_config', [
            'value_json' => [
                [
                    'id' => 'page.home',
                    'type' => 'page',
                    'label_en' => 'Home',
                    'label_ne' => 'गृहपृष्ठ',
                    'placement' => 'navbar',
                    'visible' => true,
                    'page_key' => 'home',
                    'module' => null,
                ],
            ],
        ]);
        Settings::flushCache();
    }

    private function actingAsAdminWithPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                'group' => 'cms',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
