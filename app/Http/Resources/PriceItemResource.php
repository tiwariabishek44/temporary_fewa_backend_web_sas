<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = $request->query('lang', app()->getLocale());

        return [
            'id'        => $this->id,
            'name'      => $this->localizedName($locale),
            'name_en'   => $this->name_en,
            'name_ne'   => $this->name_ne,
            'brand'     => $this->brand,
            'pack_size' => $this->pack_size,
            // Product image (string|null) — no person-initials fallback here.
            'image_url' => $this->imageUrl(),
            'category'  => $this->whenLoaded('category', fn () => $this->category
                ? (new PriceCategoryResource($this->category))->toArray($request)
                : null
            ),
            // Resolved from `price_item_tiers` (active + effective) with the
            // flat `price_*` columns as a per-tier fallback. Each value is a
            // float or null. See App\Support\Prices\CurrentPriceResolver.
            'current_prices' => $this->current_prices,
            'last_updated' => $this->updated_at->toIso8601String(),
        ];
    }
}
