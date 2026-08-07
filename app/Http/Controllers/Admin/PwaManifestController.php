<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dynamic per-tenant PWA manifest for the admin web app.
 *
 * Served at /admin/manifest.webmanifest (no auth required — a manifest is a
 * static descriptor and contains no sensitive data). The app name is resolved
 * from the tenant's configured site name, falling back to config('app.name')
 * so it is always present and the response never 500s.
 */
class PwaManifestController
{
    public function __invoke(Request $request): JsonResponse
    {
        // Null-safe app name: prefer the tenant's configured site name, fall
        // back to the framework app name. Wrapped so a missing Settings helper
        // or key can never bubble up into a 500.
        // The tenant org name lives under `org.name_en` (English) / `org.name_ne`
        // (Nepali) in app_settings — same keys the public site + API use.
        $name = null;
        try {
            if (class_exists(\App\Support\Settings\Settings::class)) {
                $name = \App\Support\Settings\Settings::get('org.name_en')
                    ?: \App\Support\Settings\Settings::get('org.name_ne');
            }
        } catch (\Throwable $e) {
            $name = null;
        }

        $name = is_string($name) && trim($name) !== ''
            ? trim($name)
            : (config('app.name') ?: 'Admin');

        $shortName = mb_substr($name, 0, 12);

        $icon512 = asset('icons/logo_hexagon_512_512_white_bg.png');

        $manifest = [
            'name' => $name,
            'short_name' => $shortName,
            'start_url' => '/admin',
            'scope' => '/admin',
            'display' => 'standalone',
            'orientation' => 'portrait-primary',
            'background_color' => '#ffffff',
            'theme_color' => '#1f1108',
            'icons' => [
                [
                    'src' => $icon512,
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $icon512,
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $icon512,
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
            ],
        ];

        return response()->json($manifest)
            ->header('Content-Type', 'application/manifest+json');
    }
}
