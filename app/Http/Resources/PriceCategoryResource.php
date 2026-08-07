<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = $request->query('lang', app()->getLocale());

        return [
            'id'      => $this->id,
            'name'    => $this->localizedName($locale),
            'name_en' => $this->name_en,
            'name_ne' => $this->name_ne,
        ];
    }
}
