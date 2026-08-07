<?php

namespace App\Http\Controllers\Api\V1\BusinessDirectory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BusinessDirectory\StoreMyBusinessListingRequest;
use App\Http\Resources\BusinessListingResource;
use App\Models\BusinessListing;
use App\Models\User;
use App\Services\BusinessDirectory\ListingService;
use App\Support\Api\ApiResponse;
use App\Support\BusinessDirectory\RegistrationEligibilityResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Authenticated, member-scope CRUD for the *single* business listing each
 * user is allowed to own (matches the `unique(user_id)` constraint on
 * `business_listings` and the singular URL at
 * [Form.php](app/Livewire/User/BusinessListing/Form.php)).
 *
 * Routes registered in [tenant-api.php](routes/tenant-api.php) under
 * `auth:sanctum` + `module:business_directory`.
 */
class MyBusinessListingController extends Controller
{
    public function __construct(private readonly ListingService $service) {}

    public function show(Request $request): JsonResponse
    {
        $listing = $this->currentListing();
        $eligibility = $this->eligibilityPayload($request->user());

        if ($listing === null) {
            return ApiResponse::success([
                'listing' => null,
                'eligibility' => $eligibility,
            ]);
        }

        $listing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);

        return ApiResponse::success([
            'listing' => (new BusinessListingResource($listing))->resolve($request),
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

    public function store(StoreMyBusinessListingRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! RegistrationEligibilityResolver::userCanRegister($user)) {
            return ApiResponse::error(
                'REGISTRATION_NOT_ELIGIBLE',
                __('business_directory.api.registration_not_eligible'),
                status: 403,
            );
        }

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
            ['listing' => (new BusinessListingResource($listing))->resolve($request)],
            status: 201,
        );
    }

    public function update(StoreMyBusinessListingRequest $request): JsonResponse
    {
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
            ['listing' => (new BusinessListingResource($listing))->resolve($request)],
        );
    }

    public function destroy(Request $request): JsonResponse
    {
        $listing = $this->currentListing();

        if ($listing === null) {
            return ApiResponse::error('NOT_FOUND', __('No business listing to delete.'), status: 404);
        }

        if (! $request->user()->can('delete', $listing)) {
            return ApiResponse::error('FORBIDDEN', __('Not permitted.'), status: 403);
        }

        $this->service->delete($listing);

        return ApiResponse::success(['deleted' => true]);
    }

    private function currentListing(): ?BusinessListing
    {
        $user = auth()->user();
        if ($user === null) {
            return null;
        }

        return BusinessListing::query()->where('user_id', $user->id)->first();
    }
}
