<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\CompanyDetailResource;
use App\Http\Resources\Api\V1\Medicines\CompanyResource;
use App\Models\Company;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Company::query()->where('is_active', true);

        if ($q = $request->query('q')) {
            $escaped = addcslashes((string) $q, '%_\\');
            $query->where('name', 'like', '%'.$escaped.'%');
        }

        if ($country = $request->query('country')) {
            $query->where('country', strtoupper((string) $country));
        }

        $page = $query->orderBy('name')->cursorPaginate(20);

        return ApiResponse::paginated(
            ['items' => CompanyResource::collection($page)->resolve()],
            $page,
        );
    }

    public function show(string $slug): JsonResponse
    {
        $company = Company::query()
            ->where('slug', $slug)
            ->withCount(['medicines' => fn ($q) => $q->published()])
            // published() = status published AND is_active. `form:id,name` retired
            // with medicines.form_id; the unit is now per-tier on medicine_prices.
            ->with(['medicines' => fn ($q) => $q->published()->with(['generic:id,name', 'prices.tier', 'prices.unit'])->limit(10)])
            ->firstOrFail();

        return ApiResponse::success(
            CompanyDetailResource::make($company)->resolve(request()),
        );
    }
}
