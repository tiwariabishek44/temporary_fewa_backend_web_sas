<?php

namespace App\Http\Controllers\Api\V1\Downloads;

use App\Http\Controllers\Controller;
use App\Models\Download;
use App\Services\PublicSite\DownloadCenter;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DownloadController extends Controller
{
    public function __construct(private readonly DownloadCenter $downloadCenter) {}

    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $cursor = $request->query('cursor');

        $listing = $this->downloadCenter->listDownloads(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor
        );

        return ApiResponse::paginated(
            ['items' => $listing['items']],
            $listing,
            ['page_size' => $listing['page_size']]
        );
    }

    public function latest(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $limit = (int) $request->integer('limit', 4);
        $limit = max(1, min($limit, 12));

        $items = $this->downloadCenter->listLatest(
            locale: $locale,
            limit: $limit
        );

        return ApiResponse::success(
            ['items' => $items],
            ['limit' => $limit]
        );
    }

    public function download(Request $request, Download $download): JsonResponse
    {
        if ($download->publish_status !== 'published') {
            return ApiResponse::error('NOT_FOUND', __('downloads.api.not_found'), status: 404);
        }

        $download->increment('download_count');

        $file = $download->file;
        if (! $file) {
            return ApiResponse::error('NOT_FOUND', __('downloads.api.file_missing'), status: 404);
        }

        $url = \Storage::disk($file->disk)->url($file->path);

        return ApiResponse::success([
            'url' => $url,
            'file_name' => $file->original_name,
            'mime_type' => $file->mime_type,
        ]);
    }
}
