<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Models\MediaAlbum;
use App\Services\PublicSite\MediaGallery;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlbumController extends Controller
{
    public function __construct(private readonly MediaGallery $gallery) {}

    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $featuredFirst = $request->boolean('featured_first', true);
        $cursor = $request->query('cursor');
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $listing = $this->gallery->listAlbums(
            locale: $locale,
            featuredFirst: $featuredFirst,
            pageSize: $pageSize,
            cursor: $cursor,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::paginated(
            ['items' => $listing['items']],
            $listing,
            ['page_size' => $listing['page_size']]
        );
    }

    public function show(Request $request, MediaAlbum $mediaAlbum): JsonResponse
    {
        if ($mediaAlbum->publish_status !== 'published') {
            return ApiResponse::error('NOT_FOUND', __('media.api.errors.not_found'), status: 404);
        }

        $locale = $request->query('lang', app()->getLocale());
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $album = $this->gallery->albumDetail(
            album: $mediaAlbum,
            locale: $locale,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::success($album);
    }
}
