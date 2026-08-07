<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PharmacyDdaInfo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read PharmacyDdaInfo $resource
 */
class PharmacyDdaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'dda_license_no' => $this->resource->dda_license_no,
            'pharmacist_in_charge_name' => $this->resource->pharmacist_in_charge_name,
            'next_renewal_date' => optional($this->resource->next_renewal_date)->toDateString(),
            'updated_at' => optional($this->resource->updated_at)->toIso8601String(),
        ];
    }
}
