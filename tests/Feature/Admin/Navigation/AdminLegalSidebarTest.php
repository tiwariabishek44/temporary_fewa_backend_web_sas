<?php

namespace Tests\Feature\Admin\Navigation;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Fix A — the admin sidebar must surface a link to the Legal / Compliance &
 * Regulation module when `legal_documents` is enabled and the admin holds
 * `legal.view`.
 *
 * The admin dashboard lives on routes/tenant-web.php and is only reachable on a
 * resolved tenant domain, so `$this->get('/admin')` 404s in this harness (same
 * limitation documented in PublicNavDiscoveryTest). Instead we render the
 * `layouts.dashboard` view directly with an authenticated admin and a faked
 * `admin.*` request context — the unit of change is the `$rawGroups`/permission
 * gating in that blade.
 */
class AdminLegalSidebarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();
    }

    /**
     * Render layouts.dashboard as if on an admin route, with the given admin
     * authenticated, and return the HTML.
     */
    private function renderDashboardAs(AdminUser $admin): string
    {
        $this->actingAs($admin, 'admin');

        // The layout branches on request()->routeIs('admin.*'); bind a request
        // whose route matches the admin.legal.index name so $isAdmin is true.
        $request = Request::create('/admin/legal', 'GET');
        $route = app('router')->getRoutes()->getByName('admin.legal.index');
        if ($route !== null) {
            $request->setRouteResolver(fn () => $route);
        }
        $this->app->instance('request', $request);

        return View::make('layouts.dashboard', ['slot' => ''])->render();
    }

    public function test_sidebar_shows_legal_link_when_module_enabled_and_permitted(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.legal_documents'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'modules.cms_pages'], ['value_bool' => true]);
        Settings::flushCache();

        $admin = $this->makeAdminWithPermissions(['admin.dashboard.view', 'legal.view']);

        $html = $this->renderDashboardAs($admin);

        // The route link is the load-bearing signal that the legal group rendered.
        $this->assertStringContainsString(route('admin.legal.index'), $html, 'Legal index route must be linked.');
        // The bilingual label is present too (HTML-escaped, so compare escaped).
        $this->assertStringContainsString(e(__('nav.admin.legal')), $html, 'Legal label must appear in the sidebar.');
    }

    public function test_sidebar_hides_legal_link_when_module_disabled(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.legal_documents'], ['value_bool' => false]);
        Settings::flushCache();

        $admin = $this->makeAdminWithPermissions(['admin.dashboard.view', 'legal.view']);

        $html = $this->renderDashboardAs($admin);

        $this->assertStringNotContainsString(route('admin.legal.index'), $html, 'Legal link must be absent when the module is off.');
    }

    public function test_sidebar_hides_legal_link_without_permission(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.legal_documents'], ['value_bool' => true]);
        Settings::flushCache();

        // Admin has dashboard.view but NOT legal.view.
        $admin = $this->makeAdminWithPermissions(['admin.dashboard.view']);

        $html = $this->renderDashboardAs($admin);

        $this->assertStringNotContainsString(route('admin.legal.index'), $html, 'Legal link must be hidden without legal.view.');
    }

    private function makeAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => explode('.', $permissionName, 2)[0] ?? 'admin',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $admin;
    }
}
