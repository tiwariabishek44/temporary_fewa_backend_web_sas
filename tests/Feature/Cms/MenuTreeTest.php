<?php

namespace Tests\Feature\Cms;

use App\Models\AppSetting;
use App\Support\Cms\MenuTree;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MenuTreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();
    }

    // -----------------------------------------------------------------------
    // fromConfig — null / empty input
    // -----------------------------------------------------------------------

    public function test_from_config_null_returns_default_tree(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $this->assertIsArray($nodes);
        $this->assertNotEmpty($nodes);

        // All nodes must have the required keys
        foreach ($nodes as $node) {
            $this->assertArrayHasKey('id', $node);
            $this->assertArrayHasKey('type', $node);
            $this->assertArrayHasKey('label_en', $node);
            $this->assertArrayHasKey('label_ne', $node);
            $this->assertArrayHasKey('placement', $node);
            $this->assertArrayHasKey('visible', $node);
            $this->assertContains($node['type'], ['page', 'link', 'dropdown']);
            $this->assertContains($node['placement'], ['navbar', 'footer']);
            $this->assertIsBool($node['visible']);
        }
    }

    public function test_from_config_empty_array_returns_default_tree(): void
    {
        $nodes = MenuTree::fromConfig([]);

        $this->assertNotEmpty($nodes);
    }

    // -----------------------------------------------------------------------
    // Default tree — correct placements
    // -----------------------------------------------------------------------

    public function test_default_tree_places_about_in_footer(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $about = $this->findNodeByPageKey($nodes, 'about');
        $this->assertNotNull($about, 'About page node must exist in default tree');
        $this->assertEquals('footer', $about['placement']);
    }

    public function test_default_tree_places_contact_in_footer(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $contact = $this->findNodeByPageKey($nodes, 'contact');
        $this->assertNotNull($contact, 'Contact page node must exist in default tree');
        $this->assertEquals('footer', $contact['placement']);
    }

    public function test_default_tree_places_downloads_in_footer(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $downloads = $this->findNodeByPageKey($nodes, 'downloads');
        $this->assertNotNull($downloads, 'Downloads page node must exist in default tree');
        $this->assertEquals('footer', $downloads['placement']);
    }

    public function test_default_tree_places_home_in_navbar(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $home = $this->findNodeByPageKey($nodes, 'home');
        $this->assertNotNull($home, 'Home page node must exist in default tree');
        $this->assertEquals('navbar', $home['placement']);
    }

    public function test_default_tree_places_news_in_navbar(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $news = $this->findNodeByPageKey($nodes, 'news');
        $this->assertNotNull($news);
        $this->assertEquals('navbar', $news['placement']);
    }

    // -----------------------------------------------------------------------
    // fromConfig — already-normalized (new format) passthrough
    // -----------------------------------------------------------------------

    public function test_from_config_preserves_valid_new_format_nodes(): void
    {
        $config = [
            [
                'id' => 'custom-1',
                'type' => 'link',
                'label_en' => 'External Link',
                'label_ne' => 'बाह्य लिंक',
                'placement' => 'navbar',
                'visible' => true,
                'url' => 'https://example.com',
                'open_in_new' => true,
            ],
        ];

        $nodes = MenuTree::fromConfig($config);

        $this->assertCount(1, $nodes);
        $this->assertEquals('custom-1', $nodes[0]['id']);
        $this->assertEquals('link', $nodes[0]['type']);
        $this->assertEquals('https://example.com', $nodes[0]['url']);
        $this->assertTrue($nodes[0]['open_in_new']);
    }

    public function test_from_config_handles_dropdown_with_children(): void
    {
        $config = [
            [
                'id' => 'dropdown-1',
                'type' => 'dropdown',
                'label_en' => 'More',
                'label_ne' => 'थप',
                'placement' => 'navbar',
                'visible' => true,
                'children' => [
                    [
                        'id' => 'child-1',
                        'type' => 'page',
                        'label_en' => 'About',
                        'label_ne' => 'बारेमा',
                        'placement' => 'navbar',
                        'visible' => true,
                        'page_key' => 'about',
                    ],
                    [
                        'id' => 'child-2',
                        'type' => 'link',
                        'label_en' => 'Blog',
                        'label_ne' => 'ब्लग',
                        'placement' => 'navbar',
                        'visible' => true,
                        'url' => 'https://blog.example.com',
                        'open_in_new' => false,
                    ],
                ],
            ],
        ];

        $nodes = MenuTree::fromConfig($config);

        $this->assertCount(1, $nodes);
        $dropdown = $nodes[0];
        $this->assertEquals('dropdown', $dropdown['type']);
        $this->assertArrayHasKey('children', $dropdown);
        $this->assertCount(2, $dropdown['children']);
        $this->assertEquals('page', $dropdown['children'][0]['type']);
        $this->assertEquals('link', $dropdown['children'][1]['type']);
    }

    // -----------------------------------------------------------------------
    // fromConfig — legacy flat format migration
    // -----------------------------------------------------------------------

    public function test_from_config_migrates_legacy_flat_format(): void
    {
        // Legacy format: flat array of {key, visible, position}
        $legacyConfig = [
            ['key' => 'home', 'visible' => true, 'position' => 10],
            ['key' => 'about', 'visible' => false, 'position' => 20],
            ['key' => 'news', 'visible' => true, 'position' => 30],
        ];

        $nodes = MenuTree::fromConfig($legacyConfig);

        $this->assertNotEmpty($nodes);

        // Should produce valid nodes
        foreach ($nodes as $node) {
            $this->assertArrayHasKey('id', $node);
            $this->assertArrayHasKey('type', $node);
            $this->assertArrayHasKey('placement', $node);
            $this->assertArrayHasKey('visible', $node);
        }

        // about was set to hidden in legacy config — must be preserved
        $about = $this->findNodeByPageKey($nodes, 'about');
        $this->assertNotNull($about, 'About node should exist after migration');
        $this->assertFalse($about['visible'], 'Legacy visible=false must be preserved');

        // about must land in footer per default placement rules
        $this->assertEquals('footer', $about['placement']);

        // home is visible
        $home = $this->findNodeByPageKey($nodes, 'home');
        $this->assertNotNull($home);
        $this->assertTrue($home['visible']);
    }

    public function test_from_config_migrates_legacy_header_keyed_format(): void
    {
        // Legacy format: {header: [{key, visible, position}, ...]}
        $legacyConfig = [
            'header' => [
                ['key' => 'home', 'visible' => true, 'position' => 10],
                ['key' => 'contact', 'visible' => true, 'position' => 100],
            ],
        ];

        $nodes = MenuTree::fromConfig($legacyConfig);

        $this->assertNotEmpty($nodes);

        $contact = $this->findNodeByPageKey($nodes, 'contact');
        $this->assertNotNull($contact);
        $this->assertEquals('footer', $contact['placement']);
    }

    // -----------------------------------------------------------------------
    // navbarNodes / footerNodes partition helpers
    // -----------------------------------------------------------------------

    public function test_navbar_nodes_returns_only_navbar_placement(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $navbarNodes = MenuTree::navbarNodes($nodes);

        foreach ($navbarNodes as $node) {
            $this->assertEquals('navbar', $node['placement']);
        }
    }

    public function test_footer_nodes_returns_only_footer_placement(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $footerNodes = MenuTree::footerNodes($nodes);

        foreach ($footerNodes as $node) {
            $this->assertEquals('footer', $node['placement']);
        }
    }

    public function test_navbar_and_footer_nodes_are_complementary(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $navbarNodes = MenuTree::navbarNodes($nodes);
        $footerNodes = MenuTree::footerNodes($nodes);

        // Combined count should equal total (no overlap, no missing)
        $this->assertCount(count($nodes), array_merge($navbarNodes, $footerNodes));
    }

    public function test_navbar_nodes_includes_home(): void
    {
        $nodes = MenuTree::fromConfig(null);
        $navbarNodes = MenuTree::navbarNodes($nodes);

        $home = $this->findNodeByPageKey($navbarNodes, 'home');
        $this->assertNotNull($home, 'Home should appear in navbar nodes');
    }

    public function test_footer_nodes_includes_about_contact_downloads(): void
    {
        $nodes = MenuTree::fromConfig(null);
        $footerNodes = MenuTree::footerNodes($nodes);

        $keys = array_column($footerNodes, 'page_key');

        $this->assertContains('about', $keys, 'About must be in footer');
        $this->assertContains('contact', $keys, 'Contact must be in footer');
        $this->assertContains('downloads', $keys, 'Downloads must be in footer');
    }

    // -----------------------------------------------------------------------
    // Node structure — page_key on page nodes
    // -----------------------------------------------------------------------

    public function test_page_nodes_have_page_key(): void
    {
        $nodes = MenuTree::fromConfig(null);

        foreach ($nodes as $node) {
            if ($node['type'] === 'page') {
                $this->assertArrayHasKey('page_key', $node);
                $this->assertIsString($node['page_key']);
                $this->assertNotEmpty($node['page_key']);
            }
        }
    }

    public function test_link_nodes_have_url_and_open_in_new(): void
    {
        $config = [
            [
                'id' => 'link-1',
                'type' => 'link',
                'label_en' => 'External',
                'label_ne' => 'बाह्य',
                'placement' => 'navbar',
                'visible' => true,
                'url' => 'https://example.com',
                'open_in_new' => false,
            ],
        ];

        $nodes = MenuTree::fromConfig($config);

        $this->assertArrayHasKey('url', $nodes[0]);
        $this->assertArrayHasKey('open_in_new', $nodes[0]);
    }

    // -----------------------------------------------------------------------
    // IDs are unique and stable (string slugs)
    // -----------------------------------------------------------------------

    public function test_default_tree_nodes_have_unique_ids(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $ids = array_column($nodes, 'id');

        $this->assertCount(count($ids), array_unique($ids), 'All node IDs must be unique');
    }

    // -----------------------------------------------------------------------
    // Migration integration — AppSetting seeding
    // -----------------------------------------------------------------------

    public function test_migration_seeds_default_tree_when_setting_absent(): void
    {
        // Ensure no existing config
        AppSetting::query()->where('key', 'cms.menu_config')->delete();
        Settings::flushCache();

        // Invoke the migration up() directly
        (require base_path('database/migrations/tenant/2026_05_19_000000_seed_menu_tree_config.php'))->up();

        $setting = AppSetting::query()->where('key', 'cms.menu_config')->first();
        $this->assertNotNull($setting, 'Migration must create cms.menu_config when absent');
        $this->assertIsArray($setting->value_json);
        $this->assertNotEmpty($setting->value_json);

        // Should be valid node format
        $first = $setting->value_json[0];
        $this->assertArrayHasKey('type', $first);
        $this->assertArrayHasKey('placement', $first);
    }

    public function test_migration_leaves_existing_new_format_untouched(): void
    {
        // Pre-seed a new-format config
        $newFormatTree = [
            [
                'id' => 'custom-home',
                'type' => 'page',
                'label_en' => 'My Home',
                'label_ne' => 'मेरो गृहपृष्ठ',
                'placement' => 'navbar',
                'visible' => true,
                'page_key' => 'home',
                'module' => null,
            ],
        ];
        AppSetting::query()->updateOrCreate(
            ['key' => 'cms.menu_config'],
            ['value_json' => $newFormatTree]
        );
        Settings::flushCache();

        (require base_path('database/migrations/tenant/2026_05_19_000000_seed_menu_tree_config.php'))->up();

        $setting = AppSetting::query()->where('key', 'cms.menu_config')->first();
        $this->assertCount(1, $setting->value_json, 'Existing new-format tree must not be overwritten');
        $this->assertEquals('My Home', $setting->value_json[0]['label_en']);
    }

    public function test_migration_converts_legacy_flat_config(): void
    {
        // Pre-seed a legacy flat config
        $legacyConfig = [
            ['key' => 'home', 'visible' => true, 'position' => 10],
            ['key' => 'about', 'visible' => false, 'position' => 20],
            ['key' => 'news', 'visible' => true, 'position' => 30],
        ];
        AppSetting::query()->updateOrCreate(
            ['key' => 'cms.menu_config'],
            ['value_json' => $legacyConfig]
        );
        Settings::flushCache();

        (require base_path('database/migrations/tenant/2026_05_19_000000_seed_menu_tree_config.php'))->up();

        $setting = AppSetting::query()->where('key', 'cms.menu_config')->first();
        $tree = $setting->value_json;

        $this->assertIsArray($tree);
        $first = reset($tree);
        $this->assertArrayHasKey('type', $first, 'Converted nodes must have type field');

        // About should be hidden (legacy visible=false preserved)
        $about = collect($tree)->firstWhere('page_key', 'about');
        $this->assertNotNull($about);
        $this->assertFalse($about['visible'], 'Legacy visible=false must survive migration');
    }

    // -----------------------------------------------------------------------
    // Activities module nav node
    // -----------------------------------------------------------------------

    public function test_default_tree_contains_activities_node(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $activities = $this->findNodeByPageKey($nodes, 'activities');
        $this->assertNotNull($activities, 'activities page_key must exist in default tree');
        $this->assertSame('page', $activities['type']);
        $this->assertSame('activities', $activities['module']);
        $this->assertSame('navbar', $activities['placement']);
    }

    public function test_activities_page_key_route_returns_correct_info(): void
    {
        $route = MenuTree::pageKeyRoute('activities');

        $this->assertNotNull($route);
        $this->assertSame('public.activities.index', $route['route']);
        $this->assertSame('public.activities.*', $route['active_pattern']);
    }

    public function test_activities_node_has_required_labels(): void
    {
        $nodes = MenuTree::fromConfig(null);

        $activities = $this->findNodeByPageKey($nodes, 'activities');
        $this->assertNotNull($activities);
        $this->assertNotEmpty($activities['label_en']);
        $this->assertNotEmpty($activities['label_ne']);
    }

    // -----------------------------------------------------------------------
    // Helper
    // -----------------------------------------------------------------------

    private function findNodeByPageKey(array $nodes, string $pageKey): ?array
    {
        foreach ($nodes as $node) {
            if (($node['page_key'] ?? null) === $pageKey) {
                return $node;
            }

            if (! empty($node['children'])) {
                $found = $this->findNodeByPageKey($node['children'], $pageKey);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }
}
