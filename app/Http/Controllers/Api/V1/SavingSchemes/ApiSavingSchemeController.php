<?php

namespace App\Http\Controllers\Api\V1\SavingSchemes;

use App\Http\Controllers\Controller;
use App\Http\Resources\SavingSchemeResource;
use App\Models\SavingScheme;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiSavingSchemeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->query('limit', 20), 1), 50);

        $query = SavingScheme::query()
            ->publicVisible()
            ->with('category')
            ->ordered();

        if ($cat = $request->query('category')) {
            $query->byCategory((int) $cat);
        }
        if ($q = $request->query('q')) {
            $query->search((string) $q);
        }

        $cursor = $query->cursorPaginate($limit);

        return ApiResponse::paginated(
            ['items' => SavingSchemeResource::collection($cursor->items())->resolve()],
            $cursor
        );
    }

    public function show(int $id): JsonResponse
    {
        $scheme = SavingScheme::query()
            ->publicVisible()
            ->with('category')
            ->whereKey($id)
            ->first();

        abort_if($scheme === null, 404);

        return ApiResponse::success((new SavingSchemeResource($scheme))->resolve(request()));
    }
}
