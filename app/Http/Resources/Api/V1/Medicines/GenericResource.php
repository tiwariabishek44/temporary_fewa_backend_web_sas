<?php

namespace App\Http\Resources\Api\V1\Medicines;

use App\Models\Generic;
use App\Support\Medicines\CatalogVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Generic
 */
class GenericResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            // Key unchanged (the mobile app reads it) — it is now sourced from the
            // primary row of the generic_therapeutic pivot rather than a column.
            'therapeutic_name' => $this->whenLoaded('primaryTherapeutic', fn () => $this->primaryTherapeutic?->name),

            // Appendix B's Wave-3 shape rule. The client's LIST parser casts this
            // as `String?`, so it must be the CODE — never the bare integer FK.
            // A bare int throws a TypeError inside the list `_guard` and the
            // ENTIRE generics list fails to load, not one row. (The detail
            // endpoint is null-guarded and emits the nested object; only the list
            // is fragile, which is why the two shapes differ on purpose.)
            //
            // null is correct and expected for the 2 generics whose DIMS
            // `pregnancy_id` names a row that does not exist. It does NOT mean
            // "no data" for the 568 carrying the REAL grade "Not Classified" —
            // that arrives here as that literal string.
            'pregnancy_category' => $this->whenLoaded(
                'pregnancyCategory',
                fn () => $this->pregnancyCategory?->code,
            ),
        ];

        // §7.3 `brands` — a COUNT of brands is a fact about brands. When the flag
        // withholds them from this viewer the key is OMITTED rather than sent as
        // 0: the client defaults a missing `brand_count` to 0 anyway, and 0 would
        // be an assertion that no brand exists — a different, and false, claim.
        // Absent = "not telling you"; 0 = "there are none".
        if (CatalogVisibility::allows(CatalogVisibility::BRANDS, $request)) {
            $row['brand_count'] = $this->whenCounted('medicines');
        }

        return $row;
    }
}
