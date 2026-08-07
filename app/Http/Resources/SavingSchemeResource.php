<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavingSchemeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_en' => $this->name_en,
            'name_ne' => $this->name_ne,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name_en' => $this->category->name_en,
                'name_ne' => $this->category->name_ne,
            ]),
            'interest_rate' => (float) $this->interest_rate,
            'deposit_terms_en' => $this->deposit_terms_en,
            'deposit_terms_ne' => $this->deposit_terms_ne,
            'description_en' => $this->description_en,
            'description_ne' => $this->description_ne,
            'status' => $this->status,
        ];
    }
}
