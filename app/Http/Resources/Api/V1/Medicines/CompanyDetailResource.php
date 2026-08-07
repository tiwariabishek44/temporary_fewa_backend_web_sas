<?php

namespace App\Http\Resources\Api\V1\Medicines;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'slug'           => $this->slug,
            'country'        => $this->country,
            'is_active'      => $this->is_active,
            'medicine_count' => $this->whenCounted('medicines'),
            'medicines'      => MedicineResource::collection($this->whenLoaded('medicines')),
        ];
    }
}
