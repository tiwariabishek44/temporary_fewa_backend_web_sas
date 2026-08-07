<?php

namespace Tests\Unit\Services\PublicSite;

use App\Models\File;
use App\Models\Notice;
use App\Services\PublicSite\NoticeBoard;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NoticeBoardAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_detail_exposes_mime_type_and_is_image_flag_per_attachment(): void
    {
        Cache::flush();

        $notice = Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        $imageFile = File::factory()->create([
            'mime_type' => 'image/png',
            'original_name' => 'poster.png',
        ]);
        $pdfFile = File::factory()->create([
            'mime_type' => 'application/pdf',
            'original_name' => 'circular.pdf',
        ]);
        // SVG carries an image/* mime type but can embed script, so it must be
        // treated as a download card (is_image === false), never inlined as <img>.
        $svgFile = File::factory()->create([
            'mime_type' => 'image/svg+xml',
            'original_name' => 'logo.svg',
        ]);

        $imageAttachment = $notice->attachments()->create([
            'file_id' => $imageFile->id,
            'caption_en' => 'Poster',
            'order_index' => 10,
        ]);
        $pdfAttachment = $notice->attachments()->create([
            'file_id' => $pdfFile->id,
            'caption_en' => 'Circular',
            'order_index' => 20,
        ]);
        $svgAttachment = $notice->attachments()->create([
            'file_id' => $svgFile->id,
            'caption_en' => 'Logo',
            'order_index' => 30,
        ]);

        /** @var NoticeBoard $service */
        $service = app(NoticeBoard::class);

        $detail = $service->detail($notice->fresh(), 'en');

        $attachments = collect($detail['attachments'])->keyBy('id');

        $image = $attachments[$imageAttachment->id];
        $this->assertSame('image/png', $image['mime_type']);
        $this->assertTrue($image['is_image']);
        $this->assertSame('poster.png', $image['file_name']);

        $pdf = $attachments[$pdfAttachment->id];
        $this->assertSame('application/pdf', $pdf['mime_type']);
        $this->assertFalse($pdf['is_image']);
        $this->assertSame('circular.pdf', $pdf['file_name']);

        // SVG keeps its mime_type but is NOT treated as an inline image.
        $svg = $attachments[$svgAttachment->id];
        $this->assertSame('image/svg+xml', $svg['mime_type']);
        $this->assertFalse($svg['is_image']);
        $this->assertSame('logo.svg', $svg['file_name']);
    }
}
