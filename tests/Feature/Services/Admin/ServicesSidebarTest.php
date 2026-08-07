<?php

namespace Tests\Feature\Services\Admin;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Navigation\AdminNavBuilder;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Admin sidebar — after the hub reorg the Services group emits a SINGLE item
 * (the hub landing), not three. The Categories + Custom Fields entries moved
 * behind hub cards, so their routes must NOT appear as sidebar items anymore.
 *
 * Drives AdminNavBuilder::build() directly (rather than the full /admin HTTP
 * render) so the assertion is precise and independent of tenancy/domain context.
 */
class ServicesSidebarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.services'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_services_group_emits_single_item_pointing_at_hub(): void
    {
        $this->actingAsAdminWithPermissions([
            'services.view',
            'services.categories.manage',
            'services.fields.manage',
        ]);

        // AdminNavBuilder::build() only assembles admin groups when the current
        // request matches `admin.*`; bind such a route to the request.
        $this->bindAdminRoute();

        $data = AdminNavBuilder::build();

        // Match the key the builder actually emits. `__('Services')` is a bare key
        // that collides with the `services.php` lang group on a case-insensitive
        // filesystem, where it returns that whole array rather than a string.
        $servicesGroup = collect($data['adminNavGroups'])
            ->firstWhere('title', __('nav.admin.services'));

        $this->assertNotNull($servicesGroup, 'A Services nav group must be emitted when the module is enabled.');

        $items = collect($servicesGroup['items']);
        $this->assertCount(1, $items, 'The Services sidebar group must emit exactly one item (the hub).');

        $only = $items->first();
        $this->assertSame('admin.services.index', $only['route']);

        // The old standalone category/field routes must no longer be sidebar items.
        $allRoutes = collect($data['adminNavGroups'])
            ->flatMap(fn ($g) => collect($g['items'])->pluck('route'))
            ->all();

        $this->assertNotContains('admin.services.categories', $allRoutes);
        $this->assertNotContains('admin.services.fields', $allRoutes);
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
                    'group' => explode('.', $permissionName, 2)[0] ?? 'services',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
