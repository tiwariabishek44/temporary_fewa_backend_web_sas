<?php

namespace Tests\Feature\Admin\Remittance;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Navigation\AdminNavBuilder;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Admin sidebar — the Remittance module must surface a nav entry in
 * AdminNavBuilder (the single source of truth for the desktop sidebar, the
 * mobile home icon-grid and the "More" sheet). A single item points at the hub
 * landing (admin.remittance.index), gated by the `remittance` module + the
 * `remittance.view` permission.
 *
 * Drives AdminNavBuilder::build() directly (rather than the full /admin HTTP
 * render) so the assertion is precise and independent of tenancy/domain context.
 * Mirrors ServicesSidebarTest.
 */
class RemittanceSidebarTest extends TestCase
{
    use RefreshDatabase;

    private function enableModule(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.remittance'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_remittance_group_emits_hub_item_when_module_enabled_and_permitted(): void
    {
        $this->enableModule(true);

        $this->actingAsAdminWithPermissions(['remittance.view']);
        $this->bindAdminRoute();

        $data = AdminNavBuilder::build();

        $remittanceGroup = collect($data['adminNavGroups'])
            ->firstWhere('title', __('remittance.hub_title'));

        $this->assertNotNull(
            $remittanceGroup,
            'A Remittance nav group must be emitted when the module is enabled and the admin has remittance.view.'
        );

        $items = collect($remittanceGroup['items']);
        $this->assertCount(1, $items, 'The Remittance sidebar group must emit exactly one item (the hub).');

        $only = $items->first();
        $this->assertSame('admin.remittance.index', $only['route']);
        $this->assertSame('remittance.view', $only['permission']);
        $this->assertSame('nav-admin-remittance', $only['icon']);

        // The hub route must be discoverable across all groups (the renderers
        // iterate every group, so this guarantees the link is reachable).
        $allRoutes = collect($data['adminNavGroups'])
            ->flatMap(fn ($g) => collect($g['items'])->pluck('route'))
            ->all();
        $this->assertContains('admin.remittance.index', $allRoutes);
    }

    public function test_remittance_group_absent_when_module_disabled(): void
    {
        $this->enableModule(false);

        $this->actingAsAdminWithPermissions(['remittance.view']);
        $this->bindAdminRoute();

        $data = AdminNavBuilder::build();

        $allRoutes = collect($data['adminNavGroups'])
            ->flatMap(fn ($g) => collect($g['items'])->pluck('route'))
            ->all();

        $this->assertNotContains(
            'admin.remittance.index',
            $allRoutes,
            'The Remittance nav entry must NOT appear when the module is disabled.'
        );
    }

    /**
     * Make request()->routeIs('admin.*') return true so the builder runs its
     * admin branch.
     */
    private function bindAdminRoute(): void
    {
        $route = (new \Illuminate\Routing\Route(['GET'], '/admin', fn () => ''))
            ->name('admin.dashboard');
        $route->bind(request());
        request()->setRouteResolver(fn () => $route);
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
                    'group' => explode('.', $permissionName, 2)[0] ?? 'remittance',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
