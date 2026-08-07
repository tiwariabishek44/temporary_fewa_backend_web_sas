<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Models\TenantCustomPage;
use App\Support\Cms\MenuTree;
use App\Support\Cms\NavLinkResolver;
use App\Support\Settings\Settings;
use App\View\Components\Public\Footer;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Custom pages join the tenant menu system as `custom:{slug}` page keys:
 * published pages appear in the menu-builder picker and resolve to
 * /pages/{slug} navbar links; unpublished/deleted pages silently drop their
 * link (no broken navbar entries, menu config untouched).
 */
class CustomPageMenuTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('menupagesco');

        // The published-slug memo is static (per-request cache); flush between
        // tests since the test process outlives many "requests".
        MenuTree::flushCustomPageMemo();
    }

    protected function tearDown(): void
    {
        MenuTree::flushCustomPageMemo();
        parent::tearDown();
    }

    private function makeCustomPageNode(string $slug): array
    {
        return [
            'id' => 'page.custom:'.$slug,
            'type' => 'page',
            'label_en' => 'Our History',
            'label_ne' => 'Our History',
            'placement' => 'navbar',
            'visible' => true,
            'page_key' => 'custom:'.$slug,
            'module' => null,
        ];
    }

    public function test_published_pages_appear_in_the_picker_list(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History', 'slug' => 'our-history', 'is_published' => true,
        ]);
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Draft Page', 'slug' => 'draft-page', 'is_published' => false,
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $entries = MenuTree::customPagesForCurrentTenant();

            $this->assertSame([
                [
                    'page_key' => 'custom:our-history',
                    'label_en' => 'Our History',
                    'label_ne' => 'Our History',
                    'module' => null,
                ],
            ], $entries);
        } finally {
            tenancy()->end();
        }
    }

    public function test_picker_list_is_empty_outside_tenant_context(): void
    {
        $this->assertSame([], MenuTree::customPagesForCurrentTenant());
    }

    public function test_custom_node_resolves_to_pages_url(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History', 'slug' => 'our-history', 'is_published' => true,
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $links = NavLinkResolver::fromNodes(
                [$this->makeCustomPageNode('our-history')],
                'en',
                ['cms_pages' => true],
            );

            $this->assertCount(1, $links);
            $this->assertSame('Our History', $links[0]['label']);
            $this->assertStringEndsWith('/pages/our-history', $links[0]['href']);
        } finally {
            tenancy()->end();
        }
    }

    public function test_unpublished_page_drops_its_navbar_link(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History', 'slug' => 'our-history', 'is_published' => false,
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $links = NavLinkResolver::fromNodes(
                [$this->makeCustomPageNode('our-history')],
                'en',
                ['cms_pages' => true],
            );

            $this->assertSame([], $links);
        } finally {
            tenancy()->end();
        }
    }

    public function test_deleted_page_drops_its_navbar_link(): void
    {
        // Menu node references a slug that no longer exists at all.
        try {
            tenancy()->initialize($this->tenant);

            $links = NavLinkResolver::fromNodes(
                [$this->makeCustomPageNode('vanished')],
                'en',
                ['cms_pages' => true],
            );

            $this->assertSame([], $links);
        } finally {
            tenancy()->end();
        }
    }

    public function test_static_known_pages_are_unaffected(): void
    {
        $keys = array_column(MenuTree::knownPages(), 'page_key');

        $this->assertContains('home', $keys);
        $this->assertContains('contact', $keys);
        $this->assertNotContains('custom:our-history', $keys); // static list stays static
    }

    /**
     * Seed cms.menu_config with a single footer-placed custom-page node, then
     * render the Footer component and return its resolved quick-link hrefs.
     * Runs entirely inside tenant context so the cms.menu_config AppSetting
     * (tenant DB) and the published-page lookup (central DB) both resolve.
     *
     * @return array<int, array{label: string, href: string}>
     */
    private function footerLinksForCustomNode(string $slug): array
    {
        tenancy()->initialize($this->tenant);

        AppSetting::updateValue('cms.menu_config', [
            'value_json' => [
                [
                    'id' => 'page.custom:'.$slug,
                    'type' => 'page',
                    'label_en' => 'Our History',
                    'label_ne' => 'Our History',
                    'placement' => 'footer',
                    'visible' => true,
                    'page_key' => 'custom:'.$slug,
                    'module' => null,
                ],
            ],
        ]);
        Settings::flushCache();

        return (new Footer)->render()->getData()['quickLinks'];
    }

    public function test_published_custom_page_resolves_in_footer_placement(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History', 'slug' => 'our-history', 'is_published' => true,
        ]);

        try {
            $quickLinks = $this->footerLinksForCustomNode('our-history');

            $link = collect($quickLinks)->firstWhere('label', 'Our History');
            $this->assertNotNull($link, 'Published custom page must appear in footer quick links');
            $this->assertStringEndsWith('/pages/our-history', $link['href']);
        } finally {
            tenancy()->end();
        }
    }

    public function test_unpublished_custom_page_drops_its_footer_link(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History', 'slug' => 'our-history', 'is_published' => false,
        ]);

        try {
            $quickLinks = $this->footerLinksForCustomNode('our-history');

            $link = collect($quickLinks)->firstWhere('label', 'Our History');
            $this->assertNull($link, 'Unpublished custom page must NOT appear in footer quick links');
        } finally {
            tenancy()->end();
        }
    }
}
