<?php

namespace Tests\Feature\Admin\Navigation;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Support\Navigation\AdminNavBuilder;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\View;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression guard for the 2026-06-15 P0 admin-panel outage.
 *
 * PR #173 moved the admin nav data into a Blade partial pulled in with `@include`.
 * `@include` runs in an ISOLATED scope, so variables the partial CREATED ($isAdmin,
 * $adminNavStandalone, $adminNavGroups, $modules, ...) did NOT propagate back to the
 * including view. The result:
 *   - layouts/dashboard.blade.php used $isAdmin right after the include → every
 *     non-dashboard admin page 500'd ("Undefined variable $isAdmin").
 *   - admin-home-grid.blade.php used $adminNavStandalone right after self-including the
 *     same partial → the dashboard itself 500'd ("Undefined variable $adminNavStandalone").
 *
 * The fix replaces the variable-setting partial with
 * `@php(extract(\App\Support\Navigation\AdminNavBuilder::build()))`, which runs in the
 * consuming view's own scope so the keys become defined there.
 *
 * Why these tests don't HTTP-GET /admin: the admin panel lives on tenant routes
 * (InitializeTenancyByDomainOrSubdomain + PreventAccessFromCentralDomains). Under the
 * test harness the default host is a central domain, so those routes 404 with no tenant
 * context (see the existing AdminSidebarTest, which 404s the same way locally, and the
 * "tenant-API tests 404 locally" project note). The actual bug is a Blade variable-scope
 * crash at RENDER time, so we reproduce it host-independently: render the real view that
 * crashed and assert the builder's contract. On the buggy code the render throws
 * "Undefined variable"; on the fixed code it renders.
 */
class AdminNavScopeRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_nav_builder_returns_all_keys_with_modules_always_defined(): void
    {
        // Not an admin context → the $isAdmin === false branch, where $modules is the
        // one var that used to be left undefined (only set inside `if ($isAdmin)`).
        $data = AdminNavBuilder::build();

        foreach ([
            'userGuard', 'adminGuard', 'isAdminContext', 'isAdmin',
            'adminNavStandalone', 'adminNavGroups', 'modules', 'navItems',
        ] as $key) {
            $this->assertArrayHasKey($key, $data, "AdminNavBuilder::build() must always return '{$key}'.");
        }

        $this->assertFalse($data['isAdmin']);
        $this->assertIsArray($data['modules'], '$modules must be initialised even when not an admin.');
    }

    public function test_admin_home_grid_renders_without_undefined_variable_crash(): void
    {
        // admin-home-grid.blade.php is the partial that 500'd on $adminNavStandalone.
        // It self-builds its nav data via extract(AdminNavBuilder::build()); if that
        // extract did not run in the partial's own scope, this render would throw
        // "Undefined variable $adminNavStandalone".
        $this->actingAsAdminInAdminRouteContext(['admin.dashboard.view']);

        $html = View::make('layouts.partials.admin-home-grid')->render();

        // Built fine and produced the grid wrapper (not a thrown exception).
        $this->assertStringContainsString('md:hidden', $html);
        // The Dashboard tile (from $adminNavStandalone) is present → extract() populated
        // the variables in the partial's scope.
        $this->assertStringContainsString(__('dashboard.title'), $html);
    }

    /**
     * Authenticate as an admin AND put the request on an admin.* route, so
     * AdminNavBuilder sees request()->routeIs('admin.*') === true and
     * auth('admin')->check() === true (i.e. the $isAdmin === true branch).
     *
     * @param  list<string>  $permissions
     */
    private function actingAsAdminInAdminRouteContext(array $permissions): void
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => explode('.', $permissionName, 2)[0] ?? 'admin',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        // Bind the current request to a named admin route so routeIs('admin.*') is true.
        $route = (new RoutingRoute(['GET'], '/admin', []))->name('admin.dashboard');
        $route->bind(request());
        request()->setRouteResolver(fn () => $route);
    }
}
