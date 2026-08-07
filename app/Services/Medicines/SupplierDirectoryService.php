<?php

namespace App\Services\Medicines;

use App\Models\Medicine;
use App\Models\MedicineClaim;
use App\Support\Availability\BusinessRef;
use App\Support\Medicines\CatalogVisibility;
use App\Support\Medicines\SupplierEntry;
use Illuminate\Http\Request;
use Illuminate\Pagination\CursorPaginator;

/**
 * Medicine Catalog v2 §7.3 / §9 — "who stocks this brand?", for BOTH the public
 * suppliers page and `GET /api/v1/medicines/brands/{slug}/suppliers`.
 *
 * ## Why one service for two surfaces
 * The phone gate is the whole point of this feature, and it is the kind of gate
 * that rots the moment there are two copies. Web and API therefore share this
 * class: it decides the redaction verdict ONCE, and — critically — it is the
 * thing that drops `phone` from the DTO. Neither caller can render a phone it was
 * never handed, which is what makes the flag a data gate rather than a view hint.
 *
 * ## What it does NOT gate
 * The `supplier_directory` flag. That one is a whole-page gate and lives on route
 * middleware, in front of the controller, so an off flag means this service is
 * never reached at all. Re-checking it here would be dead code that reads like a
 * defence.
 */
final class SupplierDirectoryService
{
    public function __construct(
        private readonly MarketBusinessResolver $businesses,
        private readonly CommunicationResolver $communication,
    ) {}

    /**
     * One page of suppliers stocking `$medicine`, with contacts already redacted
     * for `$request`'s viewer.
     *
     * @return array{
     *     items: list<SupplierEntry>,
     *     paginator: CursorPaginator<int, MedicineClaim>,
     *     contacts_redacted: bool,
     *     contacts_require_login: bool
     * }
     */
    public function forMedicine(Medicine $medicine, Request $request, int $perPage = 20): array
    {
        // stocking() = approved AND is_available. A pending claim is an
        // unverified assertion and a paused one is deliberately withheld by its
        // own supplier — neither is a public fact about who stocks this brand.
        $paginator = MedicineClaim::query()
            ->stocking()
            ->where('medicine_id', $medicine->id)
            ->with('ownPriceTier')
            ->orderBy('id')
            ->cursorPaginate($perPage);

        /** @var list<MedicineClaim> $claims */
        $claims = $paginator->items();

        $refs = $this->businesses->findManyPairs(array_map(
            static fn (MedicineClaim $claim): array => [$claim->business_source, (int) $claim->business_listing_id],
            $claims,
        ));

        // The verdict, computed ONCE for the list. Per Appendix B decision #4
        // redaction is LIST-LEVEL: one meta verdict, and rows simply OMIT the
        // contact. A per-row flag was explicitly deleted from the contract — the
        // client reads the meta and would mislabel rows if a per-row flag came
        // back.
        $phoneVisible = CatalogVisibility::supplierPhoneVisible($request);
        $viewer = $this->viewerBusiness($request);

        $items = [];

        foreach ($claims as $claim) {
            $ref = $refs[$claim->business_source.':'.$claim->business_listing_id] ?? null;

            // The listing was deleted after the claim was written. Skip rather
            // than render a nameless row: MarketBusinessResolver::find()'s
            // contract is that callers treat this as "no business".
            if ($ref === null) {
                continue;
            }

            $items[] = new SupplierEntry(
                id: $ref->id,
                source: $ref->source,
                name: $ref->name,
                categorySlug: $ref->categorySlug,
                categoryLabel: $ref->categoryLabel,
                location: $ref->locationLabel,
                // THE GATE. Not "$ref->phone plus a flag for the view to obey" —
                // the number is dropped here, so no downstream caller can leak it.
                phone: $phoneVisible ? $ref->phone : null,
                isAvailable: (bool) $claim->is_available,
                ownPriceNpr: $claim->own_price_npr !== null ? (string) $claim->own_price_npr : null,
                ownPriceTierLabel: $claim->ownPriceTier?->label,
                canMessage: $this->communication->canMessage($viewer, $ref),
            );
        }

        return [
            'items' => $items,
            'paginator' => $paginator,
            // Both spellings of the ONE signal Appendix B decision #4 froze.
            // `contacts_redacted` is the "did we withhold anything" verdict;
            // `contacts_require_login` is the "would logging in help" verdict.
            // Once past the supplier_directory route gate, login is the ONLY
            // reason anything is ever withheld — so today they move together.
            // They stay two keys because the client renders two different
            // messages, and because a future policy-level redaction would set
            // the first without the second.
            'contacts_redacted' => ! $phoneVisible,
            'contacts_require_login' => ! $phoneVisible,
        ];
    }

    /**
     * The viewing user's own business, for the "Contact supplier" CTA (§7.4).
     * Anonymous viewers, and logged-in users who own no listing, get null — and
     * CommunicationResolver::canMessage() denies a null sender outright.
     */
    private function viewerBusiness(Request $request): ?BusinessRef
    {
        $user = $request->user('sanctum') ?? $request->user('web');

        return $user === null ? null : $this->businesses->forUser((int) $user->getAuthIdentifier());
    }
}
