<?php

namespace App\Services\BusinessDirectory;

use App\Models\BusinessListing;
use Illuminate\Support\Str;

/**
 * Generates URL slugs for business listings. Slugs are tenant-wide unique;
 * collisions append "-2", "-3", … suffixes.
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
        $query = BusinessListing::query()->where('slug', $slug);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }
}
