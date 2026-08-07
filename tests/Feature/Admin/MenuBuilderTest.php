<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Cms\MenuBuilder;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track B1 — MenuBuilder Livewire component.
 *
 * Covers: adding page/link/dropdown nodes, reordering, placement, nesting,
 * bilingual label editing, visibility toggle, delete, and persistence to
 * cms.menu_config AppSetting.
 */
class MenuBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        $this->actingAsAdminWithPermission('cms.home.manage');
    }

    // -----------------------------------------------------------------------
    // Mount / initial state
    // -----------------------------------------------------------------------

    public function test_mount_loads_default_tree_when_no_config(): void
    {
        AppSetting::query()->where('key', 'cms.menu_config')->delete();
        Settings::flushCache();

        $component = Livewire::test(MenuBuilder::class);

        $component->assertSet('nodes', fn ($nodes) => ! empty($nodes));
    }

    public function test_mount_loads_existing_tree_from_config(): void
    {
        $tree = [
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
        ];

        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        $component = Livewire::test(MenuBuilder::class);

        $component->assertSet('nodes', fn ($nodes) => count($nodes) === 1 && $nodes[0]['page_key'] === 'home');
    }

    // -----------------------------------------------------------------------
    // Add page node
    // -----------------------------------------------------------------------

    public function test_add_page_node(): void
    {
        AppSetting::query()->where('key', 'cms.menu_config')->delete();
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('openAddForm', 'page')
            ->assertSet('addType', 'page')
            ->set('addPageKey', 'news')
            ->set('addPlacement', 'navbar')
            ->call('addPageNode')
            ->assertSet('addType', '')  // form closed
            ->assertSet('nodes', fn ($nodes) => collect($nodes)->contains(fn ($n) => $n['type'] === 'page' && $n['page_key'] === 'news'));
    }

    public function test_add_page_node_validates_page_key(): void
    {
        Livewire::test(MenuBuilder::class)
            ->call('openAddForm', 'page')
            ->set('addPageKey', '')
            ->call('addPageNode')
            ->assertHasErrors(['addPageKey']);
    }

    // -----------------------------------------------------------------------
    // Add link node
    // -----------------------------------------------------------------------

    public function test_add_link_node(): void
    {
        AppSetting::query()->where('key', 'cms.menu_config')->delete();
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('openAddForm', 'link')
            ->set('addLinkLabelEn', 'Our Blog')
            ->set('addLinkLabelNe', 'हाम्रो ब्लग')
            ->set('addLinkUrl', 'https://blog.example.com')
            ->set('addLinkOpenInNew', true)
            ->set('addPlacement', 'navbar')
            ->call('addLinkNode')
            ->assertSet('addType', '')
            ->assertSet('nodes', fn ($nodes) => collect($nodes)->contains(
                fn ($n) => $n['type'] === 'link'
                    && $n['label_en'] === 'Our Blog'
                    && $n['url'] === 'https://blog.example.com'
                    && $n['open_in_new'] === true
            ));
    }

    public function test_add_link_node_validates_url(): void
    {
        Livewire::test(MenuBuilder::class)
            ->call('openAddForm', 'link')
            ->set('addLinkLabelEn', 'Blog')
            ->set('addLinkUrl', 'not-a-url')
            ->call('addLinkNode')
            ->assertHasErrors(['addLinkUrl']);
    }

    // -----------------------------------------------------------------------
    // Add dropdown node
    // -----------------------------------------------------------------------

    public function test_add_dropdown_node(): void
    {
        AppSetting::query()->where('key', 'cms.menu_config')->delete();
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('openAddForm', 'dropdown')
            ->set('addDropdownLabelEn', 'More')
            ->set('addDropdownLabelNe', 'थप')
            ->set('addPlacement', 'navbar')
            ->call('addDropdownNode')
            ->assertSet('addType', '')
            ->assertSet('nodes', fn ($nodes) => collect($nodes)->contains(
                fn ($n) => $n['type'] === 'dropdown' && $n['label_en'] === 'More'
            ));
    }

    // -----------------------------------------------------------------------
    // Nesting
    // -----------------------------------------------------------------------

    public function test_nest_page_node_into_dropdown(): void
    {
        AppSetting::query()->where('key', 'cms.menu_config')->delete();
        Settings::flushCache();

        // Start with a page + dropdown
        $tree = [
            [
                'id' => 'page.news',
                'type' => 'page',
                'label_en' => 'News',
                'label_ne' => 'समाचार',
                'placement' => 'navbar',
                'visible' => true,
                'page_key' => 'news',
                'module' => 'cms_pages',
            ],
            [
                'id' => 'dropdown.more',
                'type' => 'dropdown',
                'label_en' => 'More',
                'label_ne' => 'थप',
                'placement' => 'navbar',
                'visible' => true,
                'children' => [],
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('nestIntoDropdown', 0, 1)  // nest page (index 0) into dropdown (index 1)
            ->assertSet('nodes', function ($nodes) {
                // Only dropdown remains at top level
                if (count($nodes) !== 1) {
                    return false;
                }
                $dropdown = $nodes[0];
                if ($dropdown['type'] !== 'dropdown') {
                    return false;
                }

                return count($dropdown['children']) === 1
                    && $dropdown['children'][0]['page_key'] === 'news';
            });
    }

    public function test_unnest_child_from_dropdown(): void
    {
        $tree = [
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
                ],
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('unnestChild', 0, 0)
            ->assertSet('nodes', function ($nodes) {
                if (count($nodes) !== 2) {
                    return false;
                }
                $dropdown = $nodes[0];
                $promoted = $nodes[1];

                return $dropdown['type'] === 'dropdown'
                    && empty($dropdown['children'])
                    && $promoted['type'] === 'page'
                    && $promoted['placement'] === 'navbar';
            });
    }

    // -----------------------------------------------------------------------
    // Reordering
    // -----------------------------------------------------------------------

    public function test_move_up(): void
    {
        $tree = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('moveUp', 1)
            ->assertSet('nodes', function ($nodes) {
                return $nodes[0]['page_key'] === 'news' && $nodes[1]['page_key'] === 'home';
            });
    }

    public function test_move_down(): void
    {
        $tree = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('moveDown', 0)
            ->assertSet('nodes', function ($nodes) {
                return $nodes[0]['page_key'] === 'news' && $nodes[1]['page_key'] === 'home';
            });
    }

    // -----------------------------------------------------------------------
    // Placement
    // -----------------------------------------------------------------------

    public function test_set_placement(): void
    {
        $tree = [
            ['id' => 'page.about', 'type' => 'page', 'label_en' => 'About', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'about', 'module' => null],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('setPlacement', 'page.about', 'footer')
            ->assertSet('nodes', fn ($nodes) => $nodes[0]['placement'] === 'footer');
    }

    public function test_set_placement_ignores_invalid_values(): void
    {
        $tree = [
            ['id' => 'page.about', 'type' => 'page', 'label_en' => 'About', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'about', 'module' => null],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('setPlacement', 'page.about', 'invalid')
            ->assertSet('nodes', fn ($nodes) => $nodes[0]['placement'] === 'navbar');
    }

    // -----------------------------------------------------------------------
    // Drag-and-drop: applyTreeOrder (single source-of-truth from DOM)
    // -----------------------------------------------------------------------

    public function test_apply_tree_order_reorders_within_navbar(): void
    {
        $tree = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('applyTreeOrder', [
                ['id' => 'page.news', 'placement' => 'navbar', 'children' => []],
                ['id' => 'page.home', 'placement' => 'navbar', 'children' => []],
            ])
            ->assertSet('nodes', fn ($nodes) => $nodes[0]['page_key'] === 'news' && $nodes[1]['page_key'] === 'home');
    }

    public function test_apply_tree_order_moves_node_between_navbar_and_footer(): void
    {
        $tree = [
            ['id' => 'page.about', 'type' => 'page', 'label_en' => 'About', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'about', 'module' => null],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('applyTreeOrder', [
                ['id' => 'page.about', 'placement' => 'footer', 'children' => []],
            ])
            ->assertSet('nodes', fn ($nodes) => $nodes[0]['placement'] === 'footer');
    }

    public function test_apply_tree_order_nests_page_under_dropdown(): void
    {
        $tree = [
            ['id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'children' => []],
            ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('applyTreeOrder', [
                ['id' => 'dropdown.more', 'placement' => 'navbar', 'children' => ['page.news']],
            ])
            ->assertSet('nodes', function ($nodes) {
                if (count($nodes) !== 1 || $nodes[0]['type'] !== 'dropdown') {
                    return false;
                }
                $children = $nodes[0]['children'];

                return count($children) === 1
                    && $children[0]['page_key'] === 'news'
                    && ! array_key_exists('placement', $children[0]); // children inherit placement
            });
    }

    public function test_apply_tree_order_unnests_child_to_top_level_with_zone_placement(): void
    {
        $tree = [
            [
                'id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true,
                'children' => [
                    ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
                ],
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        // Drag the child out of the dropdown into the footer zone as a top-level node.
        Livewire::test(MenuBuilder::class)
            ->call('applyTreeOrder', [
                ['id' => 'dropdown.more', 'placement' => 'navbar', 'children' => []],
                ['id' => 'page.news', 'placement' => 'footer', 'children' => []],
            ])
            ->assertSet('nodes', function ($nodes) {
                if (count($nodes) !== 2) {
                    return false;
                }

                return empty($nodes[0]['children'])
                    && $nodes[1]['type'] === 'page'
                    && $nodes[1]['page_key'] === 'news'
                    && $nodes[1]['placement'] === 'footer';
            });
    }

    public function test_apply_tree_order_rejects_nested_dropdown(): void
    {
        // A dropdown listed as a child of another dropdown must NOT be nested
        // (max one level). It should survive as a top-level node instead of vanishing.
        $tree = [
            ['id' => 'dropdown.a', 'type' => 'dropdown', 'label_en' => 'A', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'children' => []],
            ['id' => 'dropdown.b', 'type' => 'dropdown', 'label_en' => 'B', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'children' => []],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('applyTreeOrder', [
                ['id' => 'dropdown.a', 'placement' => 'navbar', 'children' => ['dropdown.b']],
            ])
            ->assertSet('nodes', function ($nodes) {
                $ids = collect($nodes)->pluck('id')->all();
                $a = collect($nodes)->firstWhere('id', 'dropdown.a');

                // dropdown.b must not be nested under dropdown.a …
                $bNotNested = empty($a['children']);
                // … and must not be lost.
                $bSurvives = in_array('dropdown.b', $ids, true);

                return $bNotNested && $bSurvives;
            });
    }

    public function test_apply_tree_order_preserves_node_data(): void
    {
        $tree = [
            ['id' => 'link.blog', 'type' => 'link', 'label_en' => 'Blog', 'label_ne' => 'ब्लग', 'placement' => 'navbar', 'visible' => false, 'url' => 'https://blog.example.com', 'open_in_new' => true],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('applyTreeOrder', [
                ['id' => 'link.blog', 'placement' => 'footer', 'children' => []],
            ])
            ->assertSet('nodes', function ($nodes) {
                $n = $nodes[0];

                return $n['type'] === 'link'
                    && $n['label_en'] === 'Blog'
                    && $n['label_ne'] === 'ब्लग'
                    && $n['url'] === 'https://blog.example.com'
                    && $n['open_in_new'] === true
                    && $n['visible'] === false
                    && $n['placement'] === 'footer';
            });
    }

    public function test_apply_tree_order_ignores_unknown_ids(): void
    {
        $tree = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('applyTreeOrder', [
                ['id' => 'page.ghost', 'placement' => 'navbar', 'children' => []],
                ['id' => 'page.home', 'placement' => 'navbar', 'children' => ['child.ghost']],
            ])
            ->assertSet('nodes', function ($nodes) {
                return count($nodes) === 1 && $nodes[0]['page_key'] === 'home';
            });
    }

    // -----------------------------------------------------------------------
    // Edit bilingual labels
    // -----------------------------------------------------------------------

    public function test_edit_bilingual_labels(): void
    {
        $tree = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('startEdit', 'page.home')
            ->assertSet('editingId', 'page.home')
            ->set('editLabelEn', 'Homepage')
            ->set('editLabelNe', 'मुख्य पृष्ठ')
            ->call('saveEdit')
            ->assertSet('editingId', null)
            ->assertSet('nodes', fn ($nodes) => $nodes[0]['label_en'] === 'Homepage' && $nodes[0]['label_ne'] === 'मुख्य पृष्ठ');
    }

    // -----------------------------------------------------------------------
    // Toggle visibility
    // -----------------------------------------------------------------------

    public function test_toggle_visible(): void
    {
        $tree = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('toggleVisible', 'page.home')
            ->assertSet('nodes', fn ($nodes) => $nodes[0]['visible'] === false)
            ->call('toggleVisible', 'page.home')
            ->assertSet('nodes', fn ($nodes) => $nodes[0]['visible'] === true);
    }

    // -----------------------------------------------------------------------
    // Delete
    // -----------------------------------------------------------------------

    public function test_delete_node(): void
    {
        $tree = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'home', 'module' => null],
            ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '', 'placement' => 'navbar', 'visible' => true, 'page_key' => 'news', 'module' => null],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('deleteNode', 'page.home')
            ->assertSet('nodes', function ($nodes) {
                return count($nodes) === 1 && $nodes[0]['page_key'] === 'news';
            });
    }

    public function test_delete_child_from_dropdown(): void
    {
        $tree = [
            [
                'id' => 'dropdown.more',
                'type' => 'dropdown',
                'label_en' => 'More',
                'label_ne' => '',
                'placement' => 'navbar',
                'visible' => true,
                'children' => [
                    ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '', 'visible' => true, 'page_key' => 'news', 'module' => null],
                    ['id' => 'page.about', 'type' => 'page', 'label_en' => 'About', 'label_ne' => '', 'visible' => true, 'page_key' => 'about', 'module' => null],
                ],
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('deleteChild', 0, 0)
            ->assertSet('nodes', function ($nodes) {
                $dropdown = $nodes[0];

                return count($dropdown['children']) === 1
                    && $dropdown['children'][0]['page_key'] === 'about';
            });
    }

    // -----------------------------------------------------------------------
    // Persist
    // -----------------------------------------------------------------------

    public function test_save_persists_to_app_setting(): void
    {
        AppSetting::query()->where('key', 'cms.menu_config')->delete();
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('openAddForm', 'page')
            ->set('addPageKey', 'home')
            ->set('addPlacement', 'navbar')
            ->call('addPageNode')
            ->call('save');

        $setting = AppSetting::query()->where('key', 'cms.menu_config')->first();
        $this->assertNotNull($setting);
        $tree = $setting->value_json;
        $this->assertIsArray($tree);

        $found = collect($tree)->firstWhere('page_key', 'home');
        $this->assertNotNull($found, 'Saved tree must contain the home page node');
    }

    // -----------------------------------------------------------------------
    // Permission gate
    // -----------------------------------------------------------------------

    public function test_admin_without_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new MenuBuilder;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // -----------------------------------------------------------------------
    // Nest-on-drop (nestUnder) + dropdown edit (attach/detach + manual add)
    // -----------------------------------------------------------------------

    public function test_nest_under_moves_top_level_into_dropdown_target(): void
    {
        $tree = [
            [
                'id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'children' => [],
            ],
            [
                'id' => 'page.about', 'type' => 'page', 'label_en' => 'About', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'page_key' => 'about', 'module' => null,
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('nestUnder', 'page.about', 'dropdown.more')
            ->assertSet('nodes', function ($nodes) {
                if (count($nodes) !== 1) {
                    return false;
                }
                $dropdown = $nodes[0];

                return $dropdown['id'] === 'dropdown.more'
                    && count($dropdown['children']) === 1
                    && $dropdown['children'][0]['id'] === 'page.about';
            });
    }

    public function test_nest_under_auto_converts_page_target_to_dropdown(): void
    {
        $tree = [
            [
                'id' => 'page.about', 'type' => 'page', 'label_en' => 'About', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'page_key' => 'about', 'module' => null,
            ],
            [
                'id' => 'link.faq', 'type' => 'link', 'label_en' => 'FAQ', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'url' => 'https://example.test/faq', 'open_in_new' => false,
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('nestUnder', 'link.faq', 'page.about')
            ->assertSet('nodes', function ($nodes) {
                if (count($nodes) !== 1) {
                    return false;
                }
                $converted = $nodes[0];

                if ($converted['id'] !== 'page.about' || $converted['type'] !== 'dropdown') {
                    return false;
                }

                if ($converted['label_en'] !== 'About' || $converted['placement'] !== 'navbar') {
                    return false;
                }

                if (count($converted['children']) !== 2) {
                    return false;
                }

                // Original "About" payload preserved as the first child
                $first = $converted['children'][0];
                $second = $converted['children'][1];

                return ($first['type'] ?? '') === 'page'
                    && ($first['page_key'] ?? null) === 'about'
                    && ($second['id'] ?? '') === 'link.faq';
            });
    }

    public function test_nest_under_rejects_dropdown_source(): void
    {
        $tree = [
            [
                'id' => 'dropdown.a', 'type' => 'dropdown', 'label_en' => 'A', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'children' => [],
            ],
            [
                'id' => 'dropdown.b', 'type' => 'dropdown', 'label_en' => 'B', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'children' => [],
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('nestUnder', 'dropdown.a', 'dropdown.b')
            ->assertSet('nodes', function ($nodes) {
                // Tree unchanged
                return count($nodes) === 2
                    && $nodes[0]['id'] === 'dropdown.a'
                    && $nodes[1]['id'] === 'dropdown.b';
            });
    }

    public function test_save_edit_dropdown_attaches_existing_top_level_item_as_child(): void
    {
        $tree = [
            [
                'id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'children' => [],
            ],
            [
                'id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages',
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('startEdit', 'dropdown.more')
            ->set('editLabelEn', 'More')
            ->set('editChildIds', ['page.news'])
            ->call('saveEdit')
            ->assertSet('nodes', function ($nodes) {
                if (count($nodes) !== 1) {
                    return false;
                }
                $dropdown = $nodes[0];

                return $dropdown['id'] === 'dropdown.more'
                    && count($dropdown['children']) === 1
                    && $dropdown['children'][0]['id'] === 'page.news';
            });
    }

    public function test_save_edit_dropdown_detaches_unticked_child_back_to_top_level(): void
    {
        $tree = [
            [
                'id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true,
                'children' => [
                    ['id' => 'page.news', 'type' => 'page', 'label_en' => 'News', 'label_ne' => '', 'visible' => true, 'page_key' => 'news', 'module' => 'cms_pages'],
                ],
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('startEdit', 'dropdown.more')
            ->set('editLabelEn', 'More')
            ->set('editChildIds', [])
            ->call('saveEdit')
            ->assertSet('nodes', function ($nodes) {
                if (count($nodes) !== 2) {
                    return false;
                }

                return $nodes[0]['id'] === 'dropdown.more'
                    && empty($nodes[0]['children'])
                    && $nodes[1]['id'] === 'page.news'
                    && ($nodes[1]['placement'] ?? null) === 'navbar';
            });
    }

    public function test_add_manual_child_link_writes_into_editing_dropdown(): void
    {
        $tree = [
            [
                'id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'children' => [],
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('startEdit', 'dropdown.more')
            ->set('editNewChildLabelEn', 'Helpdesk')
            ->set('editNewChildLabelNe', 'सहायता')
            ->set('editNewChildUrl', 'https://help.example.test')
            ->set('editNewChildOpenInNew', true)
            ->call('addManualChildLink')
            ->assertSet('editNewChildLabelEn', '')
            ->assertSet('editNewChildUrl', '')
            ->assertSet('nodes', function ($nodes) {
                $dropdown = $nodes[0];

                if (count($dropdown['children']) !== 1) {
                    return false;
                }
                $child = $dropdown['children'][0];

                return ($child['type'] ?? '') === 'link'
                    && ($child['label_en'] ?? '') === 'Helpdesk'
                    && ($child['url'] ?? '') === 'https://help.example.test'
                    && ($child['open_in_new'] ?? false) === true;
            });
    }

    public function test_add_manual_child_link_validates_url(): void
    {
        $tree = [
            [
                'id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '',
                'placement' => 'navbar', 'visible' => true, 'children' => [],
            ],
        ];
        AppSetting::updateValue('cms.menu_config', ['value_json' => $tree]);
        Settings::flushCache();

        Livewire::test(MenuBuilder::class)
            ->call('startEdit', 'dropdown.more')
            ->set('editNewChildLabelEn', 'Bad')
            ->set('editNewChildUrl', 'not-a-url')
            ->call('addManualChildLink')
            ->assertHasErrors(['editNewChildUrl' => 'url']);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function actingAsAdminWithPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                'group' => 'cms',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
