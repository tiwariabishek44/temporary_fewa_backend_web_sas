<?php

namespace Tests\Feature\Seeders;

use App\Models\MediaAlbum;
use App\Models\MediaItem;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MediaGallerySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_gallery_seeder_creates_albums_and_items(): void
    {
        $this->seed(\Database\Seeders\MediaGallerySeeder::class);

        $album = MediaAlbum::query()->where('title_en', 'Annual General Meeting 2081')->first();

        $this->assertNotNull($album);
        $this->assertEquals('published', $album->publish_status);
        $this->assertTrue(
            MediaItem::query()
                ->where('media_album_id', $album->id)
                ->where('is_active', true)
                ->exists()
        );
    }
}
