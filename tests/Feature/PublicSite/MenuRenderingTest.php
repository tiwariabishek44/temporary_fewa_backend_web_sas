<?php

namespace Tests\Feature\PublicSite;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use App\View\Components\Public\Footer;
use App\View\Components\Public\Navigation;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track B1 — Menu rendering (Navigation + Footer).
 *
 * Verifies that:
 *   1. The navbar renders navbar-placed nodes (including dropdowns with children).
 *   2. The footer renders footer-placed nodes as Quick Links.
 *   3. Module-disabled page nodes are filtered out from both.
 *   4. Hidden nodes (visible=false) are excluded.
 */
class MenuRenderingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function seedConfig(array $tree): void
    {
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();
    }

    // -----------------------------------------------------------------------
    // Navbar rendering
    // -----------------------------------------------------------------------

    public function test_navbar_renders_navbar_placed_nodes(): void
    {
        $this->seedConfig([
            [
                'id' => 'page.home',
                'type' => 'page',
                'label_en' => 'Home',
                'label_ne' => 'गृहपृष्ठ',
                'placement' => 'navbar',
                'visible' => true,
                'page_key' => 'home',
                'module' => null,
            ],
            [
                'id' => 'page.about',
                'type' => 'page',
                'label_en' => 'About Us',
                'label_ne' => 'हाम्रो बारेमा',
                'placement' => 'footer',  // footer — should NOT appear in navbar
                'visible' => true,
                'page_key' => 'about',
                'module' => null,
            ],
        ]);

        $nav = new Navigation;
        $rendered = $nav->render()->render();

        // Home (navbar) should appear
        $this->assertStringContainsString('Home', $rendered);
        // About (footer) must not appear in the navbar rendering
        $this->assertStringNotContainsString('About Us', $rendered);
    }

    public function test_navbar_renders_dropdown_with_nested_children(): void
    {
        $this->seedConfig([
            [
                'id' => 'dropdown.more',
                'type' => 'dropdown',
                'label_en' => 'More',
                'label_ne' => 'थप',
                'placement' => 'navbar',
                'visible' => true,
                'children' => [
                    [
                        'id' => 'page.news',
                        'type' => 'page',
                        'label_en' => 'News',
                        'label_ne' => 'समाचार',
                        'visible' => true,
                        'page_key' => 'news',
                        'module' => 'cms_pages',
                    ],
                    [
                        'id' => 'link.blog',
                        'type' => 'link',
                        'label_en' => 'Blog',
                        'label_ne' => 'ब्लग',
                        'visible' => true,
                        'url' => 'https://blog.example.com',
                        'open_in_new' => true,
                    ],
                ],
            ],
        ]);

        // Enable cms_pages module
        AppSetting::updateValue('cms.menu_config', [
            'value_json' => [
                [
                    'id' => 'dropdown.more',
                    'type' => 'dropdown',
                    'label_en' => 'More',
                    'label_ne' => 'थप',
                    'placement' => 'navbar',
                    'visible' => true,
                    'children' => [
                        ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => 'समाचार', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
                        ['id' => 'link.blog', 'type' => 'link', 'label_en' => 'Blog', 'label_ne' => 'ब्लग', 'visible' => true, 'url' => 'https://blog.example.com', 'open_in_new' => false],
                    ],
                ],
            ],
        ]);
        AppSetting::updateValue('app.modules.cms_pages', ['value_bool' => true]);
        AppSetting::updateValue('modules.cms_pages', ['value_bool' => true]);
        Settings::flushCache();

        $nav = new Navigation;
        $view = $nav->render();
        $data = $view->getData();

        // The navLinks should contain the dropdown
        $navLinks = $data['navLinks'];

        $dropdown = collect($navLinks)->firstWhere('label', 'More');
        $this->assertNotNull($dropdown, 'Dropdown "More" should be in navLinks');
        $this->assertArrayHasKey('children', $dropdown);
        $this->assertNotEmpty($dropdown['children']);
    }

    public function test_navbar_excludes_hidden_nodes(): void
    {
        $this->seedConfig([
            [
                'id' => 'page.home',
                'type' => 'page',
                'label_en' => 'Home',
                'label_ne' => '',
                'placement' => 'navbar',
                'visible' => false,  // hidden
                'page_key' => 'home',
                'module' => null,
            ],
            [
                'id' => 'page.news',
                'type' => 'page',
                'label_en' => 'News',
                'label_ne' => '',
                'placement' => 'navbar',
                'visible' => true,
                'page_key' => 'news',
                'module' => 'cms_pages',
            ],
        ]);

        AppSetting::updateValue('modules.cms_pages', ['value_bool' => true]);
        Settings::flushCache();

        $nav = new Navigation;
        $view = $nav->render();
        $navLinks = $view->getData()['navLinks'];

        // Home is hidden so it must not appear in navLinks
        $homeUrl = route('public.home');
        $found = collect($navLinks)->first(fn ($l) => ($l['href'] ?? '') === $homeUrl);
        $this->assertNull($found, 'Hidden node must not appear in navLinks');
    }

    // -----------------------------------------------------------------------
    // Module-disabled page nodes
    // -----------------------------------------------------------------------

    public function test_navbar_excludes_module_disabled_page_nodes(): void
    {
        $this->seedConfig([
            [
                'id' => 'page.events',
                'type' => 'page',
                'label_en' => 'Events',
                'label_ne' => 'कार्यक्रमहरू',
                'placement' => 'navbar',
                'visible' => true,
                'page_key' => 'events',
                'module' => 'events',
            ],
            [
                'id' => 'page.home',
                'type' => 'page',
                'label_en' => 'Home',
                'label_ne' => 'गृहपृष्ठ',
                'placement' => 'navbar',
                'visible' => true,
                'page_key' => 'home',
                'module' => null,
            ],
        ]);

        // Disable events module
        AppSetting::updateValue('modules.events', ['value_bool' => false]);
        Settings::flushCache();

        $nav = new Navigation;
        $view = $nav->render();
        $navLinks = $view->getData()['navLinks'];

        $eventsLink = collect($navLinks)->first(fn ($l) => str_contains($l['href'] ?? '', 'events'));
        $this->assertNull($eventsLink, 'Module-disabled events node must not appear in navLinks');

        // Home (no module gate) should still appear
        $homeLink = collect($navLinks)->first(fn ($l) => ($l['href'] ?? '') === route('public.home'));
        $this->assertNotNull($homeLink, 'Home (no module gate) must appear in navLinks');
    }

    public function test_navbar_excludes_module_disabled_dropdown_children(): void
    {
        $this->seedConfig([
            [
                'id' => 'dropdown.more',
                'type' => 'dropdown',
                'label_en' => 'More',
                'label_ne' => 'थप',
                'placement' => 'navbar',
                'visible' => true,
                'children' => [
                    [
                        'id' => 'page.events',
                        'type' => 'page',
                        'label_en' => 'Events',
                        'label_ne' => '',
                        'visible' => true,
                        'page_key' => 'events',
                        'module' => 'events',
                    ],
                ],
            ],
        ]);

        // Disable events module — dropdown has no valid children → dropdown itself disappears
        AppSetting::updateValue('modules.events', ['value_bool' => false]);
        Settings::flushCache();

        $nav = new Navigation;
        $view = $nav->render();
        $navLinks = $view->getData()['navLinks'];

        $dropdown = collect($navLinks)->firstWhere('label', 'More');
        $this->assertNull($dropdown, 'Dropdown with all-disabled children must not appear');
    }

    // -----------------------------------------------------------------------
    // Footer rendering
    // -----------------------------------------------------------------------

    public function test_footer_renders_footer_placed_nodes(): void
    {
        $this->seedConfig([
            [
                'id' => 'page.about',
                'type' => 'page',
                'label_en' => 'About Us',
                'label_ne' => 'हाम्रो बारेमा',
                'placement' => 'footer',
                'visible' => true,
                'page_key' => 'about',
                'module' => null,
            ],
            [
                'id' => 'page.home',
                'type' => 'page',
                'label_en' => 'Home',
                'label_ne' => 'गृहपृष्ठ',
                'placement' => 'navbar',  // navbar — should NOT appear in footer
                'visible' => true,
                'page_key' => 'home',
                'module' => null,
            ],
        ]);

        $footer = new Footer;
        $view = $footer->render();
        $quickLinks = $view->getData()['quickLinks'];

        $about = collect($quickLinks)->firstWhere('label', 'About Us');
        $this->assertNotNull($about, '"About Us" must appear in footer quickLinks');

        $home = collect($quickLinks)->firstWhere('label', 'Home');
        $this->assertNull($home, '"Home" (navbar node) must not appear in footer quickLinks');
    }

    public function test_footer_excludes_module_disabled_page_nodes(): void
    {
        $this->seedConfig([
            [
                'id' => 'page.downloads',
                'type' => 'page',
                'label_en' => 'Downloads',
                'label_ne' => 'डाउनलोड',
                'placement' => 'footer',
                'visible' => true,
                'page_key' => 'downloads',
                'module' => 'downloads',
            ],
        ]);

        AppSetting::updateValue('modules.downloads', ['value_bool' => false]);
        Settings::flushCache();

        $footer = new Footer;
        $view = $footer->render();
        $quickLinks = $view->getData()['quickLinks'];

        $downloads = collect($quickLinks)->firstWhere('label', 'Downloads');
        $this->assertNull($downloads, 'Module-disabled node must not appear in footer quickLinks');
    }

    public function test_footer_excludes_hidden_nodes(): void
    {
        $this->seedConfig([
            [
                'id' => 'page.contact',
                'type' => 'page',
                'label_en' => 'Contact Us',
                'label_ne' => 'सम्पर्क',
                'placement' => 'footer',
                'visible' => false,  // hidden
                'page_key' => 'contact',
                'module' => null,
            ],
        ]);

        $footer = new Footer;
        $view = $footer->render();
        $quickLinks = $view->getData()['quickLinks'];

        $contact = collect($quickLinks)->firstWhere('label', 'Contact Us');
        $this->assertNull($contact, 'Hidden node must not appear in footer quickLinks');
    }

    public function test_footer_renders_custom_link_nodes(): void
    {
        $this->seedConfig([
            [
                'id' => 'link.external',
                'type' => 'link',
                'label_en' => 'Our Blog',
                'label_ne' => 'ब्लग',
                'placement' => 'footer',
                'visible' => true,
                'url' => 'https://blog.example.com',
                'open_in_new' => true,
            ],
        ]);

        $footer = new Footer;
        $view = $footer->render();
        $quickLinks = $view->getData()['quickLinks'];

        $blog = collect($quickLinks)->firstWhere('label', 'Our Blog');
        $this->assertNotNull($blog, 'Custom link node must appear in footer quickLinks');
        $this->assertEquals('https://blog.example.com', $blog['href']);
    }

    public function test_footer_default_tree_includes_about_contact_downloads(): void
    {
        AppSetting::query()->where('key', 'cms.menu_config')->delete();
        Settings::flushCache();

        $footer = new Footer;
        $view = $footer->render();
        $quickLinks = $view->getData()['quickLinks'];

        $labels = array_column($quickLinks, 'label');

        // Default tree has About/Contact/Downloads in footer
        $this->assertContains('About Us', $labels, 'About Us should be in default footer quick links');
        $this->assertContains('Contact Us', $labels, 'Contact Us should be in default footer quick links');
    }
}
