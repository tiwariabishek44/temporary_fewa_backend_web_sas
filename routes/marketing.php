<?php

/*
|--------------------------------------------------------------------------
| Marketing Site Routes
|--------------------------------------------------------------------------
|
| Routes served on the central domain(s) for the public marketing site
| and self-service signup funnel. Loaded from routes/web.php inside the
| central-domain group so these are automatically scoped to apex hosts.
|
*/

use App\Http\Controllers\Marketing\ContactController;
use App\Http\Controllers\Marketing\ContentController;
use App\Http\Controllers\Marketing\HomeController;
use App\Http\Controllers\Marketing\LocaleController;
use App\Http\Controllers\Marketing\PricingController;
use App\Http\Controllers\Marketing\SeoController;
use App\Http\Controllers\Marketing\SignupController;
use App\Http\Controllers\Marketing\SignupVerifyController;
use App\Http\Middleware\SetMarketingLocale;
use Illuminate\Support\Facades\Route;

Route::middleware(SetMarketingLocale::class)->group(function (): void {
    Route::get('/', HomeController::class)->name('marketing.home');
    Route::get('/pricing', PricingController::class)->name('marketing.pricing');
    Route::get('/about', [ContentController::class, 'about'])->name('marketing.about');
    Route::get('/terms', [ContentController::class, 'terms'])->name('marketing.terms');
    Route::get('/privacy', [ContentController::class, 'privacy'])->name('marketing.privacy');

    // Locale switcher
    Route::get('/lang/{locale}', [LocaleController::class, 'set'])
        ->where('locale', 'en|ne')
        ->name('marketing.locale.set');

    // Contact / leads
    Route::get('/contact', [ContactController::class, 'show'])->name('marketing.contact.show');
    Route::post('/contact', [ContactController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('marketing.contact.store');

    // Signup funnel
    Route::get('/signup', [SignupController::class, 'show'])->name('marketing.signup.show');
    Route::post('/signup', [SignupController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('marketing.signup.store');
    Route::get('/signup/sent', [SignupController::class, 'sent'])->name('marketing.signup.sent');
    Route::get('/signup/disabled', [SignupController::class, 'disabled'])->name('marketing.signup.disabled');
    Route::get('/signup/check-subdomain', [SignupController::class, 'checkSubdomain'])
        ->middleware('throttle:30,1')
        ->name('marketing.signup.check-subdomain');

    Route::get('/signup/verify/{token}', [SignupVerifyController::class, 'verify'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('marketing.signup.verify');
    Route::get('/signup/progress/{signupRequest}', [SignupVerifyController::class, 'progress'])
        ->name('marketing.signup.progress');
    Route::get('/signup/status/{signupRequest}', [SignupVerifyController::class, 'status'])
        ->middleware('throttle:60,1')
        ->name('marketing.signup.status');
});

// SEO surfaces — no locale middleware (machine-readable, single output).
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('marketing.sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('marketing.robots');
