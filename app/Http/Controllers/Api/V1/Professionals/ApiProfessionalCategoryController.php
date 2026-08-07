<?php

namespace App\Http\Controllers\Api\V1\Professionals;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProfessionalCategoryResource;
use App\Models\ProfessionalCategory;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ApiProfessionalCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $items = ProfessionalCategory::query()
            ->active()
            ->with(['fieldDefinitions' => fn ($q) => $q->where('public_visible', true)])
            ->get();

        return ApiResponse::success([
            'items' => ProfessionalCategoryResource::collection($items)->resolve(),
        ], ['count' => $items->count()]);
    }
}
