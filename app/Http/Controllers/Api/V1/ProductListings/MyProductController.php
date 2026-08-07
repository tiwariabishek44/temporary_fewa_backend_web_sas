<?php

namespace App\Http\Controllers\Api\V1\ProductListings;

use App\Http\Requests\Api\V1\ProductListings\StoreProductRequest;
use App\Http\Requests\Api\V1\ProductListings\UpdateProductRequest;
use App\Http\Resources\ProductListingResource;
use App\Models\BusinessListing;
use App\Models\ProductImage;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductImageStore;
use App\Services\ProductListings\ProductListingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MyProductController
{
    public function index(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        $items = ProductListing::query()->forBusiness($business->id)->with(['primaryImage', 'category', 'images'])->orderByDesc('id')->get();

        return ApiResponse::success(['items' => ProductListingResource::collection($items)->resolve()]);
    }

    public function store(StoreProductRequest $request, ProductListingService $service): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        $product = $service->submit($business, $request->validated(), $request->file('images', []));

        return ApiResponse::success(['product' => (new ProductListingResource($product->load(['images', 'category'])))->resolve()]);
    }

    public function update(UpdateProductRequest $request, ProductListing $product, ProductListingService $service): JsonResponse
    {
        $this->authorizeOwner($request, $product);
        $product = $service->updateByOwner($product, $request->validated(), $request->file('images', []));

        return ApiResponse::success(['product' => (new ProductListingResource($product->load(['images', 'category'])))->resolve()]);
    }

    public function destroy(Request $request, ProductListing $product): JsonResponse
    {
        $this->authorizeOwner($request, $product);
        ProductImageStore::deleteAll($product);
        $product->images()->delete();
        $product->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    public function destroyImage(Request $request, ProductListing $product, ProductImage $image): JsonResponse
    {
        $this->authorizeOwner($request, $product);
        abort_if($image->product_listing_id !== $product->id, 404);

        Storage::disk('public')->delete($image->image_path);
        $image->delete();

        if ($image->is_primary) {
            $product->images()->first()?->update(['is_primary' => true]);
        }

        return ApiResponse::success(['deleted' => true]);
    }

    private function resolveBusiness(Request $request): BusinessListing
    {
        $user = $request->user('sanctum') ?? $request->user();
        $business = $user ? BusinessListing::query()->where('user_id', $user->id)->active()->first() : null;
        abort_if($business === null, 403, 'No active business listing for this account.');

        return $business;
    }

    private function authorizeOwner(Request $request, ProductListing $product): void
    {
        $business = $this->resolveBusiness($request);
        abort_if($product->business_listing_id !== $business->id, 403);
    }
}
