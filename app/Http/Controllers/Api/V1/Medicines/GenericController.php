<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\GenericDetailResource;
use App\Http\Resources\Api\V1\Medicines\GenericResource;
use App\Models\Generic;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GenericController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Generic::query()
            ->where('is_active', true)
            // Table-qualified on purpose: primaryTherapeutic is a HasOneThrough and
            // always JOINs generic_therapeutic, so an unqualified `id` in the select
            // is ambiguous (MySQL 1052 -> 500). Do not shorten to `relation:id,name`.
            ->with([
                'primaryTherapeutic' => fn ($t) => $t->select(
                    'therapeutics.id',
                    'therapeutics.name',
                    'therapeutics.systemic_id',
                ),
                // Wave 3 shape fix: the list must carry the pregnancy CODE (see
                // GenericResource). whenLoaded() emits nothing without this, so a
                // missing eager-load here silently drops the key rather than
                // erroring — which is why the API test asserts the key's presence.
                'pregnancyCategory:id,code',
            ])
            // `brand_count` (Appendix B decision #7). published() = published AND
            // active, so a pending member submission is not counted — the count
            // must match the brands the same viewer can actually list.
            ->withCount(['medicines' => fn ($m) => $m->published()]);

        if ($q = $request->query('q')) {
            $escaped = addcslashes((string) $q, '%_\\');
            $query->where('name', 'like', '%'.$escaped.'%');
        }

        // Canonical filters are SLUGS: ?therapeutic=<slug>, ?systemic=<slug>.
        // Both match across ALL of a generic's classes, not only its primary one.
        //
        // `therapeutics.slug` and `systemics.slug` are UNIQUE, so each EXISTS
        // subquery is a single index seek — no extra round-trip to resolve the slug
        // to an id, and no N+1. An unknown slug therefore matches no row and the
        // EXISTS is empty: the filter returns NOTHING rather than silently
        // degrading to "everything", which would hand the caller an unfiltered list
        // it believes is filtered.
        //
        // @deprecated ?therapeutic_id= / ?systemic_id= — numeric-PK aliases, accepted
        // but never advertised. The NCDA build in production sends them today (it
        // hardcoded ids precisely because this endpoint used to ignore slugs), so
        // dropping them now would break the medicines tab for every user still on the
        // old build. Remove only once the slug-sending release has rolled out; the
        // pins in GenericsApiTest exist to stop an early deletion.
        if ($therapeutic = $this->slugParam($request, 'therapeutic')) {
            $query->whereHas('therapeutics', fn ($t) => $t->where('therapeutics.slug', $therapeutic));
        } elseif ($tid = $request->query('therapeutic_id')) {
            $query->whereHas('therapeutics', fn ($t) => $t->where('therapeutics.id', (int) $tid));
        }

        if ($systemic = $this->slugParam($request, 'systemic')) {
            $query->whereHas('therapeutics.systemic', fn ($s) => $s->where('systemics.slug', $systemic));
        } elseif ($sid = $request->query('systemic_id')) {
            $query->whereHas('therapeutics', fn ($t) => $t->where('systemic_id', (int) $sid));
        }

        $page = $query->orderBy('name')->cursorPaginate(20);

        return ApiResponse::paginated(
            ['items' => GenericResource::collection($page)->resolve()],
            $page,
        );
    }

    /**
     * A query param is usable as a slug only when it arrives as a non-empty string.
     * `?therapeutic[]=x` hands us an array, which must be ignored rather than cast.
     */
    private function slugParam(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function show(string $slug): JsonResponse
    {
        $generic = Generic::query()
            ->where('slug', $slug)
            ->with([
                'primaryTherapeutic.systemic',
                'therapeutics.systemic',
                'pregnancyCategory',
                'indications',
                // published() = status published AND is_active — a pending member
                // submission must not surface under its generic. `form:id,name`
                // retired with medicines.form_id; the unit is now per-tier on
                // medicine_prices.
                'medicines' => fn ($q) => $q->published()->with(['company:id,name', 'prices.tier', 'prices.unit'])->limit(10),
            ])
            ->firstOrFail();

        return ApiResponse::success(
            GenericDetailResource::make($generic)->resolve(request()),
        );
    }
}
