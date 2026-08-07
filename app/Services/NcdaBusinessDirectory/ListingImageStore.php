<?php

namespace App\Services\NcdaBusinessDirectory;

use App\Models\NcdaBusinessListing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Per-listing image storage on the public disk. Fork of
 * App\Services\BusinessDirectory\ListingImageStore.
 *
 * Layout: storage/app/public/ncda-business-directory/<listing_id>/<name>.<ext>
 * Symlink: php artisan storage:link → public/storage/...
 */
final class ListingImageStore
{
    private const DISK = 'public';

    public static function storeBanner(NcdaBusinessListing $listing, UploadedFile $file): string
    {
        return self::store($listing, $file, 'banner');
    }

    public static function storeProfile(NcdaBusinessListing $listing, UploadedFile $file): string
    {
        return self::store($listing, $file, 'profile');
    }

    public static function storeFieldImage(NcdaBusinessListing $listing, int $fieldDefinitionId, UploadedFile $file): string
    {
        return self::store($listing, $file, "field-{$fieldDefinitionId}");
    }

    /**
     * Hard-deletes the entire image directory for a listing. Called when a
     * listing is deleted by its owner (admin unlist preserves images).
     */
    public static function deleteAll(NcdaBusinessListing $listing): void
    {
        Storage::disk(self::DISK)->deleteDirectory(self::dirFor($listing));
    }

    private static function store(NcdaBusinessListing $listing, UploadedFile $file, string $name): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $filename = "{$name}.{$extension}";

        return $file->storeAs(self::dirFor($listing), $filename, self::DISK);
    }

    private static function dirFor(NcdaBusinessListing $listing): string
    {
        // Own subpath — isolated from the original module's business-directory/<id>
        // storage so deleting a fork listing never touches the original's files
        // (kept as a rollback safety net; see MigrateNcdaBusinessDirectoryCommand).
        return "ncda-business-directory/{$listing->id}";
    }
}
