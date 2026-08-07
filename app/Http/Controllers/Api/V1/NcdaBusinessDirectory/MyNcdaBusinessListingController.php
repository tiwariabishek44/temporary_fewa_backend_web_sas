<?php

namespace App\Http\Controllers\Api\V1\NcdaBusinessDirectory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\NcdaBusinessDirectory\StoreMyNcdaBusinessListingRequest;
use App\Http\Resources\BusinessListingResource;
use App\Http\Resources\NcdaBusinessListingResource;
use App\Models\BusinessListing;
use App\Models\NcdaBusinessListing;
use App\Models\User;
use App\Services\BusinessDirectory\ListingService as LegacyListingService;
use App\Services\NcdaBusinessDirectory\LegacyListingAdopter;
use App\Services\NcdaBusinessDirectory\ListingService;
use App\Support\Api\ApiResponse;
use App\Support\NcdaBusinessDirectory\RegistrationEligibilityResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Authenticated, member-scope CRUD for the *single* NCDA business listing
 * each user is allowed to own (matches the `unique(user_id)` constraint on
 * `ncda_business_listings` and the singular URL at
 * [Form.php](app/Livewire/User/NcdaBusinessListing/Form.php)).
 *
 * Routes registered in [tenant-api.php](routes/tenant-api.php) under
 * `auth:sanctum` + `module:ncda_business_directory`.
 *
 * ## Legacy-table fallback (2026-07-14)
 *
 * NCDA ran BOTH directory modules simultaneously for months, so a member who
 * applied through the legacy surface has their row in `business_listings`,
 * not `ncda_business_listings`. This controller previously looked ONLY in the
 * fork table, so such a member got `listing: null` — which every client
 * renders as "you have not applied", even when the listing was approved. See
 * App\Services\NcdaBusinessDirectory\LegacyListingAdopter for the full story.
 *
 * The rules here:
 *  - READ (`show`) falls back to the legacy row when — and only when — the user
 *    has no fork row. Strict superset of the old behaviour: a user with a fork
 *    row sees exactly what they saw before, so the "two cards" failure mode the
 *    MemberBusinessListingResolver docblock warns about cannot occur.
 *  - WRITE (`store` / `update`) ADOPTS the legacy row into the fork table first
 *    (idempotent, transactional, non-destructive), then proceeds against the
 *    real fork row. Routing the write at the legacy service instead would
 *    silently drop every custom field, because the client's
 *    `field_definition_id`s come from the FORK's definition table.
 *  - DELETE removes the legacy row too. Otherwise the read-fallback would
 *    resurrect the just-deleted business on the next GET.
 */
class MyNcdaBusinessListingController extends Controller
{
    public function __construct(
        private readonly ListingService $service,
        private readonly LegacyListingService $legacyService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $eligibility = $this->eligibilityPayload($request->user());

        $listing = $this->currentListing();

        if ($listing === null) {
            // No fork row — the member may still own a legacy one.
            $legacy = $this->legacyListing();

            if ($legacy === null) {
                return ApiResponse::success([
                    'listing' => null,
                    'eligibility' => $eligibility,
                ]);
            }

            $legacy->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);

            // BusinessListingResource and NcdaBusinessListingResource emit an
            // identical key set (the fork was a copy), so the client cannot
            // tell which table backed the response — it just sees its listing,
            // with the real `status` / `approved_at`.
            return ApiResponse::success([
                'listing' => (new BusinessListingResource($legacy))->resolve($request),
                'eligibility' => $eligibility,
            ]);
        }

