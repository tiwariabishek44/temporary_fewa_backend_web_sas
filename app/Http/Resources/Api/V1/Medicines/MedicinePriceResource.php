<?php

namespace App\Http\Resources\Api\V1\Medicines;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One (tier, unit, qty, price) row of a brand.
 *
 * `price_per_base_unit` is what makes tiers comparable — Rs 650 for a Box of
 * 100 is Rs 6.50/tablet — and it is computed server-side so web and mobile can
 * never disagree about the rounding.
 *
 * @mixin \App\Models\MedicinePrice
 */
class MedicinePriceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tier' => $this->whenLoaded('tier', fn () => $this->tier ? [
                'id' => $this->tier->id,
                'key' => $this->tier->key,
                'label' => $this->tier->label,
            ] : null),
            'unit' => $this->whenLoaded('unit', fn () => $this->unit ? [
                'id' => $this->unit->id,
                'name' => $this->unit->name,
                'slug' => $this->unit->slug,
            ] : null),
            'qty' => $this->qty,
            'price_npr' => $this->price_npr !== null ? (string) $this->price_npr : null,
            'price_per_base_unit' => $this->pricePerBaseUnit(),
        ];
    }
}
