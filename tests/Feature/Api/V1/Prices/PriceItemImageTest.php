<?php

namespace Tests\Feature\Api\V1\Prices;

use App\Http\Resources\PriceItemResource;
use App\Models\File;
use App\Models\PriceCategory;
use App\Models\PriceItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * A2 — Per-item product image.
 *
 * price_items gets a nullable `image_file_id` FK → files (public disk,
 * `price-list` collection), surfaced as `image_url` (string|null) in the API.
 */
class PriceItemImageTest extends TestCase
{
    use RefreshDatabase;

    private function makeItem(array $attrs = []): PriceItem
    {
        $cat = PriceCategory::create([
            'name_en' => 'Beer', 'name_ne' => 'बियर', 'is_active' => true, 'sort_order' => 1,
        ]);

        return PriceItem::create(array_merge([
            'price_category_id' => $cat->id,
            'name_en'           => 'Gorkha Beer',
            'is_active'         => true,
            'sort_order'        => 0,
        ], $attrs));
    }

    public function test_image_url_null_when_no_image(): void
    {
        $item = $this->makeItem();
        $item->load('category', 'tiers', 'image');

        $result = (new PriceItemResource($item))->toArray(Request::create('/api/v1/prices/items?lang=en'));

        $this->assertArrayHasKey('image_url', $result);
        $this->assertNull($result['image_url']);
    }

    public function test_image_url_resolves_uploaded_file(): void
    {
        Storage::fake('public');

        $file = File::query()->create([
            'disk'          => 'public',
            'path'          => 'price-list/beer.jpg',
            'original_name' => 'beer.jpg',
            'mime_type'     => 'image/jpeg',
            'size'          => 1234,
            'scope'         => 'public',
            'collection'    => 'price-list',
        ]);

        $item = $this->makeItem(['image_file_id' => $file->id]);
        $item->load('category', 'tiers', 'image');

        $result = (new PriceItemResource($item))->toArray(Request::create('/api/v1/prices/items?lang=en'));

        $this->assertIsString($result['image_url']);
        $this->assertStringContainsString('price-list/beer.jpg', $result['image_url']);
    }
}
