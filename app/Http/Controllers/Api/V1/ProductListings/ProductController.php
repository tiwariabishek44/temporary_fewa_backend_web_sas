<?php
// app/Http/Controllers/Api/V1/ProductListings/ProductController.php
namespace App\Http\Controllers\Api\V1\ProductListings;

use App\Http\Resources\ProductCategoryResource;
use App\Http\Resources\ProductListingResource;
use App\Models\ProductCategory;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController
{
    public function categories(Request $request): JsonResponse
    {
        if (! ProductListingSettings::isPublicEnabled()) {
            abort(404);
        }

        $cats = ProductCategory::query()->active()->orderBy('sort_order')->orderBy('id')->get();

        return ApiResponse::success(['items' => ProductCategoryResource::collection($cats)->resolve()]);
    }

    public function index(Request $request): JsonResponse
    {
        if (! ProductListingSettings::isPublicEnabled()) {
            abort(404);
        }

        $pageSize = (int) min(50, max(5, (int) $request->integer('page_size', 20)));

        $query = ProductListing::query()->active()
            ->with(['primaryImage', 'businessListing', 'category'])
            ->search($request->string('search'));

        if ($request->filled('category_id')) {
            $query->where('product_category_id', (int) $request->integer('category_id'));
        }
        if ($request->filled('business_id')) {
            $query->forBusiness((int) $request->integer('business_id'));
        }

        $page = $query->orderByDesc('approved_at')->orderByDesc('id')->paginate($pageSize);

        return ApiResponse::success(
            ['items' => ProductListingResource::collection($page->items())->resolve()],
            ['page' => $page->currentPage(), 'page_size' => $page->perPage(), 'total' => $page->total(), 'total_pages' => $page->lastPage()],
        );
    }

    public function show(ProductListing $product): JsonResponse
    {
        if (! ProductListingSettings::isPublicEnabled() || ! $product->isActive()) {
            abort(404);
        }

        $product->load(['images', 'businessListing', 'category']);

        return ApiResponse::success(['product' => (new ProductListingResource($product))->resolve()]);
    }
}
