<?php

namespace App\Http\Resources;

use App\Support\Activities\ActivityMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = $request->query('lang', app()->getLocale());

        return [
            'id'          => $this->id,
            'slug'        => $this->slug,
            'title'       => $this->localizedTitle($locale),
            'title_en'    => $this->title_en,
            'title_ne'    => $this->title_ne,
            'description' => $this->localizedDescription($locale),
            'event_date'  => $this->event_date?->toIso8601String(),
            'category'    => $this->whenLoaded('category', fn () => $this->category
                ? (new ActivityCategoryResource($this->category))->toArray($request)
                : null
            ),
            'images'      => ActivityMedia::images($this->resource, $locale),
            'tags'        => ActivityMedia::tags($this->resource, $locale),
        ];
    }
}
