<?php

namespace App\Services\BusinessDirectory;

use App\Models\BusinessListing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Per-listing image storage on the public disk.
 *
 * Layout: storage/app/public/business-directory/<listing_id>/<name>.<ext>
 * Symlink: php artisan storage:link → public/storage/...
 */
final class ListingImageStore
{
    private const DISK = 'public';

    public static function storeBanner(BusinessListing $listing, UploadedFile $file): string
    {
        return self::store($listing, $file, 'banner');
    }

    public static function storeProfile(BusinessListing $listing, UploadedFile $file): string
    {
        return self::store($listing, $file, 'profile');
    }

    public static function storeFieldImage(BusinessListing $listing, int $fieldDefinitionId, UploadedFile $file): string
    {
        return self::store($listing, $file, "field-{$fieldDefinitionId}");
    }

    /**
     * Hard-deletes the entire image directory for a listing. Called when a
     * listing is deleted by its owner (admin unlist preserves images).
     */
    public static function deleteAll(BusinessListing $listing): void
    {
        Storage::disk(self::DISK)->deleteDirectory(self::dirFor($listing));
    }

    private static function store(BusinessListing $listing, UploadedFile $file, string $name): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $filename = "{$name}.{$extension}";

        return $file->storeAs(self::dirFor($listing), $filename, self::DISK);
    }

    private static function dirFor(BusinessListing $listing): string
    {
        return "business-directory/{$listing->id}";
    }
}
