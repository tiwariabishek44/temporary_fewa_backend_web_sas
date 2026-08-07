<?php

namespace App\Http\Controllers\Api\V1\Medicines\Me;

use App\Http\Controllers\Controller;
use App\Services\Medicines\CapabilityResolver;
use App\Services\Medicines\MarketBusinessResolver;
use App\Services\Medicines\TradeCategoryService;
use App\Support\Api\ApiResponse;
use App\Support\Availability\BusinessRef;
use App\Support\Medicines\MedicineCapability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET me/medicines/capabilities` — the resolved §7.1 gate matrix for the
 * caller's business. The mobile app calls this FIRST and HIDES every surface it
 * is not allowed to use, so this endpoint decides what the whole contributor UI
 * looks like.
 *
 * ## It always returns 200
 * Appendix B: "401/403/404 means 'no capabilities'… Do not return 500 for 'this
 * user has no business'." A user with no listing is the ORDINARY case (§6.2 — any
 * registered user may own a listing, most don't), not an error, so this returns
 * 200 with every flag false and `business: null`. That satisfies the contract
 * strictly — the client reads all-false and hides the surfaces, and no error is
 * ever surfaced for a state that is not wrong.
 *
 * ## Shape is frozen (Appendix B decision #5)
 * Flat, `can_`-prefixed. The client tolerates a nested `capabilities` object and
 * un-prefixed keys as well; those are its legacy defensive parses, and emitting
 * them would keep that ambiguity alive. Emit exactly ONE shape.
 */
class MyMedicineCapabilityController extends Controller
{
    public function __construct(
        private readonly MarketBusinessResolver $businesses,
        private readonly CapabilityResolver $capabilities,
        private readonly TradeCategoryService $categories,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $business = $this->businesses->forUser((int) $request->user()->id);

        // capabilitiesFor() fail-closed handles the null ref itself — it is not
        // special-cased here, so "no business" and "role holds nothing" produce
        // an identical payload rather than two shapes the client must tell apart.
        $capabilities = $this->capabilities->capabilitiesFor($business);

        return ApiResponse::success([
            'can_submit_medicines' => $capabilities[MedicineCapability::SUBMIT_MEDICINES],
            'can_claim_medicines' => $capabilities[MedicineCapability::CLAIM_MEDICINES],
            'can_claim_company' => $capabilities[MedicineCapability::CLAIM_COMPANY],
            'business' => $this->business($business),
            'moderation' => [
                // "queue" | "instant" — the §7.2 policy, resolved through the same
                // resolver the write paths use. Read from anywhere else and the
                // app's "your brand will be published instantly" copy would be
                // free to disagree with what the service actually does. That
                // split-brain is exactly what Wave 2 removed; do not re-open it.
                'brands' => $this->capabilities->moderationFor($business, MedicineCapability::SUBMIT_MEDICINES),
                'claims' => $this->capabilities->moderationFor($business, MedicineCapability::CLAIM_MEDICINES),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function business(?BusinessRef $business): ?array
    {
        if ($business === null) {
            return null;
        }

        return [
            'id' => $business->id,
            'name' => $business->name,
            'category_slug' => $business->categorySlug,
            'category_label' => $this->categoryLabel($business),
        ];
    }

    /**
     * The category's display name, read from the business's OWN directory table.
     *
     * `modelFor($source)` rather than a hardcoded BusinessCategory: NCDA runs the
     * `ncda_business_categories` fork, where the same slug is a different row —
     * the same source-awareness the gates themselves use (§6.5).
     *
     * `localized('name')`, NOT `->name` and NOT `->value('name')`. `name` is a
     * Layer-B JSON i18n column (`{"en":…,"ne":…}`) with generated `name_en` /
     * `name_ne` columns over it, and BOTH naive reads are wrong in their own way:
     *
     *   - `->value('name')` returns the raw JSON blob, so the app would render
     *     the literal string `{"en":"Manufacturer","ne":"उत्पादक"}` as the label;
     *   - `->name` goes through HasTranslatableJson's accessor and returns the
     *     translation MAP — an array, not a string. That is a TypeError against
     *     this method's `?string` return, i.e. a 500 on the one endpoint whose
     *     whole contract is "never 500". A test caught exactly this.
     *
     * `localized()` is the trait's documented string accessor and applies the
     * request locale + fallback chain.
     */
    private function categoryLabel(BusinessRef $business): ?string
    {
        if ($business->categorySlug === null) {
            return null;
        }

        $model = $this->categories->modelFor($business->source);

        return $model::query()
            ->where('slug', $business->categorySlug)
            ->first()
            ?->localized('name');
    }
}
