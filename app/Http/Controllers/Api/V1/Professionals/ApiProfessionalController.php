<?php

namespace App\Http\Controllers\Api\V1\Professionals;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProfessionalResource;
use App\Models\Professional;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiProfessionalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->query('limit', 20), 1), 50);

        $query = Professional::query()
            ->approved()
            // Eager-load location relations so ProfessionalResource::locationNode()
            // reads preloaded relations instead of lazy-loading per row (avoids an
            // N+1 of ~3 queries per professional on the list endpoint).
            // photoFile/coverFile are likewise eager-loaded: ProfessionalResource
            // now unconditionally calls photoUrl()/coverUrl(), which lazy-load
            // those relations when the FK is set — and apply() auto-fills images
            // for most applicants, so nearly every row would otherwise add 2 more
            // queries.
            ->with(['category', 'province', 'district', 'localLevel', 'photoFile', 'coverFile'])
            ->orderByDesc('id');

        if ($cat = $request->query('category')) {
            $query->byCategory((int) $cat);
        }
        if ($city = $request->query('city')) {
            $query->where('city', $city);
        }
        if ($q = $request->query('q')) {
            $query->search($q);
        }

        $cursor = $query->cursorPaginate($limit);

        return ApiResponse::paginated(
            ['items' => ProfessionalResource::collection($cursor->items())->resolve()],
            $cursor
        );
    }

    public function show(int $id): JsonResponse
    {
        $pro = Professional::query()
            ->approved()
            ->with('category.fieldDefinitions')
            ->findOrFail($id);

        $resource = (new ProfessionalResource($pro))->withCustom();

        return ApiResponse::success($resource->resolve(request()));
    }
}
