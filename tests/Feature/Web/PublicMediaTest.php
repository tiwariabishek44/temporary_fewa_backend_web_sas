<?php

namespace Tests\Feature\Web;

use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicMediaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_media_index_shows_published_albums(): void
    {
        $cover = $this->createFile('media-gallery/cover.jpg');

        $album = MediaAlbum::factory()
            ->published()
            ->create([
                'title_en' => 'Annual General Meeting',
                'title_ne' => 'वार्षिक साधारणसभा',
                'description_en' => 'Highlights from AGM.',
                'description_ne' => 'वार्षिक साधारणसभाका झलक।',
                'is_featured' => true,
                'order_index' => 10,
                'cover_file_id' => $cover->id,
            ]);

        $itemFile = $this->createFile('media-gallery/item-1.jpg');

        MediaItem::factory()->create([
            'media_album_id' => $album->id,
            'file_id' => $itemFile->id,
            'order_index' => 10,
            'is_active' => true,
            'title_en' => 'Opening Ceremony',
        ]);

        // Draft album should be hidden
        MediaAlbum::factory()->create([
            'title_en' => 'Draft Album',
            'publish_status' => 'draft',
        ]);

        $response = $this->get('/media');

        $response->assertOk()
            ->assertSee('Annual General Meeting', false)
            ->assertDontSee('Draft Album', false)
            ->assertSee(__('media.public.labels.featured'), false);
    }

    public function test_media_detail_shows_items_in_requested_locale(): void
    {
        $cover = $this->createFile('media-gallery/detail-cover.jpg');
        $album = MediaAlbum::factory()->published()->create([
            'title_en' => 'Safety Workshop',
            'title_ne' => 'सुरक्षा कार्यशाला',
            'description_en' => 'Compliance and safety recap.',
            'description_ne' => 'अनुपालन तथा सुरक्षा पुनरावलोकन।',
            'cover_file_id' => $cover->id,
        ]);

        $itemFile = $this->createFile('media-gallery/detail-item.jpg');

        MediaItem::factory()->create([
            'media_album_id' => $album->id,
            'file_id' => $itemFile->id,
            'title_en' => 'Trainer briefing',
            'title_ne' => 'प्रशिक्षक परिचय',
            'order_index' => 5,
            'is_active' => true,
        ]);

        $slug = Str::slug('Safety Workshop');

        $this->withCookie('fewaoms_locale', 'ne')
            ->get("/media/{$album->id}-{$slug}")
            ->assertOk()
            ->assertSee('सुरक्षा कार्यशाला', false)
            ->assertSee('प्रशिक्षक परिचय', false);
    }

    public function test_unpublished_album_returns_not_found(): void
    {
        $album = MediaAlbum::factory()->create([
            'publish_status' => 'draft',
            'title_en' => 'Hidden Album',
        ]);

        $slug = Str::slug('Hidden Album');

        $this->get("/media/{$album->id}-{$slug}")->assertNotFound();
    }

    private function createFile(string $path): File
    {
        if (File::query()->where('path', $path)->exists()) {
            $path = Str::uuid().'.jpg';
        }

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
