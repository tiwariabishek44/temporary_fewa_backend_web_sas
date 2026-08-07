<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Cms\MenuBuilder;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\ModuleSector;
use App\Models\Permission;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * MenuBuilder "addable pages" palette must omit out-of-sector module pages.
 *
 * render() filters MenuTree::knownPages() by Settings::enabledModules() so the
 * page picker never offers a page whose gating module is disabled for the
 * tenant's sector. Pages with no module (home/contact) and custom pages are
 * always offered. Closes the UX gap where an admin could add an out-of-sector
 * module page from the palette (render-time it was already filtered, but the
 * palette shouldn't list it at all).
 *
 * `events` (config default_install=false) is a specialty module — the perfect
 * discriminator: omitted when out-of-sector, present when in-sector.
 */
class MenuBuilderPaletteSectorGateTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);

        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder)->run();
        }

        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'palette-gate',
            'name' => 'Palette Gate',
            'slug' => 'palette-gate',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $this->sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();

        tenancy()->initialize($this->tenant);

        // Clear events keys. Also clear any modules.cms_pages mirror that a
        // sibling test in this process may have set to false (cms_pages must be
        // its default-enabled core state so the palette offers cms_pages pages).
        AppSetting::query()->whereIn('key', ['modules.events', 'modules.cms_pages'])->delete();
        TenantModule::query()->where('tenant_id', $this->tenant->id)
            ->whereIn('module_key', ['events'])->delete();
        ModuleSector::query()->where('sector_id', $this->sector->id)
            ->where('module_key', 'events')->delete();
        AppSetting::query()->where('key', 'cms.menu_config')->delete();

        Settings::flushCache();

        $this->actingAsAdminWithPermission('cms.home.manage');
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function installEvents(): void
    {
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'module_key' => 'events'],
            ['is_installed' => true, 'installed_at' => now()],
        );
        Settings::flushCache();
    }

    private function addEventsToSector(): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'events',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $knownPages
     */
    private function paletteHasModule(array $knownPages, string $module): bool
    {
        foreach ($knownPages as $page) {
            if (($page['module'] ?? null) === $module) {
                return true;
            }
        }

        return false;
    }

    public function test_palette_omits_out_of_sector_module_page(): void
    {
        $this->installEvents();
        // deliberately NOT added to the sector → events is out-of-sector

        $this->assertFalse(
            Settings::isModuleEnabled('events'),
            'guard: events must be sector-gated off',
        );

        $component = Livewire::test(MenuBuilder::class);
        $knownPages = $component->viewData('knownPages');

        $this->assertFalse(
            $this->paletteHasModule($knownPages, 'events'),
            'out-of-sector events page must NOT be offered in the palette',
        );

        // Sanity: an un-gated page (home, module=null) is always offered.
        $homeOffered = collect($knownPages)->contains(fn ($p) => ($p['page_key'] ?? null) === 'home');
        $this->assertTrue($homeOffered, 'home (no module gate) must always be offered');
    }

    public function test_palette_includes_in_sector_module_page(): void
    {
        $this->installEvents();
        $this->addEventsToSector();

        $this->assertTrue(
            Settings::isModuleEnabled('events'),
            'guard: events must be enabled (installed + in-sector)',
        );

        $component = Livewire::test(MenuBuilder::class);
        $knownPages = $component->viewData('knownPages');

        $this->assertTrue(
            $this->paletteHasModule($knownPages, 'events'),
            'in-sector events page must be offered in the palette',
        );
    }

    /**
     * Seed a minimal saved menu (home only) so the default tree's events node
     * is NOT loaded at mount — the only way an events node can appear in $nodes
     * is then via addPageNode(), making the write-path guard observable.
     */
    private function seedHomeOnlyMenu(): void
    {
        AppSetting::updateValue('cms.menu_config', ['value_json' => [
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
        ]]);
        Settings::flushCache();
    }

    public function test_add_page_node_rejects_out_of_sector_module_page_on_write_path(): void
    {
        // DATA-INTEGRITY fix: even if a crafted wire:call sends an out-of-sector
        // page_key, addPageNode() must reject it (it validates against the SAME
        // sector-filtered known-pages list as render()), so no out-of-sector
        // module node can be persisted to cms.menu_config.
        $this->seedHomeOnlyMenu();
        $this->installEvents();
        // deliberately NOT added to the sector → events is out-of-sector

        $component = Livewire::test(MenuBuilder::class)
            ->call('openAddForm', 'page')
            ->set('addPageKey', 'events')
            ->set('addPlacement', 'navbar')
            ->call('addPageNode');

        // Guard: mount must NOT have loaded an events node (home-only seed).
        $component->assertSet('nodes', fn ($nodes) => ! collect($nodes)->contains(
            fn ($n) => ($n['page_key'] ?? null) === 'events'
        ));
    }

    public function test_add_page_node_accepts_in_sector_module_page_on_write_path(): void
    {
        // The happy path under the same write-path guard: in-sector → addable.
        $this->seedHomeOnlyMenu();
        $this->installEvents();
        $this->addEventsToSector();

        $component = Livewire::test(MenuBuilder::class)
            ->call('openAddForm', 'page')
            ->set('addPageKey', 'events')
            ->set('addPlacement', 'navbar')
            ->call('addPageNode');

        $nodes = $component->get('nodes');
        $hasEventsNode = collect($nodes)->contains(fn ($n) => ($n['page_key'] ?? null) === 'events');

        $this->assertTrue(
            $hasEventsNode,
            'addPageNode must add an in-sector events node',
        );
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
