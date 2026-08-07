<?php

namespace App\Http\Controllers\Api\V1\Activities;

use App\Http\Resources\ActivityResource;
use App\Models\Activity;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityController
{
    public function index(Request $request): JsonResponse
    {
        $query = Activity::published()
            ->where(fn ($q) => $q->whereNull('activity_category_id')->orWhereHas('category', fn ($c) => $c->where('is_active', true)))
            ->ordered()
            ->with(['banner', 'photos.file', 'members.member.user', 'category']);

        if ($slug = $request->query('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $slug));
        }

        $paginator = $query->cursorPaginate(15);

        return ApiResponse::paginated(
            ['items' => ActivityResource::collection($paginator->items())->resolve($request)],
            $paginator,
        );
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $activity = Activity::published()
            ->where(fn ($q) => $q->whereNull('activity_category_id')->orWhereHas('category', fn ($c) => $c->where('is_active', true)))
            ->where('slug', $slug)
            ->with(['banner', 'photos.file', 'members.member.user', 'category'])
            ->firstOrFail();

        return ApiResponse::success(
            (new ActivityResource($activity))->resolve($request),
        );
    }
}
