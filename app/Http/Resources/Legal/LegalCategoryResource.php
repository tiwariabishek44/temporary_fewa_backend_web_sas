<?php

namespace App\Http\Resources\Legal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LegalCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name_en' => $this->name_en,
            'name_ne' => $this->name_ne,
            'description_en' => $this->description_en,
            'description_ne' => $this->description_ne,
            'sort_order' => $this->sort_order,
            'published_document_count' => $this->when(
                isset($this->published_documents_count),
                fn () => (int) $this->published_documents_count
            ),
        ];
    }
}
