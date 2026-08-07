<?php

namespace App\Http\Controllers\Api\V1\Medicines\Me;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\MyMedicineClaimResource;
use App\Models\Medicine;
use App\Models\MedicineClaim;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Services\Medicines\MarketBusinessResolver;
use App\Services\Medicines\MedicineClaimService;
use App\Support\Api\ApiResponse;
use App\Support\Availability\BusinessRef;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * `me/medicines/claims` — the SUPPLY claim (§6.3): "this business SELLS Lukast
 * 4mg".
 *
 * Distinct verb, distinct table, distinct controller from the identity claim
 * (MyCompanyClaimController). The two are NOT collapsed behind one "claims"
 * resource, because they grant different things: supply makes you a listed
 * supplier, identity grants brand-editing rights over a whole company.
 *
 * The capability gate and the §7.2 moderation decision live in
 * MedicineClaimService; ownership lives in MedicineClaimPolicy — which Wave 1
 * shipped with ZERO callers. This controller is its first.
 */
class MyMedicineClaimController extends Controller
{
    use ClampsPageSize;

    public function __construct(
        private readonly MarketBusinessResolver $businesses,
        private readonly MedicineClaimService $claims,
    ) {}

    /** My claims. No business → no claims; an empty list, not an error. */
    public function index(Request $request): JsonResponse
    {
        $business = $this->businesses->forUser((int) $request->user()->id);

        if ($business === null) {
            return ApiResponse::paginated(['items' => []]);
        }

        $page = MedicineClaim::query()
            // The (id, source) PAIR — scopeForBusiness enforces both halves.
            ->forBusiness($business->id, $business->source)
            ->with(['medicine.company:id,name', 'medicine.generic:id,name', 'ownPriceTier'])
            ->orderByDesc('id')
            ->cursorPaginate($this->pageSize($request));

        return ApiResponse::paginated(
            ['items' => MyMedicineClaimResource::collection($page)->resolve($request)],
            $page,
        );
    }

    /** Claim a medicine. */
    public function store(Request $request): JsonResponse
    {
        $business = $this->businesses->forUser((int) $request->user()->id);

        if ($business === null) {
            throw CapabilityDeniedException::noBusiness();
        }

        $data = $request->validate([
            'medicine_id' => ['required', 'integer'],
            'is_available' => ['sometimes', 'boolean'],
            'own_price_npr' => ['nullable', 'numeric', 'min:0'],
            'own_price_tier_id' => ['nullable', 'integer', 'exists:price_tiers,id'],
        ]);

        // Only a PUBLISHED brand is claimable. `exists:medicines,id` would have
        // let a supplier claim a rival's still-pending submission — a brand the
        // public catalog does not show and its contributor may still withdraw —
        // and, because a claim is a public supplier record, that would publish
        // the existence of the pending brand through the back door. The status
        // filter is the gate; validation only checks the shape.
        //
        // Deviation from Appendix B, which says only "medicine_id" — reported.
        $medicine = Medicine::query()
            ->whereKey($data['medicine_id'])
            ->published()
            ->first();

        if ($medicine === null) {
            return ApiResponse::error(
                'VALIDATION_ERROR',
                __('medicines.api.claim_medicine_unavailable'),
                ['medicine_id' => [__('medicines.api.claim_medicine_unavailable')]],
                422,
            );
        }

        $claim = $this->claimIdempotently($business, $medicine, $data);

        return ApiResponse::success(
            MyMedicineClaimResource::make($this->load($claim))->resolve($request),
            [],
            201,
        );
    }

    /**
     * Update price / availability.
     *
     * Authorization is MedicineClaimPolicy, which resolves ownership LIVE through
     * the business (not through `medicine_claims.user_id`, a submitter snapshot):
     * a listing that changes hands must take its claims with it.
     *
     * `Gate::forUser($request->user())`, not `$this->authorize()`: this repo's
     * base Controller is Laravel 12's bare abstract class and does NOT use the
     * AuthorizesRequests trait, so `$this->authorize()` is a fatal
     * "Call to undefined method". `forUser()` is also explicit about acting as
     * the SANCTUM user rather than leaning on whichever guard happens to be the
     * default by the time the action runs.
     */
    public function update(Request $request, MedicineClaim $claim): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $claim);

        $data = $request->validate([
            'is_available' => ['sometimes', 'boolean'],
            'own_price_npr' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'own_price_tier_id' => ['sometimes', 'nullable', 'integer', 'exists:price_tiers,id'],
        ]);

        // The client PATCHes sparsely (it omits keys it is not changing), and the
        // service copies across only the keys that are PRESENT — so `$data`, not
        // `$request->all()`. Passing all() would drag unvalidated keys in; passing
        // a filled-in default set would turn "I didn't touch the price" into
        // "set the price to null".
        $fresh = $this->claims->updateByOwner($claim, $data);

        return ApiResponse::success(
            MyMedicineClaimResource::make($this->load($fresh))->resolve($request),
        );
    }

    /**
     * Unclaim.
     *
     * Returns a real OBJECT, never 204/`data: null`. The client declares this
     * `Future<void>` and never reads the body, but it still runs `parseJsonMap`,
     * which throws `INVALID_RESPONSE` unless `data` is a JSON object — so an
     * empty envelope would make every SUCCESSFUL unclaim surface to the user as
     * "Unable to remove this medicine." `ApiResponse::success([])` is the same
     * trap wearing a disguise: an empty PHP array encodes as `[]`, a JSON ARRAY.
     */
    public function destroy(Request $request, MedicineClaim $claim): JsonResponse
    {
        Gate::forUser($request->user())->authorize('delete', $claim);

        $id = (int) $claim->id;

        $this->claims->unclaim($claim);

        return ApiResponse::success(['id' => $id, 'deleted' => true]);
    }

    /**
     * Race-safety on the create path.
     *
     * MedicineClaimService::claim() is an updateOrCreate over the
     * unique(medicine_id, business_listing_id, business_source) index, which is
     * SELECT-then-INSERT. Two concurrent taps of "claim" (double-tap, a retried
     * request on a flaky connection) can both miss the SELECT; the DB then rejects
     * the loser with a 1062 that the api catch-all would render as a 500 — for a
     * request whose intent had, in fact, just succeeded.
     *
     * Retrying once is the whole fix: the index guarantees the winner's row now
     * exists, so the retry's SELECT hits and the call degrades to the UPDATE it
     * would have been a millisecond later. The operation is idempotent by key, so
     * a retry cannot double-claim. Same reflex as the payments idempotency
     * precedent (EsewaVerifyIdempotencyTest) — let the unique index be the
     * arbiter, and make the loser converge rather than explode.
     *
     * @param  array<string, mixed>  $data
     */
    private function claimIdempotently(BusinessRef $business, Medicine $medicine, array $data): MedicineClaim
    {
        $attributes = array_intersect_key($data, array_flip(['is_available', 'own_price_npr', 'own_price_tier_id']));

        try {
            return $this->claims->claim($business, $medicine, $attributes);
        } catch (UniqueConstraintViolationException) {
            return $this->claims->claim($business, $medicine, $attributes);
        }
    }

    private function load(MedicineClaim $claim): MedicineClaim
    {
        return $claim->loadMissing(['medicine.company:id,name', 'medicine.generic:id,name', 'ownPriceTier']);
    }
}
