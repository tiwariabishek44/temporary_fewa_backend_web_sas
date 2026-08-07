<?php

namespace App\Http\Controllers\Api\V1\Medicines\Me;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\MyBrandResource;
use App\Models\Medicine;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Services\Medicines\MarketBusinessResolver;
use App\Services\Medicines\MedicineSubmissionService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `me/medicines/brands` — the contributor's own brand submissions (§10, Appendix B).
 *
 * Every write delegates to MedicineSubmissionService, which owns the capability
 * gate, the ownership gate, the MRP rule and the §7.2 auto-approve decision. This
 * controller deliberately re-implements NONE of them: a gate that lives in the
 * controller is a gate the next caller of the service forgets.
 */
class MyBrandController extends Controller
{
    use ClampsPageSize;

    public function __construct(
        private readonly MarketBusinessResolver $businesses,
        private readonly MedicineSubmissionService $submissions,
    ) {}

    /**
     * My submissions + statuses.
     *
     * A caller with no business gets an EMPTY LIST, not an error: they have
     * contributed nothing, which is a true and unremarkable answer. Erroring here
     * would also break the client's `_guard`, which turns any failure into an
     * opaque "Unable to load your submissions."
     */
    public function index(Request $request): JsonResponse
    {
        $business = $this->businesses->forUser((int) $request->user()->id);

        if ($business === null) {
            return ApiResponse::paginated(['items' => []]);
        }

        // The (id, source) PAIR — never the id alone. NCDA runs the
        // `ncda_business_listings` fork, so id 7 names a different business in
        // each directory and an id-only filter would leak the other one's
        // unpublished submissions into this list.
        $page = Medicine::query()
            ->where('created_by_business_id', $business->id)
            ->where('created_by_business_source', $business->source)
            ->with(['generic:id,name,slug', 'company', 'prices.tier', 'prices.unit'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->cursorPaginate($this->pageSize($request));

        return ApiResponse::paginated(
            ['items' => MyBrandResource::collection($page)->resolve($request)],
            $page,
        );
    }

    /** Submit a new brand. */
    public function store(Request $request): JsonResponse
    {
        $business = $this->businesses->forUser((int) $request->user()->id);

        if ($business === null) {
            throw CapabilityDeniedException::noBusiness();
        }

        $medicine = $this->submissions->submitForOwner(
            (int) $request->user()->id,
            $business->source,
            $request->all(),
        );

        return ApiResponse::success(
            MyBrandResource::make($this->load($medicine))->resolve($request),
            [],
            201,
        );
    }

    /**
     * Edit my brand while it is pending/rejected (a published one stays live —
     * see MedicineSubmissionService::updateByOwner()).
     *
     * A MISSING brand is refused with the SAME exception — and therefore the same
     * 403 — as one that belongs to someone else, rather than a 404. Per
     * CapabilityDeniedException::notTheOwner(): a caller must not be able to tell
     * "no such brand" from "not your brand", or the status code becomes an oracle
     * for enumerating other businesses' unpublished submissions. `findOrFail()`
     * here would have re-opened exactly that, one line at a time.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $medicine = Medicine::query()->find($id);

        if ($medicine === null) {
            throw CapabilityDeniedException::notTheOwner();
        }

        $medicine = $this->submissions->updateByOwner(
            $medicine,
            (int) $request->user()->id,
            $request->all(),
        );

        return ApiResponse::success(
            MyBrandResource::make($this->load($medicine))->resolve($request),
        );
    }

    /**
     * The service returns the brand with `prices.tier`/`prices.unit` loaded but
     * not its generic/company, and MyBrandResource renders those two through
     * whenLoaded() — so without this they would be silently OMITTED from the
     * response keys rather than emitted as null, and the client's freshly-created
     * brand would show no company. Loading is not optional decoration here.
     */
    private function load(Medicine $medicine): Medicine
    {
        return $medicine->loadMissing(['generic:id,name,slug', 'company', 'prices.tier', 'prices.unit']);
    }
}
