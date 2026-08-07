<?php

namespace App\Support\Media;

use App\Models\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class FileUploader
{
    /**
     * Persist an uploaded file and record who owns it.
     *
     * `owner_user_id` is the authenticated end user (web `web` guard) who
     * uploaded a self-service file — used to authorize private-file downloads
     * (e.g. registration-field `file` answers) without walking value rows. Admin
     * uploads (admin guard, no `users` row) leave it null; `created_by` still
     * records the acting admin for attribution. Callers may pass an explicit
     * `$ownerUserId` to override the derived value.
     */
    public function store(
        UploadedFile|TemporaryUploadedFile $uploadedFile,
        string $collection = 'media-gallery',
        string $scope = 'public',
        ?int $ownerUserId = null,
    ): File {
        $disk = $scope === 'private' ? 'private' : 'public';
        $path = $uploadedFile->store($collection, $disk);

        return File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $uploadedFile->getClientOriginalName(),
            'mime_type' => $uploadedFile->getMimeType() ?? 'application/octet-stream',
            'size' => $uploadedFile->getSize() ?: 0,
            'scope' => $scope,
            'collection' => $collection,
            'meta_json' => [
                'thumbnails' => [
                    'square' => $path,
                ],
                'uuid' => (string) Str::uuid(),
            ],
            'created_by' => auth('admin')->id() ?: null,
            'owner_user_id' => $ownerUserId ?? (auth('web')->id() ?: null),
        ]);
    }
}
