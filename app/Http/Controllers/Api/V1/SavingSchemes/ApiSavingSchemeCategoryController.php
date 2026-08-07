<?php

namespace App\Http\Controllers\Api\V1\SavingSchemes;

use App\Http\Controllers\Controller;
use App\Http\Resources\SavingSchemeCategoryResource;
use App\Models\SavingSchemeCategory;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ApiSavingSchemeCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = SavingSchemeCategory::query()->active()->get();

        return ApiResponse::success([
            'items' => SavingSchemeCategoryResource::collection($categories)->resolve(),
        ]);
    }
}
