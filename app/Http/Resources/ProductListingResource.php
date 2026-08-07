<?php

// app/Http/Resources/ProductListingResource.php

namespace App\Http\Resources;

use App\Support\I18n\LocalePicker;
use App\Support\Phone\WhatsAppLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductListingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $business = $this->businessListing;
        $locale = $request->input('lang', app()->getLocale());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price !== null ? (float) $this->price : null,
            'is_negotiable' => (bool) $this->is_negotiable,
            'is_available' => (bool) $this->is_available,
            'status' => $this->status,
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id,
                'name' => LocalePicker::fromModel($this->category, 'name', $locale),
            ] : null),
            'business' => $business ? [
                'id' => $business->id,
                'name' => $business->business_name,
                'phone_primary' => $business->phone_primary,
                'whatsapp_url' => WhatsAppLink::for($business->phone_primary),
            ] : null,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => ['id' => $i->id, 'url' => $i->url, 'is_primary' => (bool) $i->is_primary])->values()->all()),
            'primary_image_url' => $this->relationLoaded('primaryImage') && $this->primaryImage ? $this->primaryImage->url : null,
            'created_at' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
