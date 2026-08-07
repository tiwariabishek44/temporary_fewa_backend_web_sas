<?php

namespace App\Http\Resources\Api\V1\Recall;

use Illuminate\Http\Resources\Json\JsonResource;

class RecallNoticeResource extends JsonResource
{
    public function toArray($request): array
    {
        $lang = $request->query('lang', 'en');
        $bilingual = fn (string $k) => $this->localized($k, $lang);

        return [
            'id' => $this->id,
            'title' => $bilingual('title'),
            'description' => $bilingual('description'),
            'reason' => $bilingual('reason'),
            'status' => $this->status,
            'published_at' => optional($this->published_at)->toIso8601String(),
            'withdrawn_at' => optional($this->withdrawn_at)->toIso8601String(),
            'items_count' => $this->items->count(),
            'items' => RecallItemResource::collection($this->whenLoaded('items')),
            'has_my_report' => $request->user()
                ? $this->reports()->where('user_id', $request->user()->id)->exists()
                : false,
        ];
    }
}
