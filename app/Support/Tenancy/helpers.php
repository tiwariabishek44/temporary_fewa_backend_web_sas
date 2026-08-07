<?php

use App\Models\Tenant;

if (! function_exists('tenant_public_url')) {
    function tenant_public_url(Tenant $tenant, string $path): string
    {
        $path = ltrim($path, '/');
        $relative = "/storage/tenant{$tenant->id}/{$path}";

        // Pin to the first central domain so the URL stays valid no matter
        // which subdomain context generated it (per design spec D5).
        $centrals = config('tenancy.central_domains') ?: [];
        $centralHost = $centrals[0] ?? null;

        if ($centralHost) {
            $scheme = parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https';
            return "{$scheme}://{$centralHost}{$relative}";
        }

        return url($relative);
    }
}
