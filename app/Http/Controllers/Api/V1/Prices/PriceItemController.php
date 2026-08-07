<?php

namespace App\Http\Controllers\Api\V1\Prices;

use App\Http\Resources\PriceItemResource;
use App\Models\PriceItem;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PriceItemController
{
    public function index(Request $request): JsonResponse
    {
        $pageSize = min(max((int) $request->query('page_size', 12), 1), 50);

        $query = PriceItem::active()
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->with(['category', 'tiers', 'image'])
            ->ordered();

        if ($categoryId = $request->query('category_id')) {
            $query->where('price_category_id', (int) $categoryId);
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search): void {
                $q->where('name_en', 'like', '%'.$search.'%')
                    ->orWhere('name_ne', 'like', '%'.$search.'%')
                    ->orWhere('brand', 'like', '%'.$search.'%');
            });
        }

        $cursor = $query->cursorPaginate($pageSize);

        return ApiResponse::paginated(
            ['items' => PriceItemResource::collection($cursor->items())->resolve($request)],
            $cursor,
            ['page_size' => $pageSize]
        );
    }
}
