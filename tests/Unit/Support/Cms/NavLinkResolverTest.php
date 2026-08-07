<?php

namespace Tests\Unit\Support\Cms;

use App\Support\Cms\NavLinkResolver;
use Tests\TestCase;

/**
 * Unit tests for the shared navbar link resolver. Exercises fromNodes()
 * directly (no Settings / tenant DB needed) — only the Laravel app boot for
 * route() resolution, which Tests\TestCase provides.
 */
class NavLinkResolverTest extends TestCase
{
    private array $modules = ['cms_pages' => true, 'events' => true, 'media_gallery' => true];

    public function test_resolves_visible_page_node_to_a_link(): void
    {
        $nodes = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृह', 'visible' => true, 'page_key' => 'home', 'module' => null],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'en', $this->modules);

        $this->assertCount(1, $links);
        $this->assertSame('Home', $links[0]['label']);
        $this->assertSame(route('public.home'), $links[0]['href']);
        $this->assertArrayHasKey('active', $links[0]);
    }

    public function test_skips_hidden_nodes(): void
    {
        $nodes = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => '', 'visible' => false, 'page_key' => 'home', 'module' => null],
        ];

        $this->assertSame([], NavLinkResolver::fromNodes($nodes, 'en', $this->modules));
    }

    public function test_drops_page_node_whose_module_is_disabled(): void
    {
        $nodes = [
            ['id' => 'page.events', 'type' => 'page', 'label_en' => 'Events', 'label_ne' => '', 'visible' => true, 'page_key' => 'events', 'module' => 'events'],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'en', ['events' => false]);

        $this->assertSame([], $links);
    }

    public function test_uses_nepali_label_when_locale_is_ne(): void
    {
        $nodes = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'visible' => true, 'page_key' => 'home', 'module' => null],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'ne', $this->modules);

        $this->assertSame('गृहपृष्ठ', $links[0]['label']);
    }

    public function test_resolves_custom_link_node(): void
    {
        $nodes = [
            ['id' => 'link.blog', 'type' => 'link', 'label_en' => 'Blog', 'label_ne' => '', 'visible' => true, 'url' => 'https://blog.example.com', 'open_in_new' => true],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'en', $this->modules);

        $this->assertSame('https://blog.example.com', $links[0]['href']);
        $this->assertTrue($links[0]['open_in_new']);
    }

    public function test_dropdown_with_visible_children_is_kept(): void
    {
        $nodes = [
            ['id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '', 'visible' => true, 'children' => [
                ['id' => 'page.events', 'type' => 'page', 'label_en' => 'Events', 'label_ne' => '', 'visible' => true, 'page_key' => 'events', 'module' => 'events'],
            ]],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'en', $this->modules);

        $this->assertSame('More', $links[0]['label']);
        $this->assertArrayHasKey('children', $links[0]);
        $this->assertCount(1, $links[0]['children']);
    }

    public function test_dropdown_with_all_children_disabled_is_dropped(): void
    {
        $nodes = [
            ['id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '', 'visible' => true, 'children' => [
                ['id' => 'page.events', 'type' => 'page', 'label_en' => 'Events', 'label_ne' => '', 'visible' => true, 'page_key' => 'events', 'module' => 'events'],
            ]],
        ];

        $this->assertSame([], NavLinkResolver::fromNodes($nodes, 'en', ['events' => false]));
    }

    public function test_skips_node_with_unknown_or_missing_type(): void
    {
        $nodes = [
            ['id' => 'x.unknown', 'type' => 'widget', 'label_en' => 'Widget', 'label_ne' => '', 'visible' => true],
            ['id' => 'x.typeless', 'label_en' => 'Typeless', 'label_ne' => '', 'visible' => true],
        ];

        $this->assertSame([], NavLinkResolver::fromNodes($nodes, 'en', $this->modules));
    }
}
