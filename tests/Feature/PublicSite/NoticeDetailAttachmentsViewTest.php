<?php

namespace Tests\Feature\PublicSite;

use Illuminate\Support\Facades\View;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Renders the public notice detail view (public.notices.show) and asserts the
 * attachment section partitions images (inline + lightbox) from non-image
 * files (download cards), and that the vanilla-JS lightbox markup/script is
 * present only when there is at least one image.
 */
class NoticeDetailAttachmentsViewTest extends TestCase
{
    use RefreshDatabase;

    private function render(array $notice): string
    {
        return View::make('public.notices.show', ['notice' => $notice, 'model' => null])->render();
    }

    public function test_image_attachments_render_inline_with_lightbox_triggers(): void
    {
        $html = $this->render([
            'title' => 'Annual Gathering',
            'body' => '<p>Body</p>',
            'published_at' => null,
            'valid_to' => null,
            'attachments' => [
                [
                    'id' => 1,
                    'url' => 'https://cdn.example/poster.png',
                    'caption' => 'Event poster',
                    'file_name' => 'poster.png',
                    'mime_type' => 'image/png',
                    'is_image' => true,
                ],
            ],
        ]);

        // Inline image, lightbox trigger (button), not a download card.
        $this->assertStringContainsString('https://cdn.example/poster.png', $html);
        $this->assertStringContainsString('data-notice-lightbox', $html);
        $this->assertStringContainsString('data-lightbox-src="https://cdn.example/poster.png"', $html);
        $this->assertStringContainsString('cursor-zoom-in', $html);
        $this->assertStringContainsString('Event poster', $html);
        $this->assertStringContainsString(__('notices.public.show.images_heading'), $html);

        // Lightbox overlay + script rendered (script pushed to the scripts stack,
        // which the public layout flushes at end of <body>).
        $this->assertStringContainsString('id="notice-lightbox"', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);
        $this->assertStringContainsString("document.getElementById('notice-lightbox')", $html);
    }

    public function test_non_image_attachments_render_as_download_cards(): void
    {
        $html = $this->render([
            'title' => 'Annual Gathering',
            'body' => '<p>Body</p>',
            'published_at' => null,
            'valid_to' => null,
            'attachments' => [
                [
                    'id' => 2,
                    'url' => 'https://cdn.example/circular.pdf',
                    'caption' => 'Circular',
                    'file_name' => 'circular.pdf',
                    'mime_type' => 'application/pdf',
                    'is_image' => false,
                ],
            ],
        ]);

        // Download card (anchor with target=_blank), shows file name + files heading.
        $this->assertStringContainsString('href="https://cdn.example/circular.pdf"', $html);
        $this->assertStringContainsString('circular.pdf', $html);
        $this->assertStringContainsString(__('notices.public.show.files_heading'), $html);

        // No lightbox triggers / overlay when there are no images.
        $this->assertStringNotContainsString('data-notice-lightbox', $html);
        $this->assertStringNotContainsString('id="notice-lightbox"', $html);
    }

    public function test_mixed_attachments_split_into_both_sections(): void
    {
        $html = $this->render([
            'title' => 'Annual Gathering',
            'body' => '<p>Body</p>',
            'published_at' => null,
            'valid_to' => null,
            'attachments' => [
                [
                    'id' => 1,
                    'url' => 'https://cdn.example/poster.png',
                    'caption' => 'Poster',
                    'file_name' => 'poster.png',
                    'mime_type' => 'image/png',
                    'is_image' => true,
                ],
                [
                    'id' => 2,
                    'url' => 'https://cdn.example/circular.pdf',
                    'caption' => 'Circular',
                    'file_name' => 'circular.pdf',
                    'mime_type' => 'application/pdf',
                    'is_image' => false,
                ],
            ],
        ]);

        $this->assertStringContainsString(__('notices.public.show.images_heading'), $html);
        $this->assertStringContainsString(__('notices.public.show.files_heading'), $html);
        $this->assertStringContainsString('data-lightbox-src="https://cdn.example/poster.png"', $html);
        $this->assertStringContainsString('href="https://cdn.example/circular.pdf"', $html);
    }
}
