<?php

namespace App\Http\Resources\Legal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LegalDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title_en' => $this->title_en,
            'title_ne' => $this->title_ne,
            'body_en' => $this->body_en,
            'body_ne' => $this->body_ne,
            'effective_from' => $this->effective_from?->toDateString(),
            'published_at' => $this->published_at?->toIso8601String(),
            'category' => [
                'id' => $this->category->id,
                'slug' => $this->category->slug,
                'name_en' => $this->category->name_en,
                'name_ne' => $this->category->name_ne,
            ],
            'attachments' => $this->attachments->map(fn ($a) => [
                'id' => $a->id,
                'caption_en' => $a->caption_en,
                'caption_ne' => $a->caption_ne,
                'order_index' => $a->order_index,
                'name' => $a->file?->original_name,
                'url' => $a->file?->url(),
                'size_bytes' => $a->file?->size,
                'mime_type' => $a->file?->mime_type,
            ])->values()->all(),
        ];
    }
}
