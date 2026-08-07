<?php

namespace App\Support\Media;

use App\Support\Cache\TenantCache;

class MediaCache
{
    private const VERSION_KEY = 'media_gallery_cache_version';

    public static function version(): int
    {
        // Tenant-scoped: each tenant has its own gallery cache version so a
        // bust in tenant A does not invalidate tenant B (and so the version
        // counter itself can't leak across tenants).
        return (int) TenantCache::get(self::VERSION_KEY, 1);
    }

    public static function bust(): void
    {
        $current = self::version();
        TenantCache::forever(self::VERSION_KEY, $current + 1);
    }

    public static function key(string $prefix, array $parts = []): string
    {
        return sprintf(
            '%s_v%d_%s',
            $prefix,
            self::version(),
            md5(json_encode($parts))
        );
    }
}
