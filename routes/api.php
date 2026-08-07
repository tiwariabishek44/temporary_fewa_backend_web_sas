<?php

/*
|--------------------------------------------------------------------------
| Central API Routes
|--------------------------------------------------------------------------
|
| These routes serve the central domain API (e.g., fewaoms.com/api/).
| Tenant API routes are in routes/tenant-api.php (loaded via tenant.php).
|
| Conventions (see docs/20-architecture/api_conventions.md):
|   - Envelope: { data, meta, error } via App\Support\Api\ApiResponse.
|     Success -> error is null; failure -> data is null and
|     error is { code, message, details }. There is NO top-level `success`
|     boolean and NO top-level `errors` array.
|   - Auth: Laravel Sanctum bearer tokens
|   - Locale: ?lang=en|ne is canonical and still wins; the `Accept-Language`
|             header is honoured as a FALLBACK. Resolve via
|             App\Support\I18n\ApiLocale::resolve($request).
|
*/

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public org list for mobile app picker
    Route::get('orgs', \App\Http\Controllers\Api\V1\Central\OrgListController::class)
        ->name('api.v1.orgs.index');

    // Org lookup for mobile app tenant resolution
    Route::get('orgs/{slug}', \App\Http\Controllers\Api\V1\Central\OrgLookupController::class)
        ->name('api.v1.orgs.show');
});

Route::prefix('platform/v1')->group(function () {
    Route::get('tenant-config/{slug}', \App\Http\Controllers\Api\Platform\V1\TenantConfigController::class)
        ->name('api.platform.v1.tenant-config');
});
