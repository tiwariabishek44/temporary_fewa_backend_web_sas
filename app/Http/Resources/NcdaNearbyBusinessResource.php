<?php

namespace App\Http\Resources;

use App\Models\NcdaBusinessListing;
use App\Support\I18n\LocalePicker;
use App\Support\I18n\ApiLocale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Slim serialization for the nearby-GPS endpoint (fork of
 * NearbyBusinessResource).
 *
 * `distance_m` is a computed SELECT alias injected by NearbyNcdaBusinessController —
 * it is NOT a real model column.
 *
 * @property NcdaBusinessListing $resource
 */
class NcdaNearbyBusinessResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = ApiLocale::resolve($request);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'business_name' => $this->business_name,
            'phone_primary' => $this->phone_primary,
            'gps' => [
                'lat' => (float) $this->gps_lat,
                'lng' => (float) $this->gps_lng,
            ],
            'distance_m' => (int) round((float) $this->distance_m),
            'location' => [
                'province' => $this->whenLoaded('province', fn () => $this->localizedName($this->province, $locale)),
                'district' => $this->whenLoaded('district', fn () => $this->localizedName($this->district, $locale)),
                'local_level' => $this->whenLoaded('localLevel', fn () => $this->localizedName($this->localLevel, $locale)),
            ],
            'cover_image_url' => $this->banner_path
                ? Storage::disk('public')->url($this->banner_path)
                : null,
            'banner_image_url' => $this->banner_path
                ? Storage::disk('public')->url($this->banner_path)
                : null,
            'profile_image_url' => $this->profile_image_path
                ? Storage::disk('public')->url($this->profile_image_path)
                : null,
        ];
    }

    private function localizedName(?object $model, string $locale): ?string
    {
        if ($model === null) {
            return null;
        }

        return LocalePicker::fromModel($model, 'name', $locale);
    }
}
