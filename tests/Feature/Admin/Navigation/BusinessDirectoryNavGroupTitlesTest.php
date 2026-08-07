<?php

namespace Tests\Feature\Admin\Navigation;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\ModuleSector;
use App\Models\Permission;
use App\Models\TenantModule;
use App\Support\Navigation\AdminNavBuilder;
use App\Support\Settings\Settings;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * The VISIBLE "duplicate directory" symptom: NCDA had BOTH the generic
 * `business_directory` module and its NCDA-only fork `ncda_business_directory`
 * installed, and AdminNavBuilder rendered the fork's sidebar group with
 * `__('nav.admin.business_directory')` — the SAME translation key as the
 * generic one. Two sidebar groups, byte-identical labels, no way for an admin
 * to tell which was which (or that anything was wrong).
 *
 * The fork now has its own `nav.admin.ncda_business_directory` /
 * `nav.admin.ncda_business_listings` keys. This regression test pins DISTINCT
 * titles for a tenant holding both modules — the state NCDA is in right up to
 * the moment the legacy module is uninstalled, and the state any tenant would
 * be in if it ever legitimately ran both.
 *
 * Tenancy uses the empty-bootstrappers pattern (see InitializesNcdaTenant): the
 * module gate only reads tenant()->slug, and skipping DatabaseTenancyBootstrapper
 * keeps the connection inside RefreshDatabase's per-test transaction.
 */
class BusinessDirectoryNavGroupTitlesTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        config(['tenancy.bootstrappers' => []]);
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    /**
     * Bind the `ncda` tenant with BOTH directory modules live. The fork is
     * `only_tenants: ['ncda']`, so `ncda` is the ONLY slug for which both can be
     * enabled at once — i.e. the only tenant that could ever have exhibited the
     * duplicate-label bug.
     */
    private function bindNcdaWithBothDirectories(): void
    {
        $tenant = $this->createTestTenant('ncda');
        tenancy()->initialize($tenant);

        foreach (['business_directory', 'ncda_business_directory'] as $module) {
            // Pin the mirror explicitly (first authority in moduleInstalledState),
            // so enablement is deterministic and immune to any modules.* row a
            // sibling suite's MirrorModuleStateToTenant listener committed to the
            // shared tenant DB via $tenant->run() (that reconnect escapes
            // RefreshDatabase's transaction, so such rows leak across tests).
            AppSetting::updateValue("modules.{$module}", ['value_bool' => true]);

            TenantModule::create([
                'tenant_id' => $tenant->id,
                'module_key' => $module,
                'is_installed' => true,
            ]);
        }

        // The generic module is sector-gated (the fork bypasses the gate via its
        // allowlist), so it needs a pivot row to actually resolve as enabled.
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $tenant->sector_id, 'module_key' => 'business_directory'],
            ['override_default_install' => null, 'sort_order' => 0],
        );

        Settings::flushCache();
    }

    /**
     * @return list<string> the titles of the directory groups in the built nav
     */
    private function directoryGroupTitles(array $nav): array
    {
        $directoryRoutes = ['admin.business-directory.index', 'admin.ncda-business-directory.index'];

        return collect($nav['adminNavGroups'])
            ->filter(fn (array $group) => collect($group['items'] ?? [])
                ->contains(fn (array $item) => in_array($item['route'] ?? null, $directoryRoutes, true)))
            ->pluck('title')
            ->values()
            ->all();
    }

    public function test_both_directory_modules_render_two_groups_with_distinct_titles(): void
    {
        $this->bindNcdaWithBothDirectories();

        $this->assertTrue(Settings::isModuleEnabled('business_directory'), 'guard: legacy module must be enabled');
        $this->assertTrue(Settings::isModuleEnabled('ncda_business_directory'), 'guard: fork module must be enabled');

        $this->actingAsAdminInAdminRouteContext([
            'business_directory.view',
            'ncda_business_directory.view',
        ]);

        $titles = $this->directoryGroupTitles(AdminNavBuilder::build());

        $this->assertCount(2, $titles, 'a tenant with both modules must render both directory groups');

        $this->assertSame(
            count($titles),
            count(array_unique($titles)),
            'REGRESSION: the two directory sidebar groups must not share a title — that is the duplicate-directory bug',
        );

        $this->assertContains(__('nav.admin.business_directory'), $titles);
        $this->assertContains(__('nav.admin.ncda_business_directory'), $titles);
    }

    /**
     * The fork's group must carry its OWN item label too, not the generic
     * `business_listings` one — otherwise the groups are distinguishable only by
     * their headers and the links still read identically.
     */
    public function test_the_fork_group_uses_its_own_item_label(): void
    {
        $this->bindNcdaWithBothDirectories();

        $this->actingAsAdminInAdminRouteContext([
            'business_directory.view',
            'ncda_business_directory.view',
        ]);

        $groups = collect(AdminNavBuilder::build()['adminNavGroups']);

        $forkGroup = $groups->first(fn (array $g) => collect($g['items'] ?? [])
            ->contains(fn (array $i) => ($i['route'] ?? null) === 'admin.ncda-business-directory.index'));
        $legacyGroup = $groups->first(fn (array $g) => collect($g['items'] ?? [])
            ->contains(fn (array $i) => ($i['route'] ?? null) === 'admin.business-directory.index'));

        $this->assertNotNull($forkGroup);
        $this->assertNotNull($legacyGroup);

        $this->assertSame(__('nav.admin.ncda_business_directory'), $forkGroup['title']);
        $this->assertSame(__('nav.admin.ncda_business_listings'), $forkGroup['items'][0]['label']);

        $this->assertSame(__('nav.admin.business_directory'), $legacyGroup['title']);
        $this->assertSame(__('nav.admin.business_listings'), $legacyGroup['items'][0]['label']);

        $this->assertNotSame(
            $forkGroup['items'][0]['label'],
            $legacyGroup['items'][0]['label'],
            'REGRESSION: the two directory links must not read identically',
        );
    }

    /**
     * The translation keys must actually EXIST in both locales — a missing key
     * makes __() echo the key back (`nav.admin.ncda_business_directory`), which
     * would technically be "distinct" while looking broken in the sidebar.
     */
    public function test_the_fork_nav_keys_are_translated_in_both_locales(): void
    {
        foreach (['en', 'ne'] as $locale) {
            app()->setLocale($locale);

            foreach (['nav.admin.ncda_business_directory', 'nav.admin.ncda_business_listings'] as $key) {
                $this->assertNotSame(
                    $key,
                    __($key),
                    "missing `{$key}` translation for locale `{$locale}` — the sidebar would show the raw key",
                );
            }
        }

        app()->setLocale('en');
    }

    /**
     * Authenticate as an admin AND put the request on an admin.* route, so
     * AdminNavBuilder sees request()->routeIs('admin.*') and auth('admin')->check()
     * — the `$isAdmin === true` branch that actually builds the groups.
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
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => explode('.', $permissionName, 2)[0] ?? 'admin',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        $route = (new RoutingRoute(['GET'], '/admin', []))->name('admin.dashboard');
        $route->bind(request());
        request()->setRouteResolver(fn () => $route);
    }
}
