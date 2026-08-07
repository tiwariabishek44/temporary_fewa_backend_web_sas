<?php

namespace Tests\Feature\Admin\Medicines;

use App\Livewire\Admin\Medicines\GenericForm;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Owner-reported bug (2026-07-21): on the tenant admin Medicines module, the
 * Generics overview card's "View all" did not open the generic list — clicking
 * it looped straight back to the overview.
 *
 * Root cause: the link targeted `admin.medicines.generics.index`
 * (/admin/medicines/generics). That bare path is SHADOWED by the tabbed host
 * `GET /admin/medicines/{tab?}` (registered first in routes/tenant-web.php and
 * whitelisting `generics`), so the request renders MedicinesPage with
 * tab=generics and an empty subTab. normaliseSubTab() then defaults to `about`,
 * whose `overview` fallback IS this same Landing overview. The standalone
 * GenericTable route is therefore unreachable via that URL.
 *
 * Fix: target the tabbed route with the list sub-tab explicitly —
 * `route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics'])`
 * → /admin/medicines/generics?subTab=generics → GenericTable.
 *
 * The generic form's "Back to list" link and its post-save redirect shared the
 * exact same defect and the same fix; both are pinned below. (PostSaveRedirectTest
 * covers this bug class for membership/payments/access — the generics form was
 * the uncovered instance.)
 *
 * Livewire::test() renders the component fragment only and never runs route
 * middleware (CLAUDE.md §11), so the "destination actually serves the list"
 * assertions are real HTTP GETs through the module + permission stack, modelled
 * on MedicinesPageAccessTest.
 */
class GenericsViewAllRedirectTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // `medicines` is only_tenants=['ncda'], so the module:medicines gate needs
        // a real allowlisted tenant with the module installed on BOTH authorities
        // (app_settings mirror + tenant_module pivot) or the request 404s at the
        // module gate before it ever reaches the page.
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

    /** The URL the fix targets: the generic list sub-tab. */
    private function listUrl(): string
    {
        return route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics']);
    }

    // ── PRIMARY: the owner's reported "View all" ────────────────────────────

    /**
     * The Generics overview card's "View all" must point at the list sub-tab,
     * not the bare (shadowed) generics URL that loops back to this overview.
     */
    public function test_generics_overview_view_all_links_to_the_generic_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // The bare URL lands on Generics → About, whose fallback IS the Landing
        // overview — i.e. exactly the page carrying the "View all" the owner clicked.
        $response = $this->get('/admin/medicines/generics');

        $response->assertOk();
        $response->assertSee('data-med-panel="fallback:overview"', false);

        // The fix: "View all" now targets the list sub-tab.
        $response->assertSee('href="'.$this->listUrl().'"', false);

        // Negative control — fails on a revert. The old bare href loops back to
        // this overview; its closing quote sits immediately after `generics`, so
        // it cannot match the fixed `...generics?subTab=generics` href.
        $response->assertDontSee('href="'.route('admin.medicines.generics.index').'"', false);
    }

    /** The "View all" destination actually renders the generic LIST. */
    public function test_the_list_sub_tab_url_renders_the_generic_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $response = $this->get($this->listUrl());

        $response->assertOk();
        $response->assertSee('data-med-panel="admin.medicines.generic-table"', false);
        // A marker only the generic list renders (its empty state) — not merely
        // "some panel came back".
        $response->assertSee(__('medicines.no_generics_found'));
        // …and it is NOT the overview.
        $response->assertDontSee('data-med-panel="fallback:overview"', false);
    }

    /**
     * Documents WHY the bare route was wrong and locks the shadow down: the tabbed
     * host matches /admin/medicines/generics first and clamps its sub-tab to the
     * `about` overview, so the bare URL never reaches the list. If route ordering
     * ever changed so the bare URL served the list, this pins that change.
     */
    public function test_the_bare_generics_url_is_shadowed_onto_the_overview(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // The standalone GenericTable route generates the same bare path — it is
        // unreachable via GET because the {tab?} host matches first.
        $this->assertSame(
            '/admin/medicines/generics',
            parse_url(route('admin.medicines.generics.index'), PHP_URL_PATH),
        );

        $response = $this->get(route('admin.medicines.generics.index'));

        $response->assertOk();
        $response->assertSee('data-med-panel="fallback:overview"', false);
        $response->assertDontSee('data-med-panel="admin.medicines.generic-table"', false);
    }

    // ── Same defect, sibling surfaces (generic form) ────────────────────────

    /** The generic form's "Back to list" link targets the list, not the overview. */
    public function test_generic_form_back_to_list_link_targets_the_generic_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(GenericForm::class)
            ->assertSeeHtml('href="'.$this->listUrl().'"')
            ->assertDontSeeHtml('href="'.route('admin.medicines.generics.index').'"');
    }

    /** Saving a generic returns the admin to the list so the new row is visible. */
    public function test_saving_a_generic_redirects_to_the_generic_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $name = 'Paracetamol-'.uniqid();

        Livewire::test(GenericForm::class)
            ->set('name', $name)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect($this->listUrl());

        $this->assertDatabaseHas('generics', ['name' => $name]);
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
