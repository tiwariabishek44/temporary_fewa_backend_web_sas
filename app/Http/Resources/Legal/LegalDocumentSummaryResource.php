<?php

namespace App\Http\Resources\Legal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LegalDocumentSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title_en' => $this->title_en,
            'title_ne' => $this->title_ne,
            'effective_from' => $this->effective_from?->toDateString(),
            'published_at' => $this->published_at?->toIso8601String(),
            'has_attachments' => $this->attachments_count > 0,
        ];
    }
}
