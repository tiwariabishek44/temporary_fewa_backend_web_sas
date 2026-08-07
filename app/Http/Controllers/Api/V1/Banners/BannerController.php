<?php

namespace App\Http\Controllers\Api\V1\Banners;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Banners\GetBannersRequest;
use App\Http\Resources\BannerResource;
use App\Models\Banner;
use App\Support\Api\ApiResponse;
use App\Support\Content\BannerFeedService;
use Illuminate\Http\JsonResponse;

class BannerController extends Controller
{
    public function __construct(private readonly BannerFeedService $bannerFeed) {}

    public function index(GetBannersRequest $request): JsonResponse
    {
        $data = $request->validated();
        $locale = $data['lang'] ?? app()->getLocale();

        $result = $this->bannerFeed->publishedBannersForSlot($data['slot'], $data['limit'] ?? null);

        if (! $result) {
            return ApiResponse::error('NOT_FOUND', __('Banner slot not found.'), [], 404);
        }

        $slot = $result['slot'];
        $banners = $result['banners'];

        return ApiResponse::success([
            'slot' => [
                'code' => $slot->code,
                'name' => $locale === 'ne' && $slot->name_ne ? $slot->name_ne : $slot->name_en,
                'max_items' => $slot->max_items,
            ],
            'items' => BannerResource::collection($banners)->resolve(),
        ], ApiResponse::cursorMeta(null, null, [
            'page_size' => $banners->count(),
        ]));
    }

    public function click(int $id): JsonResponse
    {
        $banner = Banner::findOrFail($id);

        $banner->increment('click_count');

        return ApiResponse::success(['clicked' => true]);
    }
}
