<?php

namespace App\Support\Professionals;

use App\Models\File;
use App\Models\Professional;

/**
 * Shared admin-side image persistence for the Professionals create/edit Livewire
 * forms. Stores the cropped 1:1 photo + 16:9 cover as PUBLIC File rows (the
 * professional directory is public, matching BusinessListing) and links them via
 * the `photo_file_id` / `cover_file_id` FK columns.
 *
 * Expects the host component to declare the temporary upload properties
 * `$photoUpload` and `$coverUpload` (Livewire WithFileUploads).
 */
trait StoresProfessionalImages
{
    /**
     * Persist any freshly uploaded photo/cover onto the professional, then clear
     * the transient upload properties. A skipped upload leaves the existing FK
     * untouched (edit) or null (create).
     */
    protected function persistProfessionalImages(Professional $professional): void
    {
        $dirty = [];

        if ($this->photoUpload) {
            $dirty['photo_file_id'] = $this->storeProfessionalImage($this->photoUpload, 'professional_photo')->id;
            $this->photoUpload = null;
        }

        if ($this->coverUpload) {
            $dirty['cover_file_id'] = $this->storeProfessionalImage($this->coverUpload, 'professional_cover')->id;
            $this->coverUpload = null;
        }

        if ($dirty !== []) {
            $professional->forceFill($dirty)->save();
        }
    }

    /**
     * Store a single uploaded image on the PUBLIC disk and create the backing
     * File row (scope=public) in the given professional collection.
     */
    private function storeProfessionalImage($upload, string $collection): File
    {
        $disk = 'public';
        $path = $upload->store('uploads/'.$collection, $disk);

        return File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getMimeType(),
            'size' => $upload->getSize(),
            'scope' => 'public',
            'collection' => $collection,
        ]);
    }
}
