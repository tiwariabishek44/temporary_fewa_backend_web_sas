<?php

namespace Tests\Feature\Marketing;

use App\Models\LandingPage;
use App\Models\LandingPageSection;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ContentPagesTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private function host(): string
    {
        $hosts = config('tenancy.central_domains', []);
        if (empty($hosts)) {
            config(['tenancy.central_domains' => ['localhost']]);
            return 'localhost';
        }
        return $hosts[0];
    }

    public function test_unpublished_page_returns_404(): void
    {
        LandingPage::create([
            'slug' => 'about',
            'title' => 'About',
            'is_published' => false,
            'is_system' => true,
        ]);

        $this->get('http://' . $this->host() . '/about')
            ->assertStatus(404);
    }

    public function test_published_page_renders_with_visible_sections_only(): void
    {
        $page = LandingPage::create([
            'slug' => 'about',
            'title' => 'About FewaOMS',
            'is_published' => true,
            'is_system' => true,
        ]);

        LandingPageSection::create([
            'page_id' => $page->id,
            'type' => 'text',
            'title' => 'visible-section',
            'content' => ['title' => 'Hello world', 'body' => 'Public block.'],
            'sort_order' => 1,
            'is_visible' => true,
        ]);

        LandingPageSection::create([
            'page_id' => $page->id,
            'type' => 'text',
            'title' => 'hidden-section',
            'content' => ['body' => 'You should not see this.'],
            'sort_order' => 2,
            'is_visible' => false,
        ]);

        $response = $this->get('http://' . $this->host() . '/about');

        $response->assertStatus(200);
        $response->assertSee('About FewaOMS');
        $response->assertSee('Public block.');
        $response->assertDontSee('You should not see this.');
    }

    public function test_published_page_resolves_bilingual_content(): void
    {
        $page = LandingPage::create([
            'slug' => 'about',
            'title' => 'About',
            'is_published' => true,
            'is_system' => true,
        ]);

        LandingPageSection::create([
            'page_id' => $page->id,
            'type' => 'text',
            'content' => [
                'title' => ['en' => 'Hello', 'ne' => 'नमस्ते'],
                'body' => ['en' => 'English text', 'ne' => 'नेपाली पाठ'],
            ],
            'sort_order' => 1,
            'is_visible' => true,
        ]);

        $this->get('http://' . $this->host() . '/about?lang=ne')
            ->assertStatus(200)
            ->assertSee('नमस्ते')
            ->assertSee('नेपाली पाठ')
            ->assertDontSee('English text');
    }
}
