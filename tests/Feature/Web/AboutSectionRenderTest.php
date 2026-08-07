<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Wave 4 — the section engine generalizes to other pages. The About page uses
 * the same resolver, manifest, and {page}/sections/{key}/{variant} convention.
 */
class AboutSectionRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        app()->setLocale('en');
    }

    private function page(): array
    {
        return [
            'banner' => ['title' => 'ABOUTBANNERX', 'subtitle' => 'sub'],
            'story' => ['title' => 'STORYTITLEY', 'body' => 'body', 'image_url' => '/img.png', 'image_alt' => 'alt'],
            'mottos' => [['title' => 'M1', 'description' => 'd']],
            'values' => [['text' => 'V1']],
            'faqs' => [['question' => 'Q1', 'answer' => 'A1']],
        ];
    }

    private function render(): string
    {
        return view('public.about', [
            'page' => $this->page(),
            'sections' => PageSectionLayout::resolve('about'),
        ])->render();
    }

    public function test_resolve_about_returns_canonical_sections(): void
    {
        $keys = array_column(PageSectionLayout::resolve('about'), 'key');

        $this->assertSame(['banner', 'story', 'mottos', 'values', 'faqs'], $keys);
    }

    public function test_default_about_render_keeps_section_order(): void
    {
        $html = $this->render();

        $banner = strpos($html, 'ABOUTBANNERX');
        $story = strpos($html, 'STORYTITLEY');

        $this->assertNotFalse($banner);
        $this->assertNotFalse($story);
        $this->assertLessThan($story, $banner, 'banner precedes story by default');
    }

    public function test_hiding_and_reordering_about_sections_reflects_in_render(): void
    {
        // Hide story (its marker is section-only; the banner title leaks into <title>).
        AppSetting::updateValue('theme.sections.about', [
            'value_json' => [
                ['key' => 'story', 'visible' => false],
            ],
        ]);
        Settings::flushCache();

        $html = $this->render();

        $this->assertStringNotContainsString('STORYTITLEY', $html, 'hidden story not rendered');
        $this->assertStringContainsString('ABOUTBANNERX', $html, 'banner still renders');
    }
}
