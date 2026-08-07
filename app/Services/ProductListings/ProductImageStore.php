<?php

namespace App\Services\ProductListings;

use App\Models\ProductListing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class ProductImageStore
{
    private const DISK = 'public';

    public static function store(ProductListing $product, UploadedFile $file, int $index): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');

        return $file->storeAs(self::dirFor($product), "image-{$index}.{$extension}", self::DISK);
    }

    public static function deleteAll(ProductListing $product): void
    {
        Storage::disk(self::DISK)->deleteDirectory(self::dirFor($product));
    }

    private static function dirFor(ProductListing $product): string
    {
        return "product-listings/{$product->id}";
    }
}
