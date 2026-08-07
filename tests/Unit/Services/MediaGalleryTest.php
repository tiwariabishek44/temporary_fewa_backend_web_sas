<?php

namespace Tests\Unit\Services;

use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use App\Services\PublicSite\MediaGallery;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaGalleryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_list_albums_prioritises_featured_and_locale(): void
    {
        $service = app(MediaGallery::class);

        $featuredCover = $this->createFile('media/unit-featured.jpg');
        $regularCover = $this->createFile('media/unit-regular.jpg');

        $featured = MediaAlbum::factory()->published()->create([
            'title_en' => 'Featured Album',
            'title_ne' => 'विशेष अल्बम',
            'is_featured' => true,
            'order_index' => 20,
            'cover_file_id' => $featuredCover->id,
        ]);

        $regular = MediaAlbum::factory()->published()->create([
            'title_en' => 'Regular Album',
            'title_ne' => 'सामान्य अल्बम',
            'is_featured' => false,
            'order_index' => 10,
            'cover_file_id' => $regularCover->id,
        ]);

        $listing = $service->listAlbums('ne', true, 20);

        $this->assertSame('विशेष अल्बम', $listing['items'][0]['title']);
        $this->assertSame('सामान्य अल्बम', $listing['items'][1]['title']);
    }

    public function test_album_detail_falls_back_to_first_item_when_no_cover(): void
    {
        $service = app(MediaGallery::class);

        $album = MediaAlbum::factory()->published()->create([
            'title_en' => 'No Cover Album',
            'cover_file_id' => null,
        ]);

        $file = $this->createFile('media/unit-item.jpg');

        MediaItem::factory()->create([
            'media_album_id' => $album->id,
            'file_id' => $file->id,
            'is_active' => true,
            'order_index' => 1,
        ]);

        $detail = $service->albumDetail($album, 'en');

        $this->assertNotNull($detail['cover_url']);
        $this->assertSame($detail['cover_url'], $detail['items'][0]['image_url']);
    }

    private function createFile(string $path): File
    {
        Storage::disk('public')->put($path, 'pixel');

        return File::factory()->create([
            'disk' => 'public',
            'path' => $path,
            'meta_json' => [
                'thumbnails' => ['square' => $path],
            ],
        ]);
    }
}
