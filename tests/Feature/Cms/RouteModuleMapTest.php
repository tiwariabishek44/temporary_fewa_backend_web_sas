<?php

namespace Tests\Feature\Cms;

use App\Support\Cms\MenuTree;
use Tests\TestCase;

/**
 * MenuTree::routeModule() — canonical public route → gating module map.
 *
 * Surfaces that gate visibility with Route::has() alone are tenant-blind:
 * tenant routes are registered globally and gated only at request time by the
 * `module:` middleware, so Route::has('public.events') is true for EVERY tenant
 * regardless of sector. This map lets those surfaces additionally require
 * Settings::isModuleEnabled(routeModule($name)) so out-of-sector destinations
 * stop appearing.
 */
class RouteModuleMapTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function routeModuleProvider(): array
    {
        return [
            // No module gate.
            'home' => ['public.home', null],

            // cms_pages-gated pages (core module, but the map must still tag them).
            // contact + dashboard.profile.index live inside the module:cms_pages
            // route group (tenant-web.php), so both gate on cms_pages — a Contact
            // tab/fallback or profile You-tab must not point at a 404 when
            // cms_pages is off.
            'contact' => ['public.contact', 'cms_pages'],
            'contact submit' => ['public.contact.submit', 'cms_pages'],
            'profile' => ['dashboard.profile.index', 'cms_pages'],
            'about' => ['public.about', 'cms_pages'],
            'news' => ['public.news', 'cms_pages'],
            'news show' => ['public.news.show', 'cms_pages'],
            'notices' => ['public.notices', 'cms_pages'],
            'members' => ['public.members', 'cms_pages'],
            'login' => ['login', 'cms_pages'],

            // Specialty modules.
            'press releases' => ['public.press-releases', 'press_releases'],
            'events' => ['public.events', 'events'],
            'events show' => ['public.events.show', 'events'],
            'media' => ['public.media', 'media_gallery'],
            'downloads' => ['public.downloads', 'downloads'],
            'legal index' => ['public.legal', 'legal_documents'],
            'legal show' => ['public.legal.show', 'legal_documents'],
            'legal privacy' => ['public.legal.privacy-policy', 'legal_documents'],
            'legal terms' => ['public.legal.terms-and-conditions', 'legal_documents'],
            'fundraiser' => ['public.fundraiser', 'fund_raiser'],
            'business directory index' => ['public.business-directory.index', 'business_directory'],
            'business directory show' => ['public.business-directory.show', 'business_directory'],
            'professionals' => ['public.professionals.index', 'professionals'],
            'recalls' => ['public.recalls.index', 'recall_reporting'],

            // Unknown / non-module routes → null (no gate, never hidden).
            'unknown route' => ['some.random.route', null],
            'admin route' => ['admin.dashboard', null],
            'empty' => ['', null],
        ];
    }

    /**
     * @dataProvider routeModuleProvider
     */
    public function test_route_module_maps_route_to_expected_module(string $route, ?string $expected): void
    {
        $this->assertSame(
            $expected,
            MenuTree::routeModule($route),
            "routeModule('{$route}') must map to ".var_export($expected, true),
        );
    }

    public function test_every_default_tree_module_page_primary_route_resolves_to_its_module(): void
    {
        // Derived integrity check: every module-gated page in the default tree
        // must have its primary route map back to the SAME module, proving the
        // map stays in sync with defaultTree()/pageKeyRoute().
        foreach (MenuTree::knownPages() as $page) {
            $module = $page['module'] ?? null;
            if ($module === null) {
                continue;
            }

            $routeInfo = MenuTree::pageKeyRoute($page['page_key']);
            $this->assertNotNull(
                $routeInfo,
                "page_key '{$page['page_key']}' must have a route mapping",
            );

            $this->assertSame(
                $module,
                MenuTree::routeModule($routeInfo['route']),
                "primary route '{$routeInfo['route']}' must gate on module '{$module}'",
            );
        }
    }
}
