<?php

namespace App\Support\Activities;

use App\Models\File;

/**
 * Shared admin-side image persistence for the Activities create/edit Livewire
 * forms. Stores the banner image + individual gallery photos as PUBLIC File rows
 * (the activities directory is public, matching BusinessListing/Professionals)
 * and links them via the `banner_file_id` FK column and the `activity_photos` pivot.
 *
 * Expects the host component to declare the temporary upload properties
 * `$bannerUpload` (single) and `$galleryUploads` (array, Livewire WithFileUploads).
 *
 * Collections: `activity_banner`, `activity_photo`.
 */
trait StoresActivityImages
{
    /**
     * Store a single uploaded image on the PUBLIC disk and create the backing
     * File row (scope=public) in the given activity collection.
     */
    protected function storeActivityImage($upload, string $collection): File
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

    /**
     * Persist a freshly uploaded banner image and return the File id.
     * Returns null when no banner upload is pending.
     */
    protected function persistActivityBanner(): ?int
    {
        if (! $this->bannerUpload) {
            return null;
        }

        $file = $this->storeActivityImage($this->bannerUpload, 'activity_banner');
        $this->bannerUpload = null;

        return $file->id;
    }

    /**
     * Persist all pending gallery uploads and return an array of file ids.
     * Returns an empty array when no gallery uploads are pending.
     */
    protected function storeGalleryUploads(): array
    {
        if (empty($this->galleryUploads)) {
            return [];
        }

        $fileIds = [];
        foreach ($this->galleryUploads as $upload) {
            $fileIds[] = $this->storeActivityImage($upload, 'activity_photo')->id;
        }
        $this->galleryUploads = [];

        return $fileIds;
    }
}
