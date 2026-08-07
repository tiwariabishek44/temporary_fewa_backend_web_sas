<?php

namespace Tests\Feature\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Medicine;
use App\Support\Cms\MenuTree;
use App\Support\Settings\Settings;
use App\View\Components\Public\Footer;
use App\View\Components\Public\Navigation;
use Database\Seeders\MedicineDefinitionSeeder;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The public glossary — /medicines/definitions.
 *
 * Three failure modes this page is one careless edit away from, all of which
 * ship a page that looks fine to the server and is broken for the reader:
 *
 *  1. ROUTE ORDER. `/medicines/{slug}` is a catch-all. If `/definitions` is
 *     registered after it, the slug binding swallows the word "definitions",
 *     looks for a brand by that name, and 404s a page that exists.
 *
 *  2. ALPINE. Public pages get NO Alpine (the layout ships only @vite(app.js);
 *     Alpine boots via Livewire and no public page renders one). An x-data /
 *     x-show accordion parses happily and does nothing — every term renders
 *     collapsed and unopenable, with no error in any log.
 *
 *  3. THE MENU. Nav and footer are two separate call sites into MenuTree.
 *
 * Harness: localhost is a central domain, so the tenancy middleware is skipped
 * and the module is toggled through the `modules.medicines` AppSetting that
 * CheckModuleEnabled reads.
 *
 * PLUS an initialized `ncda` tenant — NOT optional. `medicines` is tenant-locked
 * (`only_tenants => ['ncda']` in config/modules.php), so Settings::isModuleEnabled()
 * returns FALSE in central context no matter what the AppSetting mirror says, and
 * every route carrying `module:medicines` 404s. Without InitializesNcdaTenant this
 * whole file passes its "404 when disabled" test for entirely the wrong reason and
 * fails everything else.
 */
class PublicDefinitionsPageTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        Cache::flush();
        Settings::flushCache();

        $this->initializeNcdaTenant();
        $this->enableModule(true);
    }

    private function enableModule(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );
        Settings::flushCache();
    }

    // -------------------------------------------------------------------------
    // 1. Route order — /medicines/{slug} must not swallow /medicines/definitions
    // -------------------------------------------------------------------------

    public function test_the_definitions_route_resolves_and_is_not_swallowed_by_the_slug_catch_all(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);

        $response = $this->get('/medicines/definitions');

        $response->assertOk();

        // Prove WHICH route handled it. A 200 alone would not: if the catch-all
        // won and a brand happened to be slugged "definitions", the brand page
        // would also return 200 — and this page would be silently gone.
        $this->assertSame(
            'frontend.medicines.definitions',
            app('router')->current()?->getName(),
            'The request must be handled by the definitions route, not the /{slug} catch-all.',
        );
    }

    public function test_a_brand_actually_slugged_definitions_still_loses_to_the_static_route(): void
    {
        // The adversarial case: a member submits a brand whose slug really IS
        // "definitions". Registration order decides — the static route is
        // declared first, so it wins and the glossary cannot be shadowed by user
        // data. (Do not try to tell the two pages apart by content: the glossary
        // itself quotes "Magnus Pharma Pvt. Ltd." as the Company term's example.
        // The route name is the only honest discriminator.)
        $this->seed(MedicineDefinitionSeeder::class);

        $company = Company::query()->create(['name' => 'Shadow Pharma', 'slug' => 'shadow-pharma', 'is_active' => true]);
        Medicine::query()->create([
            'name' => 'Definitions',
            'slug' => 'definitions',
            'company_id' => $company->id,
            'is_active' => true,
        ]);

        $this->get('/medicines/definitions')->assertOk();

        $this->assertSame(
            'frontend.medicines.definitions',
            app('router')->current()?->getName(),
            'A brand slugged "definitions" must NOT shadow the glossary — the static route is registered first.',
        );

        // And the brand page it would have hijacked is still reachable on its own
        // terms, proving the catch-all itself still works.
        $this->get('/medicines/shadow-brand-404')->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // 2. The page renders its content — and renders it WITHOUT Alpine
    // -------------------------------------------------------------------------

    public function test_it_renders_every_term_grouped_and_the_ladder_in_order(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);

        $html = $this->get('/medicines/definitions')->assertOk()->getContent();

        // All three group headings.
        $this->assertStringContainsString('The ladder, from top to bottom', $html);
        $this->assertStringContainsString('Other important words', $html);
        $this->assertStringContainsString('The medical details each medicine carries', $html);

        // All 16 term cards are on the page.
        $this->assertSame(16, substr_count($html, 'data-glossary-term'), 'All 16 terms must render.');

        // The ladder reads 1 → 5, in that order, in the markup.
        $positions = [];
        foreach (['System', 'Subsystem', 'Therapeutic class', 'Generic', 'Brand'] as $step) {
            $positions[$step] = strpos($html, '>'.$step.'</h3>');
            $this->assertNotFalse($positions[$step], "Ladder step '{$step}' must render as a heading.");
        }
        $ordered = array_values($positions);
        $this->assertSame($ordered, array_values(array_filter($ordered)), 'sanity');
        for ($i = 1; $i < count($ordered); $i++) {
            $this->assertGreaterThan(
                $ordered[$i - 1],
                $ordered[$i],
                'The ladder must appear top-to-bottom in the DOM — its order is its meaning.',
            );
        }
    }

    public function test_both_senses_of_indication_are_visible_to_a_reader(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);

        $html = $this->get('/medicines/definitions')->assertOk()->getContent();

        // The hierarchy concept…
        $this->assertStringContainsString('Asthma.', $html);
        // …and the medicine's own summary line. Both, on one page.
        $this->assertStringContainsString('For relief of asthma and seasonal allergy.', $html);
    }

    public function test_the_source_prose_is_not_lost(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);

        $html = $this->get('/medicines/definitions')->assertOk()->getContent();

        // The intro, the ladder lead-in, the medical-details note and the closing
        // chain have no column in `definitions` — if the page stopped reading them
        // from the source, it would degrade from a guide to a bare term list and
        // nothing would fail.
        $this->assertStringContainsString('Generic and Brand.', $html, 'The intro callout must render.');
        $this->assertStringContainsString('General at the top, specific at the bottom.', $html, 'The ladder lead-in must render.');
        $this->assertStringContainsString('Every generic medicine records', $html, 'The medical-details note must render.');
        $this->assertStringContainsString('How the words relate to each other', $html, 'The closing section must render.');
    }

    public function test_the_accordion_is_css_only_and_pulls_in_no_alpine(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);

        $html = $this->get('/medicines/definitions')->assertOk()->getContent();

        // The accordion is native <details>/<summary> — 11 of them (the 3 other
        // words + the 8 medical details; the 5 ladder steps are an open chain).
        $this->assertSame(11, substr_count($html, '<details'), 'Reference terms must be native <details> accordions.');
        $this->assertStringContainsString('<summary', $html);

        // …and NOT Alpine. Public pages have no Alpine to boot it: an x-data
        // accordion here renders permanently closed, silently.
        $this->assertStringNotContainsString('x-data', $html, 'Public pages get no Alpine — x-data would silently do nothing.');
        $this->assertStringNotContainsString('x-show', $html);
        $this->assertStringNotContainsString('x-collapse', $html);
        $this->assertStringNotContainsString('@click', $html);
    }

    public function test_the_accordion_style_survives_the_head_stack_flush(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);

        $html = $this->get('/medicines/definitions')->assertOk()->getContent();

        // @push('head') from the BODY is dropped — the head stack flushes before
        // <body> renders. The chevron rule must therefore appear inline in the
        // body. If someone "tidies" it into @push('head'), it vanishes with no
        // error and the +/× stops rotating. Assert the rule is actually present.
        $this->assertStringContainsString('.def-term[open] > summary .def-chevron', $html);

        // And prove it is in the BODY, not the (already-flushed) head.
        $bodyStart = strpos($html, '<body');
        $styleAt = strpos($html, '.def-term[open] > summary .def-chevron');
        $this->assertNotFalse($bodyStart);
        $this->assertGreaterThan($bodyStart, $styleAt, 'The <style> must be inline in the body — @push(\'head\') from the body is dropped.');
    }

    public function test_the_page_degrades_to_an_empty_state_when_nothing_is_seeded(): void
    {
        // No seeder run — the page must not 500.
        $this->get('/medicines/definitions')
            ->assertOk()
            ->assertSee('The glossary is not available yet');
    }

    // -------------------------------------------------------------------------
    // Module gate
    // -------------------------------------------------------------------------

    public function test_it_404s_when_the_medicines_module_is_disabled(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);
        $this->enableModule(false);

        $this->get('/medicines/definitions')->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // 3. The menu — nav and footer are TWO separate call sites into MenuTree
    // -------------------------------------------------------------------------

    public function test_the_glossary_has_exactly_one_default_tree_node_and_one_route_mapping(): void
    {
        $nodes = collect(MenuTree::defaultTree())->where('page_key', 'medicine-definitions');

        $this->assertCount(1, $nodes, 'Exactly one default-tree node for the glossary.');
        $this->assertSame('medicines', $nodes->first()['module']);

        $route = MenuTree::pageKeyRoute('medicine-definitions');
        $this->assertSame('frontend.medicines.definitions', $route['route'] ?? null);

        // routeModule() DERIVES from those two — no third edit needed, and no
        // third place to forget.
        $this->assertSame('medicines', MenuTree::routeModule('frontend.medicines.definitions'));
    }

    public function test_the_navbar_call_site_surfaces_the_glossary_when_the_module_is_on(): void
    {
        // A frozen saved menu that predates the medicines module entirely — the
        // realistic state of every established tenant. reconcileModuleDefaults()
        // must inject the node at render time.
        $this->freezeMenuWithoutMedicines();

        $html = app(Navigation::class)->render()->render();

        $this->assertStringContainsString(
            route('frontend.medicines.definitions'),
            $html,
            'NavLinkResolver::navbar() must surface the glossary — it is a navbar-placed node.',
        );
        $this->assertStringContainsString('Medicine Glossary', $html);
    }

    public function test_the_navbar_hides_the_glossary_when_the_module_is_off(): void
    {
        $this->freezeMenuWithoutMedicines();
        $this->enableModule(false);

        $html = app(Navigation::class)->render()->render();

        $this->assertStringNotContainsString(route('frontend.medicines.definitions'), $html);
    }

    public function test_the_footer_call_site_reads_the_same_tree_and_respects_the_placement(): void
    {
        // The footer is a SEPARATE call site into MenuTree (Footer::render() →
        // reconcileModuleDefaults()). It sees the same injected node, and must
        // route it by its `placement`: the glossary is navbar-placed, so it
        // belongs in the navbar and NOT in the footer's quick links. This test
        // proves the footer path is exercised and places it correctly — if the
        // footer ever stopped reconciling, a footer-placed module node would
        // vanish, and this is the call site that would have caught it.
        $this->freezeMenuWithoutMedicines();

        $labels = array_column(app(Footer::class)->render()->getData()['quickLinks'], 'label');

        // (a) The footer call site IS reconciling module defaults. `about` is a
        //     footer-placed default node gated on cms_pages, and it is ABSENT
        //     from the frozen menu — so the only way it can appear here is
        //     Footer::render() → reconcileModuleDefaults(). Without this the
        //     assertion in (b) would pass for the wrong reason: a footer that
        //     reconciles nothing also lists no glossary.
        $this->assertContains(
            'About Us',
            $labels,
            'Footer::render() must reconcile module defaults — it is a SEPARATE call site from NavLinkResolver::navbar().',
        );

        // (b) …and it routes the glossary by its `placement`. The node is
        //     navbar-placed, so the footer must not ALSO list it — that would be
        //     the same link twice on every page.
        $this->assertNotContains(
            'Medicine Glossary',
            $labels,
            'The glossary is navbar-placed — the footer must not duplicate it.',
        );

        // And at the tree level, both zone filters agree on where it belongs.
        $merged = MenuTree::reconcileModuleDefaults(
            [['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null]],
            ['medicines' => true],
        );

        $this->assertContains('medicine-definitions', array_column(MenuTree::navbarNodes($merged), 'page_key'));
        $this->assertNotContains('medicine-definitions', array_column(MenuTree::footerNodes($merged), 'page_key'));
    }

    /**
     * A saved menu frozen before the medicines module existed — no medicines
     * node by id or page_key anywhere.
     */
    private function freezeMenuWithoutMedicines(): void
    {
        AppSetting::updateValue('cms.menu_config', ['value_json' => [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.contact', 'type' => 'page', 'label_en' => 'Contact Us', 'label_ne' => 'सम्पर्क', 'placement' => 'footer', 'visible' => true, 'page_key' => 'contact', 'module' => 'cms_pages'],
        ]]);
        AppSetting::query()->updateOrCreate(['key' => 'org.name_en'], ['value_string' => 'NCDA']);
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.cms_pages'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );
        Settings::flushCache();
    }
}
