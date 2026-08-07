<?php

namespace App\Http\Controllers\Api\V1\AppSlider;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AppSlider\GetAppSliderRequest;
use App\Http\Resources\BannerResource;
use App\Support\Api\ApiResponse;
use App\Support\Content\BannerFeedService;
use Illuminate\Http\JsonResponse;

class AppSliderController extends Controller
{
    public function __construct(private readonly BannerFeedService $bannerFeed) {}

    public function __invoke(GetAppSliderRequest $request): JsonResponse
    {
        $params = $request->validated();
        $locale = $params['lang'] ?? app()->getLocale();
        $limit = $params['limit'] ?? null;

        $result = $this->bannerFeed->publishedBannersForSlot('app_home_top', $limit);

        if (! $result) {
            return ApiResponse::error('NOT_FOUND', __('App slider not available.'), [], 404);
        }

        $slot = $result['slot'];
        $banners = $result['banners'];

        return ApiResponse::success([
            'slot' => [
                'code' => $slot->code,
                'name' => $locale === 'ne' && $slot->name_ne ? $slot->name_ne : $slot->name_en,
                'max_items' => $slot->max_items,
                'aspect_ratio' => '16:9',
            ],
            'items' => BannerResource::collection($banners)->resolve(),
        ], ApiResponse::cursorMeta(null, null, [
            'page_size' => $banners->count(),
        ]));
    }
}
