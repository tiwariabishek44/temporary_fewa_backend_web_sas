<?php

namespace App\Support\Media;

use Illuminate\Support\Facades\Storage;

class MediaResolver
{
    /**
     * Resolve a stored media path to a public URL, falling back to $placeholder.
     *
     * NOTE: this default placeholder is the last-resort image for EVERY tenant
     * and every nullable image path in the app (CMS banners, associate logos,
     * API `image_url` payloads). It must stay strictly sector-neutral — it
     * previously shipped as a strip of liquor bottles, which leaked the founding
     * client's (LAK) industry branding onto unrelated tenants such as NCDA.
     */
    public static function url(?string $path, string $placeholder = 'placeholders/600_100_paceholder.png'): string
    {
        if (! $path) {
            return asset($placeholder);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->url($path);
        }

        return asset($path);
    }
}
