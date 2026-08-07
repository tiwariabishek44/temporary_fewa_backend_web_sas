<?php

namespace App\Http\Resources\Api\V1\Medicines;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Medicine
 */
class MedicineDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'slug'            => $this->slug,
            'strength'        => $this->strength,
            'description'     => $this->description,
            // `form` + `pack_size` retired: a brand's unit and pack quantity are
            // per-tier facts and live on each price row (unit + qty).
            'prices'          => MedicinePriceResource::collection($this->whenLoaded('prices')),
            'company'         => CompanyResource::make($this->whenLoaded('company')),
            'generic'         => GenericDetailResource::make($this->whenLoaded('generic')),
            'status'          => $this->status,
            'source'          => $this->source,
            'is_active'       => $this->is_active,
        ];
    }
}
