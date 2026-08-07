<?php

namespace Tests\Feature\Remittance;

use App\Support\Cms\MenuTree;
use Tests\TestCase;

/**
 * MenuTree wiring for the public Remittance page.
 *
 * The `page.remittance` default node + `remittance` page-key route mapping are
 * what make the navbar link appear (via reconcileModuleDefaults when the module
 * is enabled) and resolve to the public route. The module gate / link-hiding is
 * derived automatically from these by routeModule().
 */
class RemittanceMenuTreeTest extends TestCase
{
    public function test_default_tree_contains_remittance_page_node(): void
    {
        $node = collect(MenuTree::defaultTree())->firstWhere('id', 'page.remittance');

        $this->assertNotNull($node, 'defaultTree() must contain a page.remittance node.');
        $this->assertSame('page', $node['type']);
        $this->assertSame('remittance', $node['page_key']);
        $this->assertSame('remittance', $node['module']);
        $this->assertSame('navbar', $node['placement']);
        $this->assertTrue($node['visible']);
        $this->assertSame('Remittance', $node['label_en']);
    }

    public function test_page_key_route_resolves_remittance_to_public_index(): void
    {
        $route = MenuTree::pageKeyRoute('remittance');

        $this->assertNotNull($route);
        $this->assertSame('public.remittance.index', $route['route']);
        $this->assertSame('public.remittance.*', $route['active_pattern']);
    }

    public function test_remittance_public_route_is_gated_by_remittance_module(): void
    {
        // routeModule() derives the gate from defaultTree() + pageKeyRoute().
        $this->assertSame('remittance', MenuTree::routeModule('public.remittance.index'));
    }
}
