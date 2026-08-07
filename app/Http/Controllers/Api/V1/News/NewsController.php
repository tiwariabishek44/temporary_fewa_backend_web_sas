<?php

namespace App\Http\Controllers\Api\V1\News;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Models\NewsCategory;
use App\Services\PublicSite\Newsroom;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsController extends Controller
{
    public function __construct(private readonly Newsroom $newsroom) {}

    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $cursor = $request->query('cursor');
        $category = $request->query('category');
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $listing = $this->newsroom->listNews(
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
        $categories = $this->newsroom->listCategories($locale);

        return ApiResponse::success(
            ['items' => $categories],
            ['count' => count($categories)]
        );
    }

    public function byCategory(Request $request, NewsCategory $newsCategory): JsonResponse
    {
        if (! $newsCategory->is_active) {
            return ApiResponse::error('NOT_FOUND', __('news.api.category_not_found'), status: 404);
        }

        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $cursor = $request->query('cursor');
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $listing = $this->newsroom->listNews(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            categorySlug: $newsCategory->slug,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::paginated(
            [
                'category' => [
                    'slug' => $newsCategory->slug,
                    'name' => $newsCategory->localizedName($locale),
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

        $items = $this->newsroom->listLatest(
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

    public function show(Request $request, string $news): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $record = News::query()
            ->published()
            ->where(function ($query) use ($news): void {
                $query->where('slug', $news);

                if (is_numeric($news)) {
                    $query->orWhere('id', (int) $news);
                }
            })
            ->first();

        if (! $record) {
            return ApiResponse::error('NOT_FOUND', __('news.api.not_found'), status: 404);
        }

        $detail = $this->newsroom->detail($record, $locale, $includeAllLocales);

        return ApiResponse::success($detail);
    }
}
