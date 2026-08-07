<?php

namespace App\Http\Controllers\Api\V1\PressReleases;

use App\Http\Controllers\Controller;
use App\Models\PressRelease;
use App\Models\PressReleaseCategory;
use App\Services\PublicSite\PressRoom;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PressReleaseController extends Controller
{
    public function __construct(private readonly PressRoom $pressRoom) {}

    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $cursor = $request->query('cursor');
        $category = $request->query('category');
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $listing = $this->pressRoom->listPressReleases(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            categorySlug: $category,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::paginated(
            ['items' => $listing['items']],
            $listing,
            ['page_size' => $listing['page_size']]
        );
    }

    public function categories(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $categories = $this->pressRoom->listCategories($locale);

        return ApiResponse::success(
            ['items' => $categories],
            ['count' => count($categories)]
        );
    }

    public function byCategory(Request $request, PressReleaseCategory $pressReleaseCategory): JsonResponse
    {
        if (! $pressReleaseCategory->is_active) {
            return ApiResponse::error('NOT_FOUND', __('press_releases.api.category_not_found'), status: 404);
        }

        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $cursor = $request->query('cursor');
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $listing = $this->pressRoom->listPressReleases(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            categorySlug: $pressReleaseCategory->slug,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::paginated(
            [
                'category' => [
                    'slug' => $pressReleaseCategory->slug,
                    'name' => $pressReleaseCategory->localizedName($locale),
                ],
                'items' => $listing['items'],
            ],
            $listing,
            ['page_size' => $listing['page_size']]
        );
    }

    public function latest(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $limit = (int) $request->integer('limit', 4);
        $limit = max(1, min($limit, 12));
        $includeAllLocales = $request->boolean('include_all_locales', false);
        $categorySlug = $request->query('category');

        $items = $this->pressRoom->listLatest(
            locale: $locale,
            limit: $limit,
            includeAllLocales: $includeAllLocales,
            categorySlug: $categorySlug
        );

        return ApiResponse::success(
            ['items' => $items],
            [
                'limit' => $limit,
                'category' => $categorySlug,
            ]
        );
    }

    public function show(Request $request, string $pressRelease): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $record = PressRelease::query()
            ->published()
            ->where(function ($query) use ($pressRelease): void {
                $query->where('slug', $pressRelease);

                if (is_numeric($pressRelease)) {
                    $query->orWhere('id', (int) $pressRelease);
                }
            })
            ->first();

        if (! $record) {
            return ApiResponse::error('NOT_FOUND', __('press_releases.api.not_found'), status: 404);
        }

        $detail = $this->pressRoom->detail($record, $locale, $includeAllLocales);

        return ApiResponse::success($detail);
    }
}
