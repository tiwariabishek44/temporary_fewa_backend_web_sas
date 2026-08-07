<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavingSchemeCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_en' => $this->name_en,
            'name_ne' => $this->name_ne,
            'description_en' => $this->description_en,
            'description_ne' => $this->description_ne,
        ];
    }
}
