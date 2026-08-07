<?php

namespace App\Services\NcdaBusinessDirectory;

use App\Models\NcdaBusinessListing;
use Illuminate\Support\Str;

/**
 * Generates URL slugs for NCDA business listings. Slugs are tenant-wide
 * unique; collisions append "-2", "-3", … suffixes. Fork of
 * App\Services\BusinessDirectory\SlugGenerator.
 */
final class SlugGenerator
{
    public static function generate(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'business';
        }

        $candidate = $base;
        $suffix = 1;
        while (self::collides($candidate, $ignoreId)) {
            $suffix++;
            $candidate = "{$base}-{$suffix}";
        }

        return $candidate;
    }

    private static function collides(string $slug, ?int $ignoreId): bool
    {
        $query = NcdaBusinessListing::query()->where('slug', $slug);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }
}
