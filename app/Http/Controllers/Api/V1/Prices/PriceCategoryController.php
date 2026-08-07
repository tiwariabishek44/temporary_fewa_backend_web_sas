<?php

namespace App\Http\Controllers\Api\V1\Prices;

use App\Http\Resources\PriceCategoryResource;
use App\Models\PriceCategory;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PriceCategoryController
{
    public function index(Request $request): JsonResponse
    {
        $onlyActive = filter_var($request->query('only_active', true), FILTER_VALIDATE_BOOLEAN);

        $query = PriceCategory::ordered();

        if ($onlyActive) {
            $query->active();
        }

        $categories = $query->get();

        return ApiResponse::success(
            PriceCategoryResource::collection($categories)->resolve($request)
        );
    }
}
