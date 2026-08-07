<?php

namespace App\Http\Controllers\Api\V1\Board;

use App\Http\Controllers\Controller;
use App\Models\VisionPage;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class VisionController extends Controller
{
    public function show(string $slug): JsonResponse
    {
        $locale = request('lang', app()->getLocale());

        $page = VisionPage::query()
            ->where('slug', $slug)
            ->where('publish_status', 'published')
            ->first();

        if (! $page) {
            return ApiResponse::error('NOT_FOUND', __('Page not found.'), [], 404);
        }

        return ApiResponse::success([
            'slug' => $page->slug,
            'title' => $locale === 'ne' && $page->title_ne ? $page->title_ne : $page->title_en,
            'body' => $locale === 'ne' && $page->body_ne ? $page->body_ne : $page->body_en,
            'published_at' => optional($page->published_at)->toIso8601String(),
        ]);
    }
}
