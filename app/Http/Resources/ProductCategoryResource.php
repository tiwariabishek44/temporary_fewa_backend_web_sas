<?php

// app/Http/Resources/ProductCategoryResource.php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductCategoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $locale = $request->input('lang', app()->getLocale());

        return [
            'id' => $this->id,
            'name' => $this->localized('name', $locale),
            'name_ne' => $this->name_ne,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
