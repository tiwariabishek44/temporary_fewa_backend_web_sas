<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\MedicineDetailResource;
use App\Http\Resources\Api\V1\Medicines\MedicineResource;
use App\Models\Medicine;
use App\Services\Medicines\MedicineSearchService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicineController extends Controller
{
    public function __construct(private MedicineSearchService $search) {}

    public function index(Request $request): JsonResponse
    {
        // published() = status published AND is_active. Drafts, pending member
        // submissions and rejected brands must never leak to the API.
        $query = Medicine::query()
            ->published()
            ->with(['company:id,name', 'generic:id,name', 'prices.tier', 'prices.unit']);

        if ($q = $request->query('q')) {
            $escaped = addcslashes((string) $q, '%_\\');
            $query->where('name', 'like', '%'.$escaped.'%');
        }

        // Canonical filters are SLUGS: ?company=, ?generic=, ?unit=, ?therapeutic=.
        //
        // Every slug column here is UNIQUE, so each EXISTS subquery is a single index
        // seek — no pre-resolution query, no N+1. An unknown slug matches no parent
        // row, so the EXISTS is empty and the filter returns NOTHING; it never
        // degrades to "every row", which would silently hand back an unfiltered list.
        //
        // @deprecated ?company_id= / ?generic_id= / ?unit_id= / ?therapeutic_id= —
        // numeric-PK aliases. Still accepted because the NCDA build in production
        // sends them; deleting them before the slug-sending app has rolled out breaks
        // the medicines tab for every user on the old build. The MedicinesApiTest pins
        // exist to stop that. When both forms arrive, the slug wins.
        //
        // NOTE (Commercial × Reference merge): `?form=`/`form_id=` retired with the
        // `medicine_forms` table — forms folded into `units` (spec §5.3). The filter
        // dimension is now `unit`, reached through the brand's price rows.
        $relationFilters = [
            'company' => ['relation' => 'company', 'column' => 'companies.slug', 'id' => 'company_id'],
            'generic' => ['relation' => 'generic', 'column' => 'generics.slug', 'id' => 'generic_id'],
        ];

        foreach ($relationFilters as $param => $filter) {
            if ($slug = $this->slugParam($request, $param)) {
                $query->whereHas($filter['relation'], fn ($r) => $r->where($filter['column'], $slug));
            } elseif ($id = $request->query($filter['id'])) {
                $query->where($filter['id'], (int) $id);
            }
        }

        // Unit lives on the brand's price rows (it absorbed `form`). ?unit= is the
        // canonical slug; ?unit_id= is the retained numeric alias.
        if ($unit = $this->slugParam($request, 'unit')) {
            $query->whereHas('prices.unit', fn ($u) => $u->where('units.slug', $unit));
        } elseif ($unitId = $request->query('unit_id')) {
            $query->whereHas('prices', fn ($p) => $p->where('unit_id', (int) $unitId));
        }

        // Reaches the brand through the generic_therapeutic pivot, so it matches ANY
        // of the generic's classes — not only the primary one.
        if ($therapeutic = $this->slugParam($request, 'therapeutic')) {
            $query->whereHas('generic.therapeutics', fn ($t) => $t->where('therapeutics.slug', $therapeutic));
        } elseif ($therapeuticId = $request->query('therapeutic_id')) {
            $query->whereHas('generic.therapeutics', fn ($t) => $t->where('therapeutics.id', (int) $therapeuticId));
        }

        $page = $query->orderBy('name')->cursorPaginate(20);

        return ApiResponse::paginated(
            [
                'items' => MedicineResource::collection($page)->resolve(),
            ],
            $page,
        );
    }

    /**
     * A query param is usable as a slug only when it arrives as a non-empty string.
     * `?company[]=x` hands us an array, which must be ignored rather than cast.
     */
    private function slugParam(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function search(Request $request): JsonResponse
    {
        $items = $this->search->search((string) $request->query('q', ''));

        return ApiResponse::success(
            ['items' => MedicineResource::collection($items)->resolve()],
            ['count' => $items->count()],
        );
    }

    public function show(string $slug): JsonResponse
    {
        $medicine = Medicine::query()
            ->where('slug', $slug)
            ->published()
            ->with([
                'company',
                'generic.primaryTherapeutic.systemic',
                'generic.indications',
                'prices.tier',
                'prices.unit',
            ])
            ->firstOrFail();

        return ApiResponse::success(
            MedicineDetailResource::make($medicine)->resolve(request()),
        );
    }
}
