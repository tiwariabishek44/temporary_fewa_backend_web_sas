<?php

/*
|--------------------------------------------------------------------------
| Central Web Routes
|--------------------------------------------------------------------------
|
| These routes are served on the central domain(s) only (e.g., oms.saas).
| Tenant routes are in routes/tenant.php (loaded by TenancyServiceProvider).
|
| The {centraldomain} parameter, constrained to the configured central
| domains, lets us register each route ONCE while still matching every
| central host. SetCentralUrlDefaults middleware sets the parameter
| default to the current request host so route() generates URLs on the
| same domain the user is browsing.
|
*/

use App\Http\Controllers\SignedFileController;
use Illuminate\Support\Facades\Route;

$centralDomains = config('tenancy.central_domains', []);
$centralPattern = implode('|', array_map(
    fn ($domain) => preg_quote($domain, '/'),
    $centralDomains
));

Route::domain('{centraldomain}')
    ->where(['centraldomain' => $centralPattern])
    ->group(function (): void {
        Route::get('/up', fn () => response('OK', 200));

        Route::get('/files/signed/{token}', [SignedFileController::class, 'show'])
            ->where('token', '[A-Za-z0-9_\-\.]+')
            ->name('files.signed');

        Route::prefix('superadmin')->group(base_path('routes/superadmin.php'));

        // Marketing site + self-service signup funnel.
        // The marketing routes file owns `/` (home), `/pricing`, and `/signup/*`.
        Route::group([], base_path('routes/marketing.php'));
    });
