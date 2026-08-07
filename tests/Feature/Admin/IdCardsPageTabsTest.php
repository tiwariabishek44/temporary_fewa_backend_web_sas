<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\IdCards\IdCardsPage;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\IdCardTemplate;
use App\Models\Permission;
use App\Support\Navigation\AdminNavBuilder;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * /admin/id-cards — the Design tab is GONE.
 *
 * ID-card design is assigned centrally by the platform superadmin, and the
 * migration 2026_07_12_000002_revoke_id_cards_design_from_tenant_roles revokes
 * `id_cards.design` from every tenant role. Two consequences this suite locks in:
 *
 *  - The page has exactly TWO tabs (Generator + Generated Cards), it is gated on
 *    id_cards.generate ALONE, and BOTH doors into $tab — the route param and the
 *    #[Url] query string — clamp a retired/unknown tab back to the generator
 *    rather than blank-rendering an @if chain that matches nothing.
 *  - The SIDEBAR entry is gated on id_cards.generate (it was gated on
 *    id_cards.design — a permission no tenant admin holds any more, so the nav
 *    item was invisible to everyone and the page was URL-only).
 */
class IdCardsPageTabsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        Settings::flushCache();

        parent::tearDown();
    }

    /**
     * @param  list<string>  $abilities
     */
    private function admin(array $abilities = ['id_cards.generate']): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        foreach ($abilities as $ability) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $ability],
                ['display_name' => $ability, 'group' => 'id_cards'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $admin;
    }

    private function template(): IdCardTemplate
    {
        return IdCardTemplate::factory()->create([
            'name' => 'Standard Card',
            'preset_key' => 'vertical-standard',
            'layout_key' => 'vertical-standard',
            'is_default' => true,
            'width' => 638,
            'height' => 1012,
        ]);
    }

    // --- Tabs ---------------------------------------------------------------

    public function test_the_page_defaults_to_the_generator_tab(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardsPage::class)
            ->assertOk()
            ->assertSet('tab', 'generate');
    }

    public function test_only_the_generator_and_generated_tabs_are_offered(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardsPage::class)
            ->assertOk()
            ->assertSee('ID Card Generator')
            ->assertSee('Generated Cards')
            // The retired Design tab: no tab strip button, no segmented-control
            // segment, and no dispatch of the (deleted) designer component.
            ->assertDontSee('ID Card Design')
            ->assertDontSeeHtml("switchTab('design')")
            ->assertDontSeeHtml('id-card-designer');
    }

    public function test_the_issued_tab_still_resolves(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardsPage::class, ['tab' => 'issued'])
            ->assertOk()
            ->assertSet('tab', 'issued');
    }

    // --- Both doors into $tab clamp the retired `design` value ---------------

    public function test_a_legacy_design_route_param_falls_back_to_the_generator(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardsPage::class, ['tab' => 'design'])
            ->assertOk()
            ->assertSet('tab', 'generate')
            ->assertSee('ID Card Generator');
    }

    /**
     * The OTHER door: Livewire's #[Url] binding writes the query-string value onto
     * $tab BEFORE mount() runs, so `?tab=design` never passes through the route-param
     * branch. Without the post-hoc clamp it would blank-render.
     */
    public function test_a_legacy_design_query_string_falls_back_to_the_generator(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->withQueryParams(['tab' => 'design'])
            ->test(IdCardsPage::class)
            ->assertOk()
            ->assertSet('tab', 'generate')
            ->assertSee('ID Card Generator');
    }

    public function test_an_unknown_tab_falls_back_to_the_generator(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardsPage::class, ['tab' => 'nonsense'])
            ->assertOk()
            ->assertSet('tab', 'generate');
    }

    public function test_switch_tab_rejects_the_retired_design_tab(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardsPage::class)
            ->call('switchTab', 'issued')
            ->assertSet('tab', 'issued')
            ->call('switchTab', 'design')
            // Ignored — the tab does not move.
            ->assertSet('tab', 'issued');
    }

    // --- Permission gating --------------------------------------------------

    public function test_design_permission_alone_no_longer_authorizes_the_page(): void
    {
        // The page used to accept id_cards.design OR id_cards.generate. Design is a
        // superadmin-only concern now, so it must not be a key to this page.
        $admin = $this->admin(['id_cards.design']);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardsPage::class)
            ->assertForbidden();
    }

    public function test_an_admin_without_generate_is_forbidden(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardsPage::class)
            ->assertForbidden();
    }

    // --- HTTP smoke (Livewire::test renders only the component fragment, so the
    // full-page/layout path is exercised here) -------------------------------

    public function test_the_legacy_design_url_lands_on_the_generator_and_never_404s(): void
    {
        $this->template();

        // Passes whether /admin/id-cards/design is served by an explicit redirect
        // route or by the /admin/id-cards/{tab?} catch-all + the mount() clamp.
        $this->actingAs($this->admin(), 'admin')
            ->followingRedirects()
            ->get('/admin/id-cards/design')
            ->assertOk()
            ->assertSee('ID Card Generator')
            ->assertDontSee('ID Card Design');
    }

    public function test_the_id_cards_page_renders_two_tabs_over_http(): void
    {
        $this->template();

        $this->actingAs($this->admin(), 'admin')
            ->get('/admin/id-cards')
            ->assertOk()
            ->assertSee('ID Card Generator')
            ->assertSee('Generated Cards')
            ->assertDontSee('ID Card Design');
    }

    // --- The sidebar entry (the nav-permission bug) --------------------------

    public function test_the_sidebar_entry_is_gated_on_generate_not_the_revoked_design_permission(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.id_cards'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );
        Settings::flushCache();

        $admin = $this->admin(['id_cards.generate']);

        session()->start();
        $this->actingAs($admin, 'admin');

        $route = (new \Illuminate\Routing\Route(['GET'], '/admin', fn () => ''))->name('admin.dashboard');
        $route->bind(request());
        request()->setRouteResolver(fn () => $route);

        $data = AdminNavBuilder::build();

        $item = collect($data['adminNavGroups'])
            ->flatMap(fn (array $group) => $group['items'])
            ->firstWhere('route', 'admin.id-cards.index');

        $this->assertNotNull(
            $item,
            'The ID Cards sidebar entry must be visible to an admin holding id_cards.generate — '
            .'gating it on id_cards.design hid it from EVERY tenant admin (the permission is revoked fleet-wide).'
        );

        $this->assertSame('id_cards.generate', $item['permission']);
    }
}
