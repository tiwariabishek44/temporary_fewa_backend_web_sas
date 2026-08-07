<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class BannerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = $request->input('lang', app()->getLocale());
        $file = $this->image;

        return [
            'id' => $this->id,
            'title' => $this->localized('title', $locale),
            'alt' => $this->localized('alt_text', $locale),
            'image_url' => $file ? Storage::disk($file->disk)->url($file->path) : null,
            'click_url' => $this->click_url,
            'click_count' => $this->click_count ?? 0,
            'valid_from' => $this->valid_from?->toIso8601String(),
            'valid_to' => $this->valid_to?->toIso8601String(),
        ];
    }
}
