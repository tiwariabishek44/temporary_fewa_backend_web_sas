<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use App\View\Components\Public\Footer;
use App\View\Components\Public\Navigation;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Fix C — auto-inject newly-enabled module default-tree nodes into a tenant's
 * EFFECTIVE public menu at render time.
 *
 * Established tenants carry a FROZEN saved `cms.menu_config` that predates a
 * later-added module's default node (e.g. `legal`). Even with the module
 * enabled, the node never appears because `MenuTree::fromConfig()` returns the
 * saved tree verbatim. The reconcile step merges in any `defaultTree()` node
 * whose `module` is enabled AND whose id/page_key is absent from the saved
 * config — a genuinely NEW addition, not a resurrection of something the user
 * deleted (see the documented tradeoff in MenuTree::reconcileModuleDefaults()).
 *
 * Mirrors PublicNavDiscoveryTest's harness: render the Navigation / Footer view
 * components directly and inspect output, driving module state via
 * `app_settings.modules.*` rows (exactly what Settings::enabledModules() reads).
 * No tenant context / no $tenant->run() needed.
 */
class PublicNavModuleReconcileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Settings::flushCache();
        Theme::clear();
        AppSetting::query()->updateOrCreate(['key' => 'org.name_en'], ['value_string' => 'Fewa OMS']);
    }

    private function setModules(array $state): void
    {
        foreach ($state as $key => $enabled) {
            AppSetting::query()->updateOrCreate(
                ['key' => "modules.{$key}"],
                ['value_bool' => $enabled],
            );
        }
        Settings::flushCache();
    }

    /**
     * A frozen saved menu (new-format) that predates the legal node — it has
     * home + news in the navbar but NO legal item. This is the established
     * tenant's persisted config.
     */
    private function seedFrozenMenuWithoutLegal(): void
    {
        AppSetting::updateValue('cms.menu_config', ['value_json' => [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => 'समाचार', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
        ]]);
        Settings::flushCache();
    }

    private function renderNavigation(): string
    {
        return app(Navigation::class)->render()->render();
    }

    public function test_legal_link_injected_into_frozen_menu_when_module_enabled(): void
    {
        $this->seedFrozenMenuWithoutLegal();
        $this->setModules([
            'cms_pages' => true,
            'legal_documents' => true,
        ]);

        $html = $this->renderNavigation();

        // The legal node (label "Legal", route public.legal) must now appear …
        $this->assertStringContainsString(route('public.legal'), $html, 'Legal link must be injected when legal_documents is enabled.');
        // … alongside the pre-existing frozen items.
        $this->assertStringContainsString(route('public.home'), $html);
        $this->assertStringContainsString(route('public.news'), $html);
    }

    public function test_legal_link_absent_when_module_disabled(): void
    {
        $this->seedFrozenMenuWithoutLegal();
        $this->setModules([
            'cms_pages' => true,
            'legal_documents' => false,
        ]);

        $html = $this->renderNavigation();

        $this->assertStringNotContainsString(route('public.legal'), $html, 'Legal link must NOT appear when legal_documents is disabled.');
    }

    public function test_reconcile_does_not_duplicate_legal_when_already_present(): void
    {
        // Saved menu already contains the legal node — reconcile must not add a
        // second copy.
        AppSetting::updateValue('cms.menu_config', ['value_json' => [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.legal', 'type' => 'page', 'label_en' => 'Legal', 'label_ne' => 'कानूनी', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'legal', 'module' => 'legal_documents'],
        ]]);
        Settings::flushCache();

        $this->setModules([
            'cms_pages' => true,
            'legal_documents' => true,
        ]);

        $nav = app(Navigation::class)->render();
        $navLinks = $nav->getData()['navLinks'];

        $legalLinks = collect($navLinks)->filter(fn ($l) => ($l['href'] ?? '') === route('public.legal'));
        $this->assertCount(1, $legalLinks, 'Legal must appear exactly once when already present in the saved menu.');
    }

    public function test_reconcile_does_not_resurrect_user_hidden_legal_node(): void
    {
        // The saved menu contains the legal node but the user set visible=false.
        // Reconcile must treat the id as PRESENT and leave it hidden — it must
        // not re-add a visible copy.
        AppSetting::updateValue('cms.menu_config', ['value_json' => [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.legal', 'type' => 'page', 'label_en' => 'Legal', 'label_ne' => 'कानूनी', 'placement' => 'navbar', 'visible' => false, 'page_key' => 'legal', 'module' => 'legal_documents'],
        ]]);
        Settings::flushCache();

        $this->setModules([
            'cms_pages' => true,
            'legal_documents' => true,
        ]);

        $html = $this->renderNavigation();
        $this->assertStringNotContainsString(route('public.legal'), $html, 'A user-hidden legal node must stay hidden — reconcile must not re-add it.');
    }

    /**
     * DOCUMENTED TRADEOFF (resurrection): with the current data model there is
     * no tombstone for a node a user *deliberately deleted*. A module node is
     * treated as "new" purely by its ABSENCE from the saved config. So if an
     * operator deletes the legal node in the Menu Builder and saves (node fully
     * absent), reconcile WILL re-inject it at render time while the module is
     * enabled. This is the intended behavior — the dominant case is a node that
     * was never present because the module post-dates the frozen menu.
     *
     * This test pins that behavior so a future change can't silently flip it,
     * and contrasts it with the supported escape hatch: HIDE (visible=false)
     * instead of DELETE keeps the node present-but-hidden, so it is NOT re-added
     * (covered by test_reconcile_does_not_resurrect_user_hidden_legal_node).
     */
    public function test_reconcile_reinjects_a_deleted_absent_legal_node(): void
    {
        // Saved menu where the legal node was DELETED → fully absent (no id, no
        // page_key 'legal' anywhere).
        AppSetting::updateValue('cms.menu_config', ['value_json' => [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => 'समाचार', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
        ]]);
        Settings::flushCache();

        $this->setModules([
            'cms_pages' => true,
            'legal_documents' => true,
        ]);

        $html = $this->renderNavigation();

        // Intended (documented) behavior: an absent module node is re-injected.
        $this->assertStringContainsString(route('public.legal'), $html, 'A deleted (absent) legal node is re-injected by design when the module is enabled — documented resurrection tradeoff.');
    }

    public function test_footer_default_module_node_injected_into_frozen_menu(): void
    {
        // A frozen menu that lacks the footer-placed `downloads` default node.
        // With the downloads module enabled, reconcile should surface it in the
        // footer (footer path resolves page-keys separately from the navbar).
        AppSetting::updateValue('cms.menu_config', ['value_json' => [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.contact', 'type' => 'page', 'label_en' => 'Contact Us', 'label_ne' => 'सम्पर्क', 'placement' => 'footer', 'visible' => true, 'page_key' => 'contact', 'module' => null],
        ]]);
        Settings::flushCache();

        $this->setModules([
            'cms_pages' => true,
            'downloads' => true,
        ]);

        $footer = app(Footer::class)->render();
        $quickLinks = $footer->getData()['quickLinks'];

        $labels = array_column($quickLinks, 'label');
        $this->assertContains('Downloads', $labels, 'Downloads (footer module node) must be injected into the frozen footer menu when enabled.');
    }

    public function test_reconcile_skips_module_nodes_when_their_module_disabled(): void
    {
        // Frozen menu lacks legal AND businesses; only legal_documents enabled.
        // Reconcile must add legal but NOT businesses (its module is off).
        $this->seedFrozenMenuWithoutLegal();
        $this->setModules([
            'cms_pages' => true,
            'legal_documents' => true,
            'business_directory' => false,
        ]);

        $html = $this->renderNavigation();

        $this->assertStringContainsString(route('public.legal'), $html);
        $this->assertStringNotContainsString(route('public.business-directory.index'), $html, 'A disabled module node must not be injected.');
    }
}
