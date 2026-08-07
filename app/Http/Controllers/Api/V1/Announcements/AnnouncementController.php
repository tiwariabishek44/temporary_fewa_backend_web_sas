<?php

namespace App\Http\Controllers\Api\V1\Announcements;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Announcements\AnnouncementResource;
use App\Models\AnnouncementBanner;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $banners = AnnouncementBanner::query()
            ->with(['image', 'pdf'])
            ->live()
            ->orderBy('display_order')
            ->get();

        return ApiResponse::success([
            'items' => AnnouncementResource::collection($banners)->resolve(),
        ], [
            'count' => $banners->count(),
        ]);
    }
}
