<?php

namespace Tests\Feature\Api\V1\Media;

use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MediaAlbumApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // The test host (localhost) is listed in tenancy.central_domains, so
        // a plain getJson('/api/v1/*') 404s under the tenant-api middleware
        // group's PreventAccessFromCentralDomains guard. Bypass the tenancy
        // guards -- same pattern used throughout tests/Feature/Api/V1 (e.g.
        // LegalApiTest, AnnouncementApiTest) and by
        // tests/Feature/SubOrgs/ApiContentScopingTest. This gate predates
        // Sub-Orgs Phase D by months (present since the original multi-
        // tenant-foundation commit) -- this test simply never got the fix
        // applied when it was written. Also picks up RefreshTwoDatabases
        // (previously absent), since a real HTTP round trip through the
        // tenant-api group without transaction wrapping would otherwise
        // commit fixture rows for real and leak them across the suite.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_index_returns_published_albums_in_envelope(): void
    {
        $cover = $this->createFile('media/index-cover.jpg');
        $album = MediaAlbum::factory()->published()->create([
            'title_en' => 'Culture Night',
            'title_ne' => 'सांस्कृतिक साँझ',
            'cover_file_id' => $cover->id,
            'is_featured' => true,
        ]);

        $itemFile = $this->createFile('media/index-item.jpg');
        MediaItem::factory()->create([
            'media_album_id' => $album->id,
            'file_id' => $itemFile->id,
            'is_active' => true,
            'order_index' => 10,
        ]);

        MediaAlbum::factory()->create(['publish_status' => 'draft', 'title_en' => 'Hidden']);

        $response = $this->getJson('/api/v1/media/albums?lang=en');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'items' => [
                        [
                            'id',
                            'title',
                            'cover_url',
                            'items_count',
                        ],
                    ],
                ],
                'meta' => ['next_cursor', 'prev_cursor', 'page_size'],
                'error',
            ])
            ->assertJsonFragment(['title' => 'Culture Night'])
            ->assertJsonMissing(['title' => 'Hidden']);
    }

    public function test_show_returns_album_detail_or_not_found(): void
    {
        $cover = $this->createFile('media/show-cover.jpg');
        $album = MediaAlbum::factory()->published()->create([
            'title_en' => 'Compliance Training',
            'title_ne' => 'अनुपालन तालिम',
            'description_ne' => 'नेपाली विवरण',
            'cover_file_id' => $cover->id,
        ]);

        $itemFile = $this->createFile('media/show-item.jpg');
        MediaItem::factory()->create([
            'media_album_id' => $album->id,
            'file_id' => $itemFile->id,
            'title_ne' => 'नेपाली शीर्षक',
            'is_active' => true,
        ]);

        $response = $this->getJson("/api/v1/media/albums/{$album->id}?lang=ne");

        $response->assertOk()
            ->assertJsonFragment(['title' => 'अनुपालन तालिम'])
            ->assertJsonFragment(['title' => 'नेपाली शीर्षक']);

        $draft = MediaAlbum::factory()->create();

        $this->getJson("/api/v1/media/albums/{$draft->id}")->assertNotFound();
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
