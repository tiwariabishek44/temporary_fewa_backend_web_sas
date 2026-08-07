<?php

namespace App\Http\Resources\Api\V1\Recall;

use Illuminate\Http\Resources\Json\JsonResource;

class RecallItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'medicine_name'     => $this->medicine_name,
            'batch_number'      => $this->batch_number,
            'mfg_date'          => $this->mfg_date->toDateString(),
            'exp_date'          => $this->exp_date->toDateString(),
            'manufacturer_name' => $this->manufacturer_name,
            'item_reason'       => $this->item_reason,
        ];
    }
}
