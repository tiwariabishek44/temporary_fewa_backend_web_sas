<?php

namespace Tests\Feature\Api\V1;

use App\Models\AdminUser;
use App\Models\News;
use App\Models\Notice;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track B2 — GET /api/v1/site/ticker
 *
 * Verifies:
 *   1. Returns 200 with data.items array.
 *   2. Items have the required shape (type, title, url, published_at).
 *   3. Only published items appear.
 *   4. Both news and notices are merged.
 *   5. No auth required (public endpoint).
 */
class TickerApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_returns_200_with_items_array(): void
    {
        $this->getJson('/api/v1/site/ticker')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'items',
                ],
            ]);
    }

    public function test_returns_merged_news_and_notices(): void
    {
        $adminUser = AdminUser::factory()->create();

        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now()->subHour(),
            'title_en' => 'Published News',
            'slug' => 'published-news',
        ]);

        Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now()->subMinutes(30),
            'created_by' => $adminUser->id,
            'title_en' => 'Published Notice',
        ]);

        $response = $this->getJson('/api/v1/site/ticker')->assertOk();

        $items = $response->json('data.items');

        $this->assertNotEmpty($items);

        $types = array_unique(array_column($items, 'type'));
        sort($types);

        $this->assertContains('news', $types);
        $this->assertContains('notice', $types);
    }

    public function test_items_have_required_shape(): void
    {
        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'title_en' => 'Shape Test News',
            'slug' => 'shape-test-news',
        ]);

        $response = $this->getJson('/api/v1/site/ticker')->assertOk();

        $items = $response->json('data.items');
        $this->assertNotEmpty($items);

        $item = $items[0];
        $this->assertArrayHasKey('type', $item);
        $this->assertArrayHasKey('title', $item);
        $this->assertArrayHasKey('url', $item);
        $this->assertArrayHasKey('published_at', $item);
    }

    public function test_drafts_not_included(): void
    {
        News::factory()->create([
            'publish_status' => 'draft',
            'published_at' => null,
            'title_en' => 'Draft News Should Not Appear',
            'slug' => 'draft-news',
        ]);

        $response = $this->getJson('/api/v1/site/ticker')->assertOk();

        $items = $response->json('data.items');
        $titles = array_column($items, 'title');

        $this->assertNotContains('Draft News Should Not Appear', $titles);
    }

    public function test_endpoint_is_public_no_auth_required(): void
    {
        // Call without any authentication headers
        $this->getJson('/api/v1/site/ticker')
            ->assertOk();
    }

    public function test_accepts_lang_query_parameter(): void
    {
        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'title_en' => 'English Title',
            'title_ne' => 'नेपाली शीर्षक',
            'slug' => 'bilingual-news',
        ]);

        $responseEn = $this->getJson('/api/v1/site/ticker?lang=en')->assertOk();
        $responseNe = $this->getJson('/api/v1/site/ticker?lang=ne')->assertOk();

        $itemsEn = $responseEn->json('data.items');
        $itemsNe = $responseNe->json('data.items');

        $newsEn = collect($itemsEn)->firstWhere('type', 'news');
        $newsNe = collect($itemsNe)->firstWhere('type', 'news');

        $this->assertNotNull($newsEn);
        $this->assertNotNull($newsNe);
        $this->assertEquals('English Title', $newsEn['title']);
        $this->assertEquals('नेपाली शीर्षक', $newsNe['title']);
    }
}
