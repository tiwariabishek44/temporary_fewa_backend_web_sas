<?php

namespace App\Http\Resources\Api\V1\Medicines;

use App\Models\MedicineClaim;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A supply claim as its OWNER sees it (Appendix B, `me/medicines/claims`).
 *
 * §6.3: this is the SUPPLY verb ("this business SELLS Lukast 4mg"), a different
 * table and a different resource from the identity claim — see
 * MyCompanyClaimResource. They are not collapsed.
 *
 * ## Type contract
 * - `is_available` MUST be a real JSON boolean. The client casts it
 *   `as bool? ?? true`; MySQL's `0`/`1` would throw. The model's `boolean` cast
 *   already delivers that — the explicit `(bool)` here is the guarantee.
 * - `own_price_npr` is a STRING (decimal:2). The client's `_toDouble` takes
 *   num-or-string; leave it alone.
 * - Ids stay ints (hard `as int?` on the client).
 *
 * The client accepts the brand nested under `medicine` OR flattened; the nested
 * form is the one named in Appendix B, so that is the only one emitted here.
 *
 * NOTE the status vocabulary differs from brands ON PURPOSE: a brand is
 * `published`, a claim is `approved`. Both mirror their own model's constants.
 *
 * @mixin MedicineClaim
 */
class MyMedicineClaimResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'medicine' => $this->whenLoaded('medicine', fn () => $this->medicine ? [
                'id' => (int) $this->medicine->id,
                'name' => $this->medicine->name,
                'slug' => $this->medicine->slug,
                'strength' => $this->medicine->strength,
                'company_name' => $this->medicine->relationLoaded('company')
                    ? $this->medicine->company?->name
                    : null,
                'generic_name' => $this->medicine->relationLoaded('generic')
                    ? $this->medicine->generic?->name
                    : null,
            ] : null),
            'status' => $this->status,
            'is_available' => (bool) $this->is_available,
            'own_price_npr' => $this->own_price_npr !== null ? (string) $this->own_price_npr : null,
            'own_price_tier' => $this->whenLoaded('ownPriceTier', fn () => $this->ownPriceTier ? [
                'id' => (int) $this->ownPriceTier->id,
                'key' => $this->ownPriceTier->key,
                'label' => $this->ownPriceTier->label,
            ] : null),
            'reject_reason' => $this->reject_reason,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
        ];
    }
}