        $listing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);

        return ApiResponse::success([
            'listing' => (new NcdaBusinessListingResource($listing))->resolve($request),
            'eligibility' => $eligibility,
        ]);
    }

    /**
     * Shape the registration-eligibility hint for API clients. `policy` is
     * collapsed to `members` | `open` (the `registered`/`both` stored values
     * both mean "open" to a client).
     *
     * @return array{policy: string, can_register: bool, reason_code: ?string}
     */
    private function eligibilityPayload(?User $user): array
    {
        return [
            'policy' => RegistrationEligibilityResolver::membersOnly() ? 'members' : 'open',
            'can_register' => RegistrationEligibilityResolver::userCanRegister($user),
            'reason_code' => RegistrationEligibilityResolver::reasonCode($user),
        ];
    }

    public function store(StoreMyNcdaBusinessListingRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! RegistrationEligibilityResolver::userCanRegister($user)) {
            return ApiResponse::error(
                'REGISTRATION_NOT_ELIGIBLE',
                __('ncda_business_directory.api.registration_not_eligible'),
                status: 403,
            );
        }

        // Adopt first: a member with a legacy-only row DOES already own a
        // business, and must get the same 409 they would have got had the row
        // been in the fork table all along — not a duplicate second listing.
        LegacyListingAdopter::adoptFor($user);

        if ($this->currentListing() !== null) {
            return ApiResponse::error(
                'ALREADY_EXISTS',
                __('You already have a business listing. Use PATCH to update it.'),
                status: 409,
            );
        }

        $listing = $this->service->submit(
            $user,
            $request->listingAttributes(),
            $request->fieldInputs(),
            $request->fixedImageInputs(),
        );

        $listing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);

        return ApiResponse::success(
            ['listing' => (new NcdaBusinessListingResource($listing))->resolve($request)],
            status: 201,
        );
    }

    public function update(StoreMyNcdaBusinessListingRequest $request): JsonResponse
    {
        // Pull a legacy-only listing into the fork table before editing, so the
        // edit lands on a fork row and the fork's field-definition ids (the
        // ones the client just fetched from /api/v1/directory/fields) resolve.
        LegacyListingAdopter::adoptFor($request->user());

        $listing = $this->currentListing();

        if ($listing === null) {
            return ApiResponse::error('NOT_FOUND', __('No business listing to update.'), status: 404);
        }

        if ($listing->isUnlisted()) {
            return ApiResponse::error('UNLISTED', __('Listing is unlisted. Contact an admin to relist.'), status: 403);
        }

        $attributes = $request->listingAttributes();
        $fieldInputs = $request->fieldInputs();
        $fixedImages = $request->fixedImageInputs();

        if ($listing->isRejected()) {
            if (! $request->user()->can('resubmit', $listing)) {
                return ApiResponse::error('FORBIDDEN', __('Not permitted.'), status: 403);
            }
            $listing = $this->service->resubmit($listing, $attributes, $fieldInputs, $fixedImages);
        } else {
            if (! $request->user()->can('update', $listing)) {
                return ApiResponse::error('FORBIDDEN', __('Not permitted.'), status: 403);
            }
            $listing = $this->service->update($listing, $attributes, $fieldInputs ?: null, $fixedImages);
        }

        $listing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);

        return ApiResponse::success(
            ['listing' => (new NcdaBusinessListingResource($listing))->resolve($request)],
        );
    }

    public function destroy(Request $request): JsonResponse
    {
        $listing = $this->currentListing();
        $legacy = $this->legacyListing();

        if ($listing === null && $legacy === null) {
            return ApiResponse::error('NOT_FOUND', __('No business listing to delete.'), status: 404);
        }

        if ($listing !== null) {
            if (! $request->user()->can('delete', $listing)) {
                return ApiResponse::error('FORBIDDEN', __('Not permitted.'), status: 403);
            }
            $this->service->delete($listing);
        }

        // Delete the legacy twin as well. It is the SAME business (both rows
        // are keyed on this user), and leaving it behind would let the
        // read-fallback in show() resurrect a listing the member just deleted.
        if ($legacy !== null) {
            if (! $request->user()->can('delete', $legacy)) {
                return ApiResponse::error('FORBIDDEN', __('Not permitted.'), status: 403);
            }
            $this->legacyService->delete($legacy);
        }

        return ApiResponse::success(['deleted' => true]);
    }

    private function currentListing(): ?NcdaBusinessListing
    {
        $user = auth()->user();
        if ($user === null) {
            return null;
        }

        return NcdaBusinessListing::query()->where('user_id', $user->id)->first();
    }

    /**
     * The caller's row in the LEGACY `business_listings` table, if any. Only
     * consulted when the fork table has nothing for them.
     */
    private function legacyListing(): ?BusinessListing
    {
        $user = auth()->user();
        if ($user === null) {
            return null;
        }

        return BusinessListing::query()->where('user_id', $user->id)->first();
    }
}
