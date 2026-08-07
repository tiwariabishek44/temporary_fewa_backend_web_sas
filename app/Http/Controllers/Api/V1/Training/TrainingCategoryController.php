<?php

namespace App\Http\Controllers\Api\V1\Training;

use App\Http\Controllers\Controller;
use App\Models\TrainingCategory;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrainingCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());

        $items = TrainingCategory::query()
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('id')
            ->get()
            ->map(fn (TrainingCategory $c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name' => $c->localizedName($locale),
                'description' => $c->localizedDescription($locale),
            ])
            ->all();

        return ApiResponse::success(
            ['items' => $items],
            ['count' => count($items)]
        );
    }
}
