<?php

namespace Tests\Feature\Services;

use App\Support\Cms\MenuTree;
use Tests\TestCase;

/**
 * MenuTree wiring for the public Services page.
 *
 * The `page.services` default node + `services` page-key route mapping are what
 * make the navbar link appear (via reconcileModuleDefaults when the module is
 * enabled) and resolve to the public route. The module gate / link-hiding is
 * derived automatically from these by routeModule().
 */
class ServicesMenuTreeTest extends TestCase
{
    public function test_default_tree_contains_services_page_node(): void
    {
        $node = collect(MenuTree::defaultTree())->firstWhere('id', 'page.services');

        $this->assertNotNull($node, 'defaultTree() must contain a page.services node.');
        $this->assertSame('page', $node['type']);
        $this->assertSame('services', $node['page_key']);
        $this->assertSame('services', $node['module']);
        $this->assertSame('navbar', $node['placement']);
        $this->assertTrue($node['visible']);
        $this->assertSame('Services', $node['label_en']);
    }

    public function test_page_key_route_resolves_services_to_public_index(): void
    {
        $route = MenuTree::pageKeyRoute('services');

        $this->assertNotNull($route);
        $this->assertSame('public.services.index', $route['route']);
        $this->assertSame('public.services.*', $route['active_pattern']);
    }

    public function test_services_public_route_is_gated_by_services_module(): void
    {
        // routeModule() derives the gate from defaultTree() + pageKeyRoute(),
        // so the new node must report the `services` module for its primary route.
        $this->assertSame('services', MenuTree::routeModule('public.services.index'));
    }
}
