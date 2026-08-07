<?php

namespace App\Http\Resources\Api\V1\Medicines;

use App\Models\Medicine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A brand as its CONTRIBUTOR sees it (Appendix B, `me/medicines/brands`).
 *
 * Deliberately NOT MedicineResource: that one is the public read shape and only
 * ever renders PUBLISHED brands, so it carries no moderation state at all. The
 * whole point of this resource is the state a contributor needs and the public
 * must never see — `status`, `reject_reason`, `submitted_at`.
 *
 * ## Type contract (the client's parser is not defensive here)
 * The NCDA client casts `id`, `qty`, `tier.id`, `unit.id` and
 * `company.business_listing_id` with a HARD `as int?`. A string in any of them
 * throws inside its `_guard`, which swallows the real cause and fails the WHOLE
 * list with an opaque `MY_BRANDS_FAILED`. So every id stays an int here, and the
 * `(int)` casts below are load-bearing rather than decorative.
 *
 * `price_npr` is the deliberate exception: Laravel casts `decimal:2` to a STRING,
 * and the client's `_toDouble` accepts num-or-string precisely for it (Appendix B:
 * "the single likeliest client crash in the whole feature"). It is left as the
 * string MedicinePriceResource emits — do not "fix" it to a float.
 *
 * @mixin Medicine
 */
class MyBrandResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            // The client casts `strength` `as String? ?? ''`. The column is
            // nullable for admin quick-add drafts, so it can genuinely be null —
            // which is fine, but a non-string would not be.
            'strength' => $this->strength,
            'status' => $this->status,
            'generic' => $this->whenLoaded('generic', fn () => $this->generic ? [
                'id' => (int) $this->generic->id,
                'name' => $this->generic->name,
                'slug' => $this->generic->slug,
            ] : null),
            'company' => $this->whenLoaded('company', fn () => $this->company ? [
                'id' => (int) $this->company->id,
                'name' => $this->company->name,
                'slug' => $this->company->slug,
                'country' => $this->company->country,
                'business_listing_id' => $this->company->business_listing_id !== null
                    ? (int) $this->company->business_listing_id
                    : null,
            ] : null),
            'prices' => MedicinePriceResource::collection($this->whenLoaded('prices'))->resolve($request),
            'reject_reason' => $this->reject_reason,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
        ];
    }
}
