<?php

namespace App\Http\Controllers\Api\V1\Activities;

use App\Http\Resources\ActivityCategoryResource;
use App\Models\ActivityCategory;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityCategoryController
{
    public function index(Request $request): JsonResponse
    {
        $categories = ActivityCategory::active()->ordered()->get();

        return ApiResponse::success([
            'items' => ActivityCategoryResource::collection($categories)->resolve($request),
        ]);
    }
}
