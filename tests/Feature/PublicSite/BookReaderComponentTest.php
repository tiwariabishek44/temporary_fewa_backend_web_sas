<?php

namespace Tests\Feature\PublicSite;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class BookReaderComponentTest extends TestCase
{
    private function render(array $attrs): string
    {
        return Blade::render('<x-public.book-reader :source="$source" :title="$title" />', $attrs);
    }

    public function test_renders_container_with_data_attributes(): void
    {
        $html = $this->render([
            'source' => ['type' => 'pdf', 'url' => 'https://example.test/doc.pdf'],
            'title' => 'Policy 2026',
        ]);
        $this->assertStringContainsString('data-book-reader', $html);
        $this->assertStringContainsString('data-reader-type="pdf"', $html);
        $this->assertStringContainsString('https://example.test/doc.pdf', $html);
    }

    public function test_renders_nojs_fallback_download_link(): void
    {
        $html = $this->render([
            'source' => ['type' => 'pdf', 'url' => 'https://example.test/doc.pdf'],
            'title' => 'Policy 2026',
        ]);
        $this->assertStringContainsString('data-reader-fallback', $html);
        $this->assertStringContainsString('href="https://example.test/doc.pdf"', $html);
    }

    public function test_images_source_lists_each_image_in_fallback(): void
    {
        $html = $this->render([
            'source' => ['type' => 'images', 'urls' => ['https://example.test/a.jpg', 'https://example.test/b.jpg']],
            'title' => 'Gallery',
        ]);
        $this->assertStringContainsString('data-reader-type="images"', $html);
        $this->assertStringContainsString('https://example.test/a.jpg', $html);
        $this->assertStringContainsString('https://example.test/b.jpg', $html);
    }

    public function test_xss_title_is_escaped_in_data_attribute(): void
    {
        $html = $this->render([
            'source' => ['type' => 'pdf', 'url' => 'https://example.test/doc.pdf'],
            'title' => '" onmouseover="alert(1)',
        ]);
        $this->assertStringContainsString('data-reader-title="&quot; onmouseover=&quot;alert(1)"', $html);
        $this->assertStringNotContainsString(' onmouseover="alert', $html);
    }
}
