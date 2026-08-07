<?php

namespace Tests\Feature\Admin\Medicines;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * HTTP access to the tabbed host `/admin/medicines/{tab?}`.
 *
 * Medicine Catalog v2 splits the module across three permissions
 * (manage / moderate / settings) and gates each tab on one of them
 * (MedicinesPage::TABS). `medicines.import` was the fourth until Wave 1B deleted
 * the CSV import feature and revoked the permission.
 * The ROUTE therefore admits any medicines.* permission —
 * gating it on `medicines.manage` alone would leave an admin who holds only
 * `medicines.settings` unable to reach the page that contains their only tab,
 * i.e. a permission that cannot be exercised at all.
 *
 * Livewire::test() renders the component fragment only and never runs route
 * middleware, so this MUST be an HTTP test or it proves nothing about the gate.
 */
class MedicinesPageAccessTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // `medicines` is only_tenants=['ncda'], so the module:medicines gate needs
        // a real allowlisted tenant with the module installed on BOTH authorities
        // (the app_settings mirror + the tenant_module pivot) — otherwise the
        // request 404s at the module gate and never reaches the permission gate.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->initializeNcdaTenant();

        TenantModule::create([
            'tenant_id' => tenant()->id,
            'module_key' => 'medicines',
            'is_installed' => true,
        ]);
        AppSetting::query()->updateOrCreate(['key' => 'modules.medicines'], ['value_bool' => true]);
        Settings::flushCache();
    }

    public function test_an_admin_with_only_the_settings_permission_reaches_the_page_and_sees_only_settings(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        $response = $this->get('/admin/medicines');

        $response->assertOk();

        // Row 1 shows Settings and nothing else.
        $response->assertSee('data-med-tab="settings"', false);
        $response->assertDontSee('data-med-tab="generics"', false);
        $response->assertDontSee('data-med-tab="brands"', false);

        // …and the Settings panel is what rendered.
        $response->assertSee('data-med-panel="admin.medicines.settings-panel"', false);
    }

    /**
     * The deep-link contract Track D's moderation notifications rely on:
     * row 1 is a PATH segment (regex-whitelisted), row 2 is `?subTab=`.
     * `/admin/medicines/brands?subTab=submissions` must land a moderator ON that
     * sub-tab — `?tab=brands` (the shape they had first) would have dropped them
     * on the default tab instead.
     *
     * Asserted on the component NAME, which appears in `data-med-placeholder`
     * today and in `data-med-panel` the moment Track D ships the component — so
     * this stays honest across that merge instead of going green on a stale hook.
     *
     * @dataProvider moderationDeepLinkProvider
     */
    public function test_the_moderation_deep_links_land_on_their_sub_tab(string $subTab, string $component): void
    {
        $this->actingAsAdminWithPermissions(['medicines.moderate']);

        $response = $this->get('/admin/medicines/brands?subTab='.$subTab);

        $response->assertOk();
        $response->assertSee($component, false);

        // A moderate-only admin sees the Brands tab and nothing else in row 1.
        $response->assertSee('data-med-tab="brands"', false);
        $response->assertDontSee('data-med-tab="generics"', false);
        $response->assertDontSee('data-med-tab="settings"', false);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function moderationDeepLinkProvider(): array
    {
        return [
            'submissions' => ['submissions', 'admin.medicines.submissions-queue'],
            'claims' => ['claims', 'admin.medicines.claims-table'],
        ];
    }

    public function test_a_deep_link_to_a_sub_tab_the_admin_may_not_see_falls_back(): void
    {
        // manage (not moderate) — the Submissions deep link must not hand them
        // the queue just because the URL asked for it.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $response = $this->get('/admin/medicines/brands?subTab=submissions');

        $response->assertOk();
        $response->assertDontSee('admin.medicines.submissions-queue', false);
        $response->assertDontSee('data-med-subtab="submissions"', false);
    }

    public function test_a_manage_admin_still_reaches_the_page(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $this->get('/admin/medicines')->assertOk();
    }

    /**
     * T5 REGRESSION, over HTTP — the URL the owner actually reported ("unable to
     * see the medicine list in medicines modules").
     *
     * MedicinesPageTest pins the same landing with Livewire::test(), which per
     * CLAUDE.md §11 renders the component FRAGMENT only and never runs route
     * middleware or the layout. So it cannot prove that /admin/medicines/brands
     * — the path a nav click and every deep link resolve to — actually serves
     * the brand list to a real request. This does.
     *
     * Asserted on `medicines.all_companies`, the company filter that lives in
     * medicine-table.blade.php and nowhere else on this page, rather than on
     * "some panel rendered".
     */
    public function test_the_brands_url_lands_on_the_brand_list_over_http(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $response = $this->get('/admin/medicines/brands');

        $response->assertOk();
        $response->assertSee(__('medicines.all_companies'));
        $response->assertSee('data-med-panel="admin.medicines.medicine-table"', false);
    }

    public function test_an_admin_with_no_medicines_permission_is_forbidden(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $this->get('/admin/medicines')->assertForbidden();
    }

    /**
     * WAVE 1B — the CSV import HTTP surface is CLOSED, not merely hidden.
     *
     * `feedback_never_widen_a_gate_blind` records that widening /admin/medicines
     * once exposed six unguarded components including the bulk CSV importer.
     * Deleting a tab is not a removal: the route must be gone too, or the
     * endpoint stays reachable by anyone who types the URL. Both the standalone
     * wizard route and the template-download endpoint are deleted, and the tab
     * host's `{tab?}` regex no longer whitelists `import`.
     *
     * Asserted by URL as well as by name — a route name can disappear while the
     * path still resolves through some other registration.
     */
    public function test_the_csv_import_http_surface_is_gone(): void
    {
        $this->assertFalse(
            Route::has('admin.medicines.import'),
            'The standalone /import route must not exist — the CSV import feature is deleted.',
        );

        $this->assertFalse(
            Route::has('admin.medicines.import.template'),
            'The import-template download endpoint must not exist — the CSV import feature is deleted.',
        );

        // Even a fully-privileged admin must not reach either URL.
        $this->actingAsAdminWithPermissions(['medicines.manage', 'medicines.moderate', 'medicines.settings']);

        $this->get('/admin/medicines/import')->assertNotFound();
        $this->get('/admin/medicines/import/template/companies')->assertNotFound();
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
                    'group' => 'medicines',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
