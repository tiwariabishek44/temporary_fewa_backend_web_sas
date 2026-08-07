<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Medicines\MedicinesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Medicine Catalog v2 (spec §8) — the two-row tab shell.
 *
 *   Row 1 ($tab)     GENERICS │ BRANDS │ SETTINGS
 *   Row 2 ($subTab)  per-tab; SETTINGS has none.
 *
 * Covers: defaults, tab/sub-tab switching, permission gating of both rows,
 * legacy tab-name redirects, and the "component does not exist yet" placeholder
 * that keeps the Wave-1 slots from fataling before their tracks land.
 */
class MedicinesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    /**
     * DEFINITIONS is first in the IA and therefore the default landing tab. It
     * carries no sub-tabs, so `$subTab` clamps to ''.
     */
    public function test_default_tab_is_definitions_with_no_sub_tab(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class)
            ->assertSet('tab', 'definitions')
            ->assertSet('subTab', '');
    }

    /**
     * The default is the first PERMITTED tab, not simply the first tab. An admin
     * who may not see Definitions must land on the first tab they CAN see rather
     * than bounce off one they cannot — otherwise the flip to a Definitions-first
     * IA would have stranded every settings-only admin.
     */
    public function test_the_default_tab_is_the_first_tab_the_admin_may_actually_see(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(MedicinesPage::class)
            ->assertSet('tab', 'settings');

        $this->actingAsAdminWithPermissions(['medicines.moderate']);

        Livewire::test(MedicinesPage::class)
            ->assertSet('tab', 'brands');
    }

    public function test_definitions_is_the_first_tab_in_the_ia(): void
    {
        $this->assertSame(
            'definitions',
            array_key_first(MedicinesPage::TABS),
            'Definitions must be the FIRST tab — the default landing clamp reads TABS in declaration order.',
        );
    }

    /** @dataProvider tabProvider */
    public function test_switch_to_valid_tab(string $tab, string $expectedSubTab): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage', 'medicines.moderate', 'medicines.settings']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', $tab)
            ->assertSet('tab', $tab)
            ->assertSet('subTab', $expectedSubTab);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function tabProvider(): array
    {
        return [
            'definitions tab' => ['definitions', ''],
            // GENERICS → About is not vapour: it falls back to the module
            // overview, so it stays the default.
            'generics tab' => ['generics', 'about'],
            // BRANDS → About IS vapour (Track B never shipped
            // admin.medicines.about-brands), so the default skips it and lands on
            // the brand list. This is the T5 regression: it used to be 'about',
            // which rendered a "coming soon" box where the medicine list belongs.
            'brands tab' => ['brands', 'brands'],
            'settings tab' => ['settings', ''],
        ];
    }

    public function test_invalid_tab_is_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'nonexistent')
            ->assertSet('tab', 'definitions');
    }

    /** @dataProvider subTabProvider */
    public function test_sub_tabs_render_their_component_or_placeholder(string $tab, string $subTab, string $marker): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage', 'medicines.moderate']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', $tab)
            ->call('setSubTab', $subTab)
            ->assertSet('subTab', $subTab)
            ->assertSeeHtml($marker);
    }

    /**
     * Marker is `data-med-panel` (the component that filled the slot, or the
     * legacy fallback) for slots that exist today, and `data-med-placeholder`
     * for the Wave-1 slots whose component has not shipped yet. Both are stable
     * across initial AND subsequent renders — Livewire does not echo child keys
     * on a subsequent render, so asserting on the key would be a false green.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function subTabProvider(): array
    {
        return [
            // Generics — About falls back to the module overview until Track B lands.
            'generics/about' => ['generics', 'about', 'data-med-panel="fallback:overview"'],
            'generics/generics' => ['generics', 'generics', 'data-med-panel="admin.medicines.generic-table"'],
            'generics/classification' => ['generics', 'classification', 'data-med-panel="fallback:classification"'],
            'generics/indications' => ['generics', 'indications', 'data-med-panel="admin.medicines.indication-table"'],
            'generics/pregnancy' => ['generics', 'pregnancy', 'data-med-placeholder="admin.medicines.pregnancy-table"'],

            'brands/about' => ['brands', 'about', 'data-med-placeholder="admin.medicines.about-brands"'],
            'brands/brands' => ['brands', 'brands', 'data-med-panel="admin.medicines.medicine-table"'],
            'brands/companies' => ['brands', 'companies', 'data-med-panel="admin.medicines.company-table"'],
            // Units & Tiers falls back to the shipped UnitTable until Track C
            // lands the combined panel — same mechanism as generics/classification.
            'brands/units' => ['brands', 'units', 'data-med-panel="fallback:units"'],
            // Wave 4 shipped both moderation components, so these two slots flip
            // from `data-med-placeholder` to a real `data-med-panel`. The change
            // of marker IS the assertion that the queue is no longer vapour.
            'brands/submissions' => ['brands', 'submissions', 'data-med-panel="admin.medicines.submissions-queue"'],
            'brands/claims' => ['brands', 'claims', 'data-med-panel="admin.medicines.claims-table"'],
        ];
    }

    public function test_moderation_sub_tabs_require_moderate_permission(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // setSubTab() is a whitelist: a sub-tab the admin may not see simply
        // fails the in_array() check and is NOT assigned, so `subTab` keeps
        // whatever switchTab() last normalised it to — which is now the brand
        // list rather than the never-shipped About placeholder. Nothing
        // "clamps back"; the refused write never lands.
        Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'brands')
            ->call('setSubTab', 'submissions')
            ->assertSet('subTab', 'brands')
            ->call('setSubTab', 'claims')
            ->assertSet('subTab', 'brands');
    }

    /**
     * T5 REGRESSION — "unable to see the medicine list in medicines modules".
     *
     * BRANDS must OPEN on the brand list, not merely be able to reach it. The
     * assertion deliberately pins markers that ONLY medicine-table.blade.php
     * renders (its company/generic filter selects and its empty state) rather
     * than "some HTML came back" or even `data-med-panel` alone — a placeholder
     * carries a `data-med-*` attribute too, and asserting that the page rendered
     * is exactly how this bug stayed green.
     */
    public function test_brands_opens_on_the_brand_list_not_a_placeholder(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'brands')
            ->assertSet('subTab', 'brands')
            ->assertSeeHtml('data-med-panel="admin.medicines.medicine-table"')
            // Brand-list-specific: these three lang strings live in
            // medicine-table.blade.php and nowhere else in resources/views.
            ->assertSee(__('medicines.all_companies'))
            ->assertSee(__('medicines.all_generics'))
            ->assertSee(__('medicines.no_medicines_found'))
            // …and the placeholder must be gone, internal component name included.
            ->assertDontSeeHtml('data-med-placeholder')
            ->assertDontSee('admin.medicines.about-brands');
    }

    /**
     * Landing on BRANDS must not depend on the URL carrying `subTab`. mount()
     * takes a different path to normaliseSubTab() than switchTab() does.
     */
    public function test_mounting_straight_onto_brands_also_opens_the_brand_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class, ['tab' => 'brands'])
            ->assertSet('tab', 'brands')
            ->assertSet('subTab', 'brands')
            ->assertSeeHtml('data-med-panel="admin.medicines.medicine-table"');
    }

    /**
     * T8 REGRESSION — "inside brands in units & tiers, I am unable to add units
     * or there is no any add option".
     *
     * The slot pointed at the unbuilt `units-tiers-panel`, so it rendered a
     * placeholder — and it is the ONLY admin surface that links to
     * admin.medicines.units.create, so "add a unit" was unreachable even though
     * UnitTable, UnitForm and both routes shipped in Wave 1. Asserting the panel
     * marker alone would not have caught it: the assertion that matters is that
     * the CREATE link is on the page.
     */
    public function test_units_and_tiers_renders_the_unit_table_with_a_working_add_action(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'brands')
            ->call('setSubTab', 'units')
            ->assertSet('subTab', 'units')
            ->assertSeeHtml('data-med-panel="fallback:units"')
            // The add action, which is what the owner could not find.
            ->assertSeeHtml('href="'.route('admin.medicines.units.create').'"')
            ->assertSee('New Unit')
            ->assertDontSeeHtml('data-med-placeholder');
    }

    /**
     * The skip governs the DEFAULT only. A placeholder sub-tab the admin
     * explicitly clicked still opens — its button is visible, and silently
     * refusing the click would be a worse bug than the placeholder.
     */
    public function test_an_explicitly_chosen_placeholder_sub_tab_is_still_honoured(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'brands')
            ->call('setSubTab', 'about')
            ->assertSet('subTab', 'about')
            ->assertSeeHtml('data-med-placeholder="admin.medicines.about-brands"');
    }

    public function test_settings_tab_requires_settings_permission(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'settings')
            ->assertSet('tab', 'definitions');
    }

    public function test_definitions_tab_requires_the_manage_permission(): void
    {
        // A moderate-only admin may not see Definitions at all: switching to it
        // is refused and they stay on the tab they are entitled to.
        $this->actingAsAdminWithPermissions(['medicines.moderate']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'definitions')
            ->assertSet('tab', 'brands')
            ->assertDontSeeHtml('data-med-tab="definitions"');
    }

    public function test_the_definitions_tab_renders_its_component(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class)
            ->assertSet('tab', 'definitions')
            ->assertSeeHtml('data-med-panel="admin.medicines.definition-table"');
    }

    public function test_settings_tab_is_reachable_with_the_settings_permission(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage', 'medicines.settings']);

        Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'settings')
            ->assertSet('tab', 'settings')
            ->assertSet('subTab', '')
            ->assertSeeHtml('data-med-panel="admin.medicines.settings-panel"');
    }

    public function test_settings_only_admin_lands_on_the_settings_tab_and_sees_nothing_else(): void
    {
        // The route now admits any medicines.* permission (see
        // Tests\Feature\Admin\Medicines\MedicinesPageAccessTest); the component
        // is what narrows the IA down to the one tab this admin may use.
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        $component = Livewire::test(MedicinesPage::class);

        $this->assertSame(['settings'], $component->instance()->allowedTabs());

        $component
            ->assertSet('tab', 'settings')
            ->assertSet('subTab', '')
            ->assertSeeHtml('data-med-panel="admin.medicines.settings-panel"')
            ->assertDontSeeHtml('data-med-tab="definitions"')
            ->assertDontSeeHtml('data-med-tab="generics"')
            ->assertDontSeeHtml('data-med-tab="brands"');
    }

    /**
     * PRIVILEGE ESCALATION REGRESSION.
     *
     * `$tab`/`$subTab` are public Livewire properties, so the browser can write
     * them straight to /livewire/update without ever calling switchTab()/
     * setSubTab(). The child components (GenericTable, MedicineTable,
     * CompanyTable, SystemicTable, IndicationTable) are reached through a route
     * whose middleware admits any `medicines.*`, so moderate/settings admins can
     * reach their own tabs.
     *
     * So the clamp in render() is the ONLY thing standing between a settings-only
     * admin and a live Livewire handle on the manage-only tables. Each case below
     * is a real escalation if the clamp is ever removed.
     *
     * @dataProvider tamperProvider
     *
     * @param  list<string>  $permissions
     */
    public function test_tampering_with_the_tab_properties_cannot_reach_a_forbidden_panel(
        array $permissions,
        string $tab,
        string $subTab,
        string $forbiddenComponent,
    ): void {
        $this->actingAsAdminWithPermissions($permissions);

        $html = Livewire::test(MedicinesPage::class)
            ->set('tab', $tab)
            ->set('subTab', $subTab)
            ->html();

        $this->assertStringNotContainsString(
            'data-med-panel="'.$forbiddenComponent.'"',
            $html,
            'ESCALATION: ['.implode('+', $permissions).'] rendered '.$forbiddenComponent.' by tampering with $tab/$subTab.',
        );
    }

    /**
     * @return array<string, array{0: list<string>, 1: string, 2: string, 3: string}>
     */
    public static function tamperProvider(): array
    {
        return [
            // DefinitionTable is a WRITE surface (add/edit/translate the public
            // glossary), so a non-manage admin reaching it by tampering is a real
            // escalation, not just an unauthorized read.
            'settings-only → definition table' => [['medicines.settings'], 'definitions', '', 'admin.medicines.definition-table'],
            'moderate-only → definition table' => [['medicines.moderate'], 'definitions', '', 'admin.medicines.definition-table'],
            'settings-only → brands table' => [['medicines.settings'], 'brands', 'brands', 'admin.medicines.medicine-table'],
            'settings-only → generics table' => [['medicines.settings'], 'generics', 'generics', 'admin.medicines.generic-table'],
            'settings-only → companies' => [['medicines.settings'], 'brands', 'companies', 'admin.medicines.company-table'],
            'moderate-only → generics table' => [['medicines.moderate'], 'generics', 'generics', 'admin.medicines.generic-table'],
            'manage-only → settings panel' => [['medicines.manage'], 'settings', '', 'admin.medicines.settings-panel'],
        ];
    }

    public function test_tampering_cannot_reach_the_classification_fallback_or_the_moderation_slots(): void
    {
        // The fallback panels are rendered by the shell itself, not by a child
        // component, so they need their own regression case. `medicines.settings`
        // is the non-manage permission here (it was `medicines.import`, which
        // Wave 1B deleted — a control asserting against a permission nobody can
        // hold proves nothing).
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        $html = Livewire::test(MedicinesPage::class)
            ->set('tab', 'generics')
            ->set('subTab', 'classification')
            ->html();

        $this->assertStringNotContainsString('fallback:classification', $html);
        $this->assertStringNotContainsString('med-classification-systemics', $html);

        // manage-only must not be handed the moderation queue slot either.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $html = Livewire::test(MedicinesPage::class)
            ->set('tab', 'brands')
            ->set('subTab', 'submissions')
            ->html();

        $this->assertStringNotContainsString('admin.medicines.submissions-queue', $html);
    }

    /**
     * QuickAddMedicine is rendered by the shell's HEADER, not into a panel, so
     * the `data-med-panel` cases above structurally cannot see it. It CREATES
     * medicines — a settings-only admin reaching it is a write, not just a read.
     */
    public function test_tampering_cannot_reach_the_quick_add_medicine_creator(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        $html = Livewire::test(MedicinesPage::class)
            ->set('tab', 'brands')
            ->set('subTab', 'brands')
            ->html();

        $this->assertStringNotContainsString(
            'med-quick-add',
            $html,
            'ESCALATION: settings-only admin reached QuickAddMedicine — they can create medicines.',
        );
        $this->assertStringNotContainsString('quick-add-medicine', $html);
    }

    public function test_a_tampered_tab_is_clamped_back_to_an_allowed_one(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(MedicinesPage::class)
            ->set('tab', 'brands')
            ->assertSet('tab', 'settings')
            ->set('subTab', 'brands')
            ->assertSet('subTab', '');
    }

    /** @dataProvider legacyTabProvider */
    public function test_legacy_tab_names_still_resolve(string $legacy, string $tab, string $subTab): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class, ['tab' => $legacy])
            ->assertSet('tab', $tab)
            ->assertSet('subTab', $subTab);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function legacyTabProvider(): array
    {
        return [
            'overview' => ['overview', 'generics', 'about'],
            'medicines' => ['medicines', 'brands', 'brands'],
            'companies' => ['companies', 'brands', 'companies'],
            'classification' => ['classification', 'generics', 'classification'],
            'indications' => ['indications', 'generics', 'indications'],
            'lookups' => ['lookups', 'brands', 'units'],
        ];
    }

    /**
     * WAVE 1B — `import` is NOT a legacy alias any more.
     *
     * It used to map onto the Generics → Import sub-tab. That sub-tab is gone, so
     * keeping the alias would have silently clamped the caller onto some other
     * tab — i.e. kept advertising a deleted feature's URL as if it still worked.
     * The alias is removed and the route regex no longer matches `import`, so the
     * URL 404s honestly (see MedicinesPageAccessTest).
     */
    public function test_import_is_no_longer_a_legacy_tab_alias(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class, ['tab' => 'import'])
            ->assertSet('tab', 'definitions')
            ->assertSet('subTab', '');
    }

    public function test_route_regex_whitelists_every_tab_name(): void
    {
        $route = collect(app('router')->getRoutes()->getRoutes())
            ->first(fn ($r) => $r->getName() === 'admin.medicines.index');

        $this->assertNotNull($route, 'admin.medicines.index route is missing.');

        $regex = $route->wheres['tab'] ?? '';

        foreach (array_keys(MedicinesPage::TABS) as $tab) {
            $this->assertMatchesRegularExpression(
                '/^('.$regex.')$/',
                $tab,
                "Tab [$tab] is not whitelisted by the {tab?} route regex — it would 404.",
            );
        }
    }

    public function test_admin_without_any_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new MedicinesPage;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_mount_with_tab_query_param_initialises_correct_tab(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicinesPage::class, ['tab' => 'brands'])
            ->assertSet('tab', 'brands');
    }

    /**
     * Header-dedup regression guard (carried from the pre-v2 suite, adapted to the
     * v2 IA). In v2 the company list lives at Brands → Companies, and the SHELL
     * owns the module header + the "New Company" action; the embedded
     * `company-table` view must not re-draw either.
     *
     * The module header now renders twice — once for the mobile segmented header,
     * once for the desktop `<h1>` (the same responsive layout every v2 panel uses),
     * so the guarantee is "the shell provides it and the inner view adds none",
     * not "it appears exactly once". The three original dedup checks are unchanged:
     * exactly one "New Company" action, and the old inner "Companies — Medicines"
     * sub-view header is gone.
     */
    public function test_companies_tab_renders_single_header_and_action(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $html = Livewire::test(MedicinesPage::class)
            ->call('switchTab', 'brands')
            ->call('setSubTab', 'companies')
            ->assertSet('tab', 'brands')
            ->assertSet('subTab', 'companies')
            ->assertSeeHtml('data-med-panel="admin.medicines.company-table"')
            ->html();

        // The shell owns the module header (mobile + desktop = 2); the inner
        // company view adds none. A regression that re-drew an inner header would
        // push this to 3, and one that stripped the shell header to 1.
        $this->assertSame(2, substr_count($html, 'Medicines Module'));

        // Exactly one "New Company" action, provided by the shell.
        $this->assertSame(1, substr_count($html, 'New Company'));

        // The old inner sub-view header must stay gone (deduped against the shell).
        $this->assertStringNotContainsString('Companies — Medicines', $html);
        $this->assertStringNotContainsString('Companies &mdash; Medicines', $html);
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
