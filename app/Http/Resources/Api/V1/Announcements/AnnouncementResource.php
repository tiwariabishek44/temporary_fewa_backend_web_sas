<?php

namespace App\Http\Resources\Api\V1\Announcements;

use App\Models\AnnouncementBanner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin AnnouncementBanner */
class AnnouncementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'image_url' => $this->image
                ? Storage::disk($this->image->disk)->url($this->image->path)
                : null,
            'pdf_url' => $this->pdf
                ? Storage::disk($this->pdf->disk)->url($this->pdf->path)
                : null,
            'link_url' => $this->link_url,
            'display_order' => $this->display_order,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
        ];
    }
}
