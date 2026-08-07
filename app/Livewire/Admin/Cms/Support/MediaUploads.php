<?php

namespace App\Livewire\Admin\Cms\Support;

use App\Support\Media\MediaResolver;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

trait MediaUploads
{
    public const PLACEHOLDER_PATH = 'placeholders/600_100_paceholder.png';

    protected function storeUpload(TemporaryUploadedFile $upload, string $directory, ?string $previous = null): string
    {
        $this->deleteIfStored($previous);

        return $upload->store($directory, 'public');
    }

    protected function deleteIfStored(?string $path): void
    {
        if (! $path) {
            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    protected function resolveMediaUrl(?string $path): string
    {
        return MediaResolver::url($path, self::PLACEHOLDER_PATH);
    }
}
