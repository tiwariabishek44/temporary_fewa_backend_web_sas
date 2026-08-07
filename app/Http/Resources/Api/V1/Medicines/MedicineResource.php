<?php

namespace App\Http\Resources\Api\V1\Medicines;

use App\Models\PriceTier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Medicine
 */
class MedicineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'slug'         => $this->slug,
            'strength'     => $this->strength,
            // `form_name` retired with `medicines.form_id`. The list view now
            // carries the MRP (the one compulsory tier), which is what a list
            // of brands actually needs to show.
            'mrp'          => $this->whenLoaded('prices', fn () => $this->mrpSummary()),
            'company_name' => $this->whenLoaded('company', fn () => $this->company?->name),
            'generic_name' => $this->whenLoaded('generic', fn () => $this->generic?->name),
            'status'       => $this->status,
            'source'       => $this->source,
            'is_active'    => $this->is_active,
        ];
    }

    /** @return array<string, mixed>|null */
    private function mrpSummary(): ?array
    {
        $mrp = $this->resource->prices
            ->first(fn ($price) => $price->tier?->key === PriceTier::KEY_MRP);

        if ($mrp === null) {
            return null;
        }

        return [
            'price_npr' => $mrp->price_npr !== null ? (string) $mrp->price_npr : null,
            'unit_name' => $mrp->unit?->name,
            'qty' => $mrp->qty,
            'price_per_base_unit' => $mrp->pricePerBaseUnit(),
        ];
    }
}
